{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<ul class="list-group list-group-flush">
  @foreach ($appointments as $appointment)
    <li class="list-group-item bg-transparent">
      <div class="d-flex justify-content-between align-items-center gap-2"><span class="time">@local($appointment->starts_at)</span><x-status :value="$appointment->status" /></div>
      <div>@if ($showSubject ?? false){{ $appointment->subject->name }} · @endif{{ $appointment->service->name }}</div>
      <div class="small text-secondary">{{ $appointment->professional->name }}</div>
    </li>
  @endforeach
</ul>
@if ($appointments->isEmpty())<x-empty>Sin citas.</x-empty>@endif
