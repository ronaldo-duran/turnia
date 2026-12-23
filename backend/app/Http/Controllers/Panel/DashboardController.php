<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Enums\AppointmentStatus;
use App\Enums\HandoffStatus;
use App\Enums\ReminderStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Handoff;
use App\Models\Reminder;
use App\Support\LocalTime;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(TenantContext $context): View
    {
        $today = now($context->require()->timezone)->startOfDay();
        $next = Appointment::with(['subject', 'service', 'professional'])
            ->where('status', '!=', AppointmentStatus::Cancelled)
            ->whereBetween('starts_at', [$today->utc(), $today->addDays(14)->utc()])
            ->orderBy('starts_at')->get();
        $perDay = $next->countBy(fn (Appointment $a) => LocalTime::local($a->starts_at)->toDateString());
        $days = collect(range(0, 13))->map(fn (int $i) => $today->addDays($i));

        return view('panel.dashboard', [
            'today' => $next->filter(fn (Appointment $a) => $a->starts_at < $today->addDay()),
            'pending' => $next->where('status', AppointmentStatus::PendingConfirmation)->count(),
            'openHandoffs' => Handoff::where('status', HandoffStatus::Open)->count(),
            'dueReminders' => Reminder::where('status', ReminderStatus::Pending)->where('due_date', '<=', $today->addDays(7)->toDateString())->count(),
            'chart' => [
                'labels' => $days->map(fn (CarbonImmutable $d) => $d->isoFormat('ddd D')),
                'values' => $days->map(fn ($d) => $perDay[$d->toDateString()] ?? 0),
            ],
        ]);
    }
}
