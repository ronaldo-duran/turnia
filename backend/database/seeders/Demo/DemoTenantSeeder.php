<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders\Demo;

use App\Domain\Scheduling\AvailabilityService;
use App\Domain\Scheduling\BookingService;
use App\Domain\Scheduling\SlotQuery;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\HandoffStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Handoff;
use App\Models\KnowledgeDocument;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TimeOff;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

abstract class DemoTenantSeeder extends Seeder
{
    /** Public on purpose: it only exists in demo installations. */
    public const PASSWORD = 'turnia-demo';

    private const PAST_DAYS = 45;

    private const FUTURE_DAYS = 14;

    protected Generator $faker;

    protected Tenant $tenant;

    /** @return array{name: string, slug: string, vertical: string, settings: array<string, mixed>} */
    abstract protected function tenant(): array;

    /** @return list<array{name: string, description: string, duration_minutes: int, buffer_minutes: int, price: int}> */
    abstract protected function services(): array;

    /** @return list<array{email: string, role: UserRole, specialty: string, services: list<string>, schedule: array<int, list<array{string, string}>>}> */
    abstract protected function staff(): array;

    /** @return array<string, string> Title => content */
    abstract protected function knowledge(): array;

    abstract protected function seedCustomers(): void;

    abstract protected function seedHistory(): void;

    public function run(TenantContext $context): void
    {
        $data = $this->tenant();
        if (Tenant::where('slug', $data['slug'])->exists()) {
            $this->command?->getOutput()->writeln("  {$data['slug']} already exists, skipped.");

            return;
        }

        $this->faker = fake();
        $this->faker->addProvider(new ColombianNames($this->faker));
        $this->faker->seed(crc32($data['slug']));

        DB::transaction(function () use ($context, $data) {
            $this->tenant = Tenant::create($data);
            $context->run($this->tenant, function () {
                $this->seedTeam();
                foreach ($this->knowledge() as $title => $content) {
                    KnowledgeDocument::create(['title' => $title, 'content' => $content]);
                }
                $this->seedCustomers();
                $this->seedAppointments();
                $this->seedHistory();
            });
        });
    }

    protected function user(string $email, UserRole $role, ?string $name = null): User
    {
        $domain = $this->tenant->slug.'.example.com';

        return User::create(['tenant_id' => $this->tenant->id, 'name' => $name ?? $this->faker->name(), 'email' => "{$email}@{$domain}", 'password' => self::PASSWORD, 'role' => $role]);
    }

    /** @param array<string, string> $attributes */
    protected function subject(Contact $contact, string $type, string $name, array $attributes = [], ?string $birthdate = null): Subject
    {
        return Subject::create(['contact_id' => $contact->id, 'type' => $type, 'name' => $name, 'attributes' => $attributes, 'birthdate' => $birthdate]);
    }

    protected function contact(string $phone, ?string $name = null): Contact
    {
        $name ??= $this->faker->name();

        return Contact::create(['name' => $name, 'phone' => $phone, 'email' => 'cliente'.substr($phone, -4).'@example.com']);
    }

    protected function service(string $name): Service
    {
        return Service::where('name', $name)->firstOrFail();
    }

    /** Local wall-clock time, relative to today. */
    protected function at(int $days, string $time = '00:00'): CarbonImmutable
    {
        return CarbonImmutable::now($this->tenant->timezone)->startOfDay()->addDays($days)->setTimeFromTimeString($time);
    }

    protected function handoff(string $phone, string $reason, string $summary, HandoffStatus $status): void
    {
        Handoff::create([
            'contact_id' => Contact::where('phone', $phone)->first()?->id,
            'phone' => $phone,
            'reason' => $reason,
            'summary' => $summary,
            'status' => $status,
        ]);
    }

    protected function accepts(Service $service, Subject $subject): bool
    {
        return true;
    }

    private function seedTeam(): void
    {
        foreach ($this->services() as $service) {
            Service::create($service);
        }
        $this->user('duena', UserRole::Owner);
        $this->user('recepcion', UserRole::Receptionist);

        foreach ($this->staff() as $member) {
            $user = $this->user($member['email'], $member['role']);
            $professional = Professional::create(['user_id' => $user->id, 'name' => $user->name, 'specialty' => $member['specialty']]);
            $professional->services()->attach(Service::whereIn('name', $member['services'])->pluck('id'));
            foreach ($member['schedule'] as $weekday => $blocks) {
                foreach ($blocks as [$start, $end]) {
                    $professional->schedules()->create(['weekday' => $weekday, 'start_time' => $start, 'end_time' => $end]);
                }
            }
        }

        $first = Professional::orderBy('id')->firstOrFail();
        TimeOff::create(['professional_id' => $first->id, 'starts_at' => $this->at(9), 'ends_at' => $this->at(11), 'reason' => 'Capacitación']);
    }

    /** Fills part of every schedule, leaving enough free slots to try the agent. */
    private function seedAppointments(): void
    {
        /** @var Collection<int, Subject> $subjects */
        $subjects = Subject::whereNotIn('contact_id', $this->reservedContactIds())->get();

        foreach (Professional::with(['services', 'schedules', 'timeOffs'])->get() as $professional) {
            foreach (range(-self::PAST_DAYS, self::FUTURE_DAYS) as $day) {
                $date = $this->at($day);
                foreach ($professional->schedules->where('weekday', $date->dayOfWeekIso) as $block) {
                    $cursor = $date->setTimeFromTimeString($block->start_time);
                    $end = $date->setTimeFromTimeString($block->end_time);
                    while ($cursor < $end) {
                        $service = $professional->services->random();
                        $finish = $cursor->addMinutes($service->duration_minutes);
                        $away = $professional->timeOffs->contains(fn (TimeOff $off) => $off->starts_at < $finish && $off->ends_at > $cursor);
                        if ($finish <= $end && ! $away && $this->faker->boolean($day < 0 ? 55 : 35)) {
                            $this->seedAppointment($subjects->filter(fn (Subject $subject) => $this->accepts($service, $subject))->random(), $professional, $service, $cursor);
                            $cursor = $finish->addMinutes($service->buffer_minutes)->ceilMinutes(30);
                        } else {
                            $cursor = $cursor->addMinutes(30);
                        }
                    }
                }
            }
        }
    }

    protected function seedAppointment(Subject $subject, Professional $professional, Service $service, CarbonImmutable $startsAt, ?AppointmentStatus $status = null): Appointment
    {
        $status ??= $startsAt->isPast()
            ? $this->faker->randomElement([...array_fill(0, 8, AppointmentStatus::Completed), AppointmentStatus::Cancelled, AppointmentStatus::NoShow])
            : $this->faker->randomElement([AppointmentStatus::Confirmed, AppointmentStatus::Confirmed, AppointmentStatus::Confirmed, AppointmentStatus::PendingConfirmation]);

        return Appointment::create([
            'contact_id' => $subject->contact_id,
            'subject_id' => $subject->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->addMinutes($service->duration_minutes),
            'status' => $status,
            'source' => $this->faker->randomElement(AppointmentSource::cases()),
            'cancelled_reason' => $status === AppointmentStatus::Cancelled ? 'Cambio de planes' : null,
        ]);
    }

    /** Books a demo customer through the same rules as a real booking. */
    protected function bookFirstGap(Subject $subject, Professional $professional, string $service, int $fromDay): void
    {
        $service = $this->service($service);
        do {
            $query = new SlotQuery($service, $professional, date: $this->at($fromDay++)->toDateString(), limit: 1);
            $slot = app(AvailabilityService::class)->slots($query)[0] ?? null;
        } while ($slot === null);

        app(BookingService::class)->book($subject, $service, $professional, $slot->startsAt, AppointmentSource::Panel);
    }

    /** @return Collection<int, int> The documented demo numbers get a predictable agenda */
    private function reservedContactIds(): Collection
    {
        return Contact::where('email', 'like', 'cliente00%')->orWhere('email', 'like', 'cliente01%')->pluck('id');
    }
}
