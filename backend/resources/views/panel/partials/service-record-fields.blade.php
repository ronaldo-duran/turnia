{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($details = $record ? ($record->data['details'] ?? collect($record->data)->except('details')->join('; ')) : null)
<div class="row">
  <x-field class="col-md-4 mb-3" name="occurred_at" type="datetime-local" label="Fecha" :value="App\Support\LocalTime::local($record?->occurred_at ?? now())->format('Y-m-d\TH:i')" required />
  <x-field class="col-md-4 mb-3" name="professional_id" label="Profesional" :options="$professionals" :value="$record?->professional_id" required />
  <x-field class="col-md-4 mb-3" name="type" label="Tipo" :options="collect(App\Enums\ServiceRecordType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])" :value="$record?->type" required />
</div>
<x-field name="summary" label="Resumen" :value="$record?->summary" required help="Lo puede consultar el cliente por WhatsApp." />
<x-field name="details" label="Detalles internos" type="textarea" rows="2" :value="$details" placeholder="Fórmula de color, tipo de corte, preferencias" />
