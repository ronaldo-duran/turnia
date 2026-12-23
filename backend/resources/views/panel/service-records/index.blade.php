{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Historial de servicios">
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Fecha</th><th>{{ ucfirst($tenantConfig->subjectSingular()) }}</th><th>Resumen</th><th>Profesional</th></tr></thead><tbody>
      @foreach ($records as $record)<tr><td class="text-nowrap">@local($record->occurred_at)</td><td><a href="{{ route('panel.subjects.show', $record->subject_id) }}">{{ $record->subject->name }}</a></td><td>{{ $record->summary }}</td><td>{{ $record->professional->name }}</td></tr>@endforeach
    </tbody></table>
    @if ($records->isEmpty())<x-empty>Todavía no hay servicios registrados.</x-empty>@endif
  </div>
  {{ $records->links() }}
</x-layouts.panel>
