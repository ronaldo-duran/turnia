{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Recordatorios">
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Fecha</th><th>{{ ucfirst($tenantConfig->subjectSingular()) }}</th><th>Descripción</th><th>Estado</th><th></th></tr></thead><tbody>
      @foreach ($reminders as $reminder)<tr><td class="text-nowrap">{{ $reminder->due_date->format('d/m/Y') }}</td><td><a href="{{ route('panel.subjects.show', $reminder->subject_id) }}">{{ $reminder->subject->name }}</a><span class="d-block small text-secondary">{{ $reminder->subject->contact->phone }}</span></td><td>{{ $reminder->description }}</td><td><x-status :value="$reminder->status" /></td><td class="text-end text-nowrap">@include('panel.partials.reminder-actions')</td></tr>@endforeach
    </tbody></table>
    @if ($reminders->isEmpty())<x-empty>No hay recordatorios pendientes.</x-empty>@endif
  </div>
  {{ $reminders->links() }}
</x-layouts.panel>
