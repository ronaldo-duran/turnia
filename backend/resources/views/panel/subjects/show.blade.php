{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php
  $isVet = $tenant->vertical === App\Enums\Vertical::Veterinary;
  $labels = ['species' => 'Especie', 'breed' => 'Raza', 'color' => 'Color', 'hair_type' => 'Tipo de cabello', 'preferences' => 'Preferencias', 'declared_allergies' => 'Alergias declaradas'];
  $nowLocal = now($tenant->timezone);
@endphp
<x-layouts.panel :title="$subject->name" :subtitle="'Contacto: '.$subject->contact->name.' · '.$subject->contact->phone">
  <x-slot:actions>
    @can('viewAny', App\Models\ClinicalRecord::class)<a class="btn btn-primary" href="{{ route('panel.clinical.index', $subject) }}">Historia clínica</a>@endcan
    <a class="btn btn-outline-secondary" href="{{ route('panel.subjects.edit', $subject) }}">Editar</a>
  </x-slot:actions>
  <div class="row g-3">
    <div class="col-lg-4">
      <section class="card mb-3"><div class="card-body"><h2>Datos</h2>
        <dl class="facts mb-0">
          @if ($subject->birthdate)<dt>Nacimiento</dt><dd>{{ $subject->birthdate->format('d/m/Y') }}</dd>@endif
          @foreach ($labels as $key => $label)@if ($subject->details()[$key] ?? null)<dt>{{ $label }}</dt><dd>{{ $subject->details()[$key] }}</dd>@endif @endforeach
        </dl></div></section>
      <section class="card"><div class="card-body"><h2 class="mb-0">Citas</h2></div>@include('panel.partials.appointments')</section>
    </div>
    <div class="col-lg-8">
      @if ($isVet)
      <section class="card mb-3"><div class="card-body"><h2 class="mb-0">Vacunas</h2></div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Vacuna</th><th>Aplicada</th><th>Próxima</th><th>Lote</th><th></th></tr></thead><tbody>
          @foreach ($vaccinations as $vaccination)<tr><td>{{ $vaccination->vaccine_name }}</td><td>{{ $vaccination->applied_at->format('d/m/Y') }}</td><td>{{ $vaccination->next_due_at?->format('d/m/Y') ?? '—' }}</td><td>{{ $vaccination->lot ?? '—' }}</td><td class="text-end">@can('delete', $vaccination)<x-delete-button :action="route('panel.vaccinations.destroy', $vaccination)" />@endcan</td></tr>@endforeach
        </tbody></table></div>
        @if ($vaccinations->isEmpty())<x-empty>Sin vacunas registradas.</x-empty>@endif
        @can('create', App\Models\Vaccination::class)
        <details class="card-body border-top"><summary>Registrar vacuna</summary>
          <form method="post" action="{{ route('panel.subjects.vaccinations.store', $subject) }}" class="mt-3">@csrf
            <div class="row"><x-field class="col-md-4 mb-3" name="vaccine_name" label="Vacuna" required /><x-field class="col-md-4 mb-3" name="applied_at" type="date" label="Aplicada" :value="$nowLocal->toDateString()" required /><x-field class="col-md-4 mb-3" name="next_due_at" type="date" label="Próxima dosis" /><x-field class="col-md-6 mb-3" name="professional_id" label="Profesional" :options="$professionals" placeholder="Sin indicar" /><x-field class="col-md-6 mb-3" name="lot" label="Lote" /></div>
            <button class="btn btn-primary">Guardar vacuna</button></form></details>
        @endcan
      </section>
      @endif

      <section class="card mb-3"><div class="card-body"><h2 class="mb-0">Recordatorios</h2></div>
        <div class="table-responsive"><table class="table align-middle mb-0"><tbody>
          @foreach ($reminders as $reminder)<tr><td class="text-nowrap">{{ $reminder->due_date->format('d/m/Y') }}</td><td>{{ $reminder->description }}</td><td><x-status :value="$reminder->status" /></td><td class="text-end text-nowrap">@include('panel.partials.reminder-actions')</td></tr>@endforeach
        </tbody></table></div>
        @if ($reminders->isEmpty())<x-empty>Sin recordatorios.</x-empty>@endif
        <details class="card-body border-top"><summary>Crear recordatorio</summary>
          <form method="post" action="{{ route('panel.subjects.reminders.store', $subject) }}" class="mt-3">@csrf
            <div class="row"><x-field class="col-md-3 mb-3" name="due_date" type="date" label="Fecha" required /><x-field class="col-md-3 mb-3" name="type" label="Tipo" :options="$isVet ? ['vacuna' => 'Vacuna', 'control' => 'Control', 'otro' => 'Otro'] : ['retoque' => 'Retoque', 'mantenimiento' => 'Mantenimiento', 'otro' => 'Otro']" required /><x-field class="col-md-6 mb-3" name="description" label="Descripción" required /></div>
            <button class="btn btn-primary">Guardar recordatorio</button></form></details>
      </section>

      <section class="card"><div class="card-body"><h2 class="mb-0">Historial de servicios</h2></div>
        <div class="list-group list-group-flush">
          @foreach ($serviceRecords as $record)
            <div class="list-group-item"><div class="d-flex gap-2"><div class="me-auto"><span class="fw-semibold">{{ $record->summary }}</span><span class="d-block small text-secondary">@local($record->occurred_at) · {{ $record->professional->name }} · {{ $record->type->label() }}</span>
              @foreach ($record->data as $key => $value)<span class="d-block small">{{ ['formula' => 'Fórmula', 'cut' => 'Corte', 'details' => 'Detalles', 'preferences' => 'Preferencias'][$key] ?? $key }}: {{ $value }}</span>@endforeach</div>
              @can('delete', $record)<x-delete-button :action="route('panel.service-records.destroy', $record)" />@endcan</div>
              @can('update', $record)<details class="mt-2"><summary class="small">Editar</summary><form method="post" action="{{ route('panel.service-records.update', $record) }}" class="mt-2">@csrf @method('put') @include('panel.partials.service-record-fields', ['record' => $record])<button class="btn btn-sm btn-primary">Guardar</button></form></details>@endcan</div>
          @endforeach
        </div>
        @if ($serviceRecords->isEmpty())<x-empty>Sin servicios registrados.</x-empty>@endif
        @can('create', App\Models\ServiceRecord::class)
        <details class="card-body border-top"><summary>Registrar servicio</summary>
          <form method="post" action="{{ route('panel.subjects.service-records.store', $subject) }}" class="mt-3">@csrf @include('panel.partials.service-record-fields', ['record' => null])<button class="btn btn-primary">Guardar servicio</button></form></details>
        @endcan
      </section>
    </div>
  </div>
</x-layouts.panel>
