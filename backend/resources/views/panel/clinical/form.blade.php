{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($exam = App\Http\Controllers\Panel\ClinicalRecordController::EXAM_FIELDS)
<x-layouts.panel :title="$record->exists ? 'Editar borrador' : 'Nuevo registro clínico'" :subtitle="$subject->name">
  <form method="post" action="{{ $record->exists ? route('panel.clinical.update', $record) : route('panel.clinical.store', $subject) }}" class="form-narrow">
    @csrf @if ($record->exists) @method('put') @endif
    <section class="card card-body mb-3">
      <x-field name="occurred_at" type="datetime-local" label="Fecha de la consulta" :value="App\Support\LocalTime::local($record->occurred_at)->format('Y-m-d\TH:i')" required />
      <x-field name="reason_for_visit" label="Motivo de consulta" :value="$record->reason_for_visit" required />
      <x-field name="anamnesis" label="Anamnesis" type="textarea" :value="$record->anamnesis" />
    </section>
    <section class="card card-body mb-3"><h2>Examen físico</h2><div class="row">@foreach ($exam as $key)<x-field class="col-md-4 mb-3" :name="'physical_exam['.$key.']'" :label="__('clinical.exam.'.$key)" :value="$record->physical_exam[$key] ?? null" />@endforeach</div></section>
    <section class="card card-body mb-3">
      <x-field name="diagnosis" label="Diagnóstico" type="textarea" :value="$record->diagnosis" help="Obligatorio para firmar." />
      <x-field name="treatment_plan" label="Plan de tratamiento" type="textarea" :value="$record->treatment_plan" />
      <x-field name="observations" label="Observaciones" type="textarea" :value="$record->observations" />
    </section>
    <section class="card card-body mb-3" data-rows><h2>Fórmula</h2>
      <div data-rows-list>@foreach (old('prescriptions', $record->prescriptions) as $i => $row) @include('panel.clinical.prescription-row') @endforeach</div>
      <template>@include('panel.clinical.prescription-row', ['i' => '__i__', 'row' => []])</template>
      <div><button type="button" class="btn btn-sm btn-outline-secondary" data-rows-add>Agregar medicamento</button></div>
    </section>
    <div class="d-flex flex-wrap gap-2"><button class="btn btn-outline-secondary" name="action" value="draft">Guardar borrador</button><button class="btn btn-primary" name="action" value="sign" data-confirm-click="Después de firmar no podrás modificar ni borrar este registro. ¿Firmar?">Guardar y firmar</button></div>
  </form>
</x-layouts.panel>
