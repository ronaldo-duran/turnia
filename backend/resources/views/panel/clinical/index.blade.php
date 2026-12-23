{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Historia clínica" :subtitle="$subject->name.' · '.$subject->contact->name">
  <x-slot:actions>@can('create', App\Models\ClinicalRecord::class)<a class="btn btn-primary" href="{{ route('panel.clinical.create', $subject) }}">Nuevo registro</a>@endcan <a class="btn btn-outline-secondary" href="{{ route('panel.subjects.show', $subject) }}">Volver a la ficha</a></x-slot:actions>
  <p class="notice"><i class="bi bi-lock" aria-hidden="true"></i> Documento privado sometido a reserva. Cada consulta queda en la bitácora.</p>
  <div class="card mb-3 table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Fecha</th><th>Motivo</th><th>Autor</th><th>Estado</th></tr></thead><tbody>
      @foreach ($records as $record)<tr><td class="text-nowrap">@local($record->occurred_at)</td><td><a class="fw-semibold" href="{{ route('panel.clinical.show', $record) }}">{{ $record->reason_for_visit }}</a></td><td>{{ $record->author->name }}</td><td><span class="status status-{{ $record->isSigned() ? 'ok' : 'warn' }}">{{ $record->isSigned() ? 'Firmado' : 'Borrador' }}</span></td></tr>@endforeach
    </tbody></table>
    @if ($records->isEmpty())<x-empty>Sin registros clínicos.</x-empty>@endif
  </div>
  <div class="row g-3">
    <div class="col-lg-5"><form class="card card-body" method="get" action="{{ route('panel.clinical.pdf', $subject) }}"><h2>Exportar PDF</h2><p class="small text-secondary">Incluye solo registros firmados. Sin fechas, exporta la historia completa.</p>
      <div class="row"><x-field class="col-6 mb-3" name="from" type="date" label="Desde" /><x-field class="col-6 mb-3" name="to" type="date" label="Hasta" /></div><div><button class="btn btn-outline-secondary">Descargar PDF</button></div></form></div>
    <div class="col-lg-7"><form class="card card-body" method="post" action="{{ route('panel.shares.store', $subject) }}">@csrf<h2>Registrar solicitud de envío</h2><p class="small text-secondary">Para cuando el responsable autoriza en persona o por teléfono.</p>
      <div class="row"><x-field class="col-md-12 mb-3" name="recipient_name" label="Clínica o veterinario que recibe" required /><x-field class="col-md-6 mb-3" name="recipient_email" type="email" label="Correo" /><x-field class="col-md-6 mb-3" name="recipient_phone" type="tel" label="Teléfono" />
        <x-field class="col-md-4 mb-3" name="scope" label="Alcance" :options="['full' => 'Historia completa', 'range' => 'Rango de fechas']" required /><x-field class="col-md-4 mb-3" name="scope_from" type="date" label="Desde" /><x-field class="col-md-4 mb-3" name="scope_to" type="date" label="Hasta" /></div>
      <x-field name="evidence" label="Autorización del responsable" type="textarea" rows="2" required help="Escribe textualmente lo que dijo y cómo lo dijo." /><div><button class="btn btn-outline-secondary">Registrar solicitud</button></div></form></div>
  </div>
</x-layouts.panel>
