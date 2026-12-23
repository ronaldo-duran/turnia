<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Enums\ReminderStatus;
use App\Http\Controllers\Controller;
use App\Models\Reminder;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ReminderController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Reminder::class);

        return view('panel.reminders.index', [
            'reminders' => Reminder::with('subject.contact')->where('status', '!=', ReminderStatus::Done)->orderBy('due_date')->paginate(20),
        ]);
    }

    public function store(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('create', Reminder::class);
        $subject->reminders()->create($request->validate([
            'due_date' => ['required', 'date_format:Y-m-d'],
            'type' => ['required', 'string', 'max:32'],
            'description' => ['required', 'string', 'max:200'],
        ]) + ['status' => ReminderStatus::Pending]);

        return back()->with('success', 'Recordatorio creado.');
    }

    public function update(Request $request, Reminder $reminder): RedirectResponse
    {
        Gate::authorize('update', $reminder);
        $reminder->update($request->validate(['status' => ['required', Rule::enum(ReminderStatus::class)]]));

        return back()->with('success', 'Recordatorio actualizado.');
    }

    public function destroy(Reminder $reminder): RedirectResponse
    {
        Gate::authorize('delete', $reminder);
        $reminder->delete();

        return back()->with('success', 'Recordatorio eliminado.');
    }
}
