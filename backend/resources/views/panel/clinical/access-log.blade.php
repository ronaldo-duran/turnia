{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Bitácora de accesos" subtitle="Quién consultó o exportó historias clínicas. No se puede editar.">
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Fecha</th><th>Persona</th><th>Acción</th><th>{{ ucfirst($tenantConfig->subjectSingular()) }}</th><th>Registro</th><th>IP</th></tr></thead><tbody>
      @foreach ($logs as $log)<tr><td class="text-nowrap">@local($log->created_at)</td><td>{{ $log->actor }}</td><td>{{ $log->action->label() }}</td><td>{{ $log->subject->name }}</td><td>{{ $log->clinical_record_id ? '#'.$log->clinical_record_id : ($log->record_share_authorization_id ? 'Solicitud #'.$log->record_share_authorization_id : '—') }}</td><td class="text-secondary">{{ $log->ip }}</td></tr>@endforeach
    </tbody></table>
    @if ($logs->isEmpty())<x-empty>Nadie ha consultado historias todavía.</x-empty>@endif
  </div>
  {{ $logs->links() }}
</x-layouts.panel>
