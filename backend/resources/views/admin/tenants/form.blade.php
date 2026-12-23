{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($enum = fn (string $class) => collect($class::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]))
<x-layouts.panel :title="$tenant->exists ? 'Editar '.$tenant->name : 'Nuevo negocio'">
  <form method="post" action="{{ $tenant->exists ? route('admin.tenants.update', $tenant) : route('admin.tenants.store') }}" class="form-narrow">
    @csrf @if ($tenant->exists) @method('put') @endif
    <section class="card card-body mb-3">
      <h2>Datos generales</h2>
      <div class="row">
        <x-field class="col-md-6 mb-3" name="name" label="Nombre" :value="$tenant->name" required />
        <x-field class="col-md-6 mb-3" name="slug" label="Identificador" :value="$tenant->slug" required help="Minúsculas, números y guiones." />
        <x-field class="col-md-6 mb-3" name="vertical" label="Tipo de negocio" :options="$enum(App\Enums\Vertical::class)" :value="$tenant->vertical" required />
        <x-field class="col-md-6 mb-3" name="timezone" label="Zona horaria" :value="$tenant->timezone" required />
        <x-field class="col-md-6 mb-3" name="subject_singular" label="Cómo se llama a quien se atiende (singular)" :value="$settings['subject_label']['singular']" required />
        <x-field class="col-md-6 mb-3" name="subject_plural" label="En plural" :value="$settings['subject_label']['plural']" required />
      </div>
      <fieldset class="mb-3"><legend class="form-label fs-6">Tipos permitidos</legend>
        @foreach ($enum(App\Enums\SubjectType::class) as $value => $label)
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="subject_types[]" id="type-{{ $value }}" value="{{ $value }}" @checked(in_array($value, old('subject_types', $settings['subject_types'])))><label class="form-check-label" for="type-{{ $value }}">{{ $label }}</label></div>
        @endforeach
      </fieldset>
      <x-field name="clinical_records_enabled" type="checkbox" label="Historia clínica veterinaria" :value="$settings['clinical_records_enabled']" help="Solo aplica a veterinarias." />
    </section>
    <section class="card card-body mb-3">
      <h2>Citas</h2>
      <div class="row">
        <x-field class="col-md-4 mb-3" name="min_booking_notice_hours" type="number" label="Anticipación mínima (horas)" :value="$settings['min_booking_notice_hours']" required />
        <x-field class="col-md-4 mb-3" name="cancellation_policy_hours" type="number" label="Límite para cancelar (horas)" :value="$settings['cancellation_policy_hours']" required />
        <x-field class="col-md-4 mb-3" name="slot_interval_minutes" label="Intervalo entre horarios" :options="[10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 60 => '60 min']" :value="$settings['slot_interval_minutes']" required />
      </div>
    </section>
    <section class="card card-body mb-3">
      <h2>Agente de WhatsApp</h2>
      <x-field name="agent_tone" label="Tono" :value="$settings['agent_tone']" required />
      <x-field name="business_hours_text" label="Horario de atención" :value="$settings['business_hours_text']" />
      <x-field name="handoff_keywords" label="Palabras que pasan la conversación a una persona" :value="implode(', ', $settings['handoff_keywords'])" help="Separadas por comas." />
    </section>
    @unless ($tenant->exists)
      <section class="card card-body mb-3">
        <h2>Propietario</h2>
        <x-field name="owner_name" label="Nombre" required />
        <x-field name="owner_email" label="Correo" type="email" required />
        <x-field name="owner_password" label="Contraseña inicial" type="password" required autocomplete="new-password" help="Mínimo 10 caracteres." />
      </section>
    @endunless
    <x-form-actions :back="route('admin.tenants.index')" />
  </form>
</x-layouts.panel>
