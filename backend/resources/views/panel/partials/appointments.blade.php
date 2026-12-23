{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<div class="table-responsive"><table class="table align-middle mb-0">
  <tbody>
  @foreach ($appointments as $appointment)
    <tr><td class="text-nowrap">@local($appointment->starts_at)</td><td>@if ($showSubject ?? false){{ $appointment->subject->name }} · @endif{{ $appointment->service->name }}<span class="d-block small text-secondary">{{ $appointment->professional->name }}</span></td><td class="text-end"><x-status :value="$appointment->status" /></td></tr>
  @endforeach
  </tbody>
</table></div>
@if ($appointments->isEmpty())<x-empty>Sin citas.</x-empty>@endif
