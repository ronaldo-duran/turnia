<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Tests\Feature\Scheduling;

use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\SlotUnavailable;
use App\Enums\AppointmentSource;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Subject;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

/** Real processes with real connections: a test transaction would hide the race. */
#[RequiresPhpExtension('pcntl')]
class ConcurrentBookingTest extends TestCase
{
    use BuildsSchedules;
    use DatabaseMigrations;

    private const PROCESSES = 6;

    private Service $service;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        app(TenantContext::class)->set(Tenant::factory()->create());
        $this->service = Service::factory()->create(['duration_minutes' => 30]);
        $this->subject = Subject::factory()->create();
    }

    /**
     * Run the callback in several processes that start together.
     *
     * @param  Closure(): string  $callback
     * @return array<string, int> Result => count
     */
    private function race(Closure $callback): array
    {
        DB::disconnect();
        $file = tempnam(sys_get_temp_dir(), 'race');
        $startAt = microtime(true) + 0.3;
        $children = [];
        for ($i = 0; $i < self::PROCESSES; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::connection()->getPdo();
                usleep((int) max(0, ($startAt - microtime(true)) * 1e6));
                file_put_contents($file, $callback()."\n", FILE_APPEND | LOCK_EX);
                // Exit without running PHPUnit's shutdown handlers in the child.
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_count_values(file($file, FILE_IGNORE_NEW_LINES));
    }

    public function test_only_one_of_many_simultaneous_bookings_wins(): void
    {
        $professional = $this->professionalFor($this->service, array_fill(1, 7, [['08:00', '18:00']]));
        $start = now('America/Bogota')->addDays(3)->setTime(9, 0);

        $results = $this->race(function () use ($professional, $start) {
            try {
                app(BookingService::class)->book($this->subject, $this->service, $professional, $start, AppointmentSource::Whatsapp);

                return 'booked';
            } catch (SlotUnavailable) {
                return 'unavailable';
            }
        });

        $this->assertSame(1, $results['booked'] ?? 0);
        $this->assertSame(self::PROCESSES - 1, $results['unavailable'] ?? 0);
        $this->assertSame(1, Appointment::count());
    }

    public function test_the_constraint_wins_even_without_the_application_checks(): void
    {
        $appointment = Appointment::factory()->make(['subject_id' => $this->subject->id, 'service_id' => $this->service->id]);
        $row = $appointment->forceFill(['tenant_id' => $this->subject->tenant_id])->getAttributes();

        $results = $this->race(function () use ($row) {
            try {
                DB::table('appointments')->insert($row);

                return 'inserted';
            } catch (QueryException $e) {
                return (string) $e->getCode();
            }
        });

        $this->assertSame(1, $results['inserted'] ?? 0);
        // Inserts that wait for each other may end as a deadlock (40P01) instead of a violation (23P01). Both reject the row.
        $this->assertSame(self::PROCESSES - 1, ($results['23P01'] ?? 0) + ($results['40P01'] ?? 0));
        $this->assertSame(1, DB::table('appointments')->count());
    }
}
