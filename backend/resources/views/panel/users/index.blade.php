{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Equipo">
  <x-slot:actions><a class="btn btn-primary" href="{{ route('panel.users.create') }}">Nuevo usuario</a></x-slot:actions>
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr></thead><tbody>
      @foreach ($users as $user)<tr><td class="fw-semibold">{{ $user->name }}</td><td>{{ $user->email }}</td><td>{{ $user->role->label() }}</td><td>{{ $user->active ? 'Activo' : 'Inactivo' }}</td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.users.edit', $user) }}">Editar</a></td></tr>@endforeach
    </tbody></table>
  </div>
</x-layouts.panel>
