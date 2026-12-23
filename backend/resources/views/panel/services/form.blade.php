{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$service->exists ? 'Editar servicio' : 'Nuevo servicio'">
  <form method="post" action="{{ $service->exists ? route('panel.services.update', $service) : route('panel.services.store') }}" class="card card-body form-narrow">
    @csrf @if ($service->exists) @method('put') @endif
    <x-field name="name" label="Nombre" :value="$service->name" required />
    <x-field name="description" label="Descripción" type="textarea" :value="$service->description" />
    <div class="row">
      <x-field class="col-md-4 mb-3" name="duration_minutes" type="number" label="Duración (minutos)" :value="$service->duration_minutes" required />
      <x-field class="col-md-4 mb-3" name="buffer_minutes" type="number" label="Preparación posterior (minutos)" :value="$service->buffer_minutes" required />
      <x-field class="col-md-4 mb-3" name="price" type="number" step="0.01" label="Precio" :value="$service->price" required />
    </div>
    <x-field name="active" type="checkbox" label="Se puede agendar" :value="$service->active" />
    <x-form-actions :back="route('panel.services.index')" />
  </form>
</x-layouts.panel>
