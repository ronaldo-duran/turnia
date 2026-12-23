{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@can('update', $reminder)
  @if ($reminder->status !== App\Enums\ReminderStatus::Done)
    <form method="post" action="{{ route('panel.reminders.update', $reminder) }}" class="d-inline">@csrf @method('put')<input type="hidden" name="status" value="done"><button class="btn btn-sm btn-outline-secondary">Marcar hecho</button></form>
  @endif
  <x-delete-button :action="route('panel.reminders.destroy', $reminder)" />
@endcan
