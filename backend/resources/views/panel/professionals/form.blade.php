{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php
  $days = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
  $selected = old('services', $professional->exists ? $professional->services->pluck('id')->all() : []);
  $rows = old('schedules', $professional->exists ? $professional->schedules->sortBy(['weekday', 'start_time'])->map(fn ($s) => ['weekday' => $s->weekday, 'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5)])->values()->all() : []);
@endphp
<x-layouts.panel :title="$professional->exists ? 'Editar profesional' : 'Nuevo profesional'">
  <form method="post" action="{{ $professional->exists ? route('panel.professionals.update', $professional) : route('panel.professionals.store') }}" class="form-narrow">
    @csrf @if ($professional->exists) @method('put') @endif
    <section class="card card-body mb-3">
      <x-field name="name" label="Nombre" :value="$professional->name" required />
      <x-field name="specialty" label="Especialidad" :value="$professional->specialty" />
      <x-field name="user_id" label="Usuario del panel" :options="$users" :value="$professional->user_id" placeholder="Sin usuario" />
      <x-field name="active" type="checkbox" label="Atiende citas" :value="$professional->active" />
    </section>
    <section class="card card-body mb-3">
      <h2>Servicios que presta</h2>
      <div class="row">
        @foreach ($services as $service)
          <div class="col-sm-6"><div class="form-check"><input class="form-check-input" type="checkbox" name="services[]" value="{{ $service->id }}" id="service-{{ $service->id }}" @checked(in_array($service->id, $selected))><label class="form-check-label" for="service-{{ $service->id }}">{{ $service->name }}</label></div></div>
        @endforeach
      </div>
    </section>
    <section class="card card-body mb-3" data-rows>
      <h2>Horario semanal</h2>
      <p class="text-secondary small">Usa dos filas para el mismo día si hay pausa de almuerzo.</p>
      <div data-rows-list>
        @foreach ($rows as $i => $row) @include('panel.professionals.schedule-row', ['i' => $i, 'row' => $row]) @endforeach
      </div>
      <template>@include('panel.professionals.schedule-row', ['i' => '__i__', 'row' => ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00']])</template>
      <div><button type="button" class="btn btn-sm btn-outline-secondary" data-rows-add>Agregar franja</button></div>
    </section>
    <x-form-actions :back="route('panel.professionals.index')" />
  </form>
</x-layouts.panel>
