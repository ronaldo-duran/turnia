{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$user->exists ? 'Editar usuario' : 'Nuevo usuario'">
  <form method="post" action="{{ $user->exists ? route('panel.users.update', $user) : route('panel.users.store') }}" class="card card-body form-narrow">
    @csrf @if ($user->exists) @method('put') @endif
    <x-field name="name" label="Nombre" :value="$user->name" required />
    <x-field name="email" label="Correo" type="email" :value="$user->email" required />
    <x-field name="role" label="Rol" :options="collect(App\Enums\UserRole::tenantRoles())->mapWithKeys(fn ($r) => [$r->value => $r->label()])" :value="$user->role" required :help="$tenant->hasClinicalRecords() ? 'Solo el rol Veterinario escribe y firma historias. Propietario y Veterinario las pueden leer.' : null" />
    <x-field name="password" label="Contraseña" type="password" autocomplete="new-password" :help="$user->exists ? 'Déjala vacía para no cambiarla.' : 'Mínimo 10 caracteres.'" />
    @if ($user->exists)<x-field name="active" type="checkbox" label="Puede entrar al panel" :value="$user->active" />@endif
    <x-form-actions :back="route('panel.users.index')" />
  </form>
</x-layouts.panel>
