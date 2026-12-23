{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php
  $fields = $tenant->vertical === App\Enums\Vertical::Veterinary
    ? ['species' => 'Especie', 'breed' => 'Raza', 'color' => 'Color', 'declared_allergies' => 'Alergias declaradas por el responsable']
    : ['hair_type' => 'Tipo de cabello', 'preferences' => 'Preferencias', 'declared_allergies' => 'Alergias declaradas'];
  $types = collect($tenantConfig->subjectTypes())->mapWithKeys(fn ($t) => [$t => App\Enums\SubjectType::from($t)->label()]);
@endphp
<x-layouts.panel :title="($subject->exists ? 'Editar ' : 'Agregar ').$tenantConfig->subjectSingular()">
  <form method="post" action="{{ $subject->exists ? route('panel.subjects.update', $subject) : route('panel.subjects.store') }}" class="card card-body form-narrow">
    @csrf @if ($subject->exists) @method('put') @endif
    <x-field name="contact_id" label="Contacto responsable" :options="$contacts" :value="$subject->contact_id" placeholder="Elige un contacto" required />
    <x-field name="type" label="Tipo" :options="$types" :value="$subject->type" required />
    <x-field name="name" label="Nombre" :value="$subject->name" required />
    <x-field name="birthdate" label="Fecha de nacimiento" type="date" :value="$subject->birthdate?->toDateString()" />
    @foreach ($fields as $key => $label)<x-field :name="'attributes['.$key.']'" :label="$label" :value="$subject->details()[$key] ?? null" />@endforeach
    <x-form-actions :back="$subject->exists ? route('panel.subjects.show', $subject) : route('panel.subjects.index')" />
  </form>
</x-layouts.panel>
