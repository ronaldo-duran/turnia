{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Negocios">
  <x-slot:actions><a class="btn btn-primary" href="{{ route('admin.tenants.create') }}">Nuevo negocio</a></x-slot:actions>
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Nombre</th><th>Identificador</th><th>Tipo</th><th>Usuarios</th><th></th></tr></thead>
      <tbody>
      @foreach ($tenants as $item)
        <tr>
          <td class="fw-semibold">{{ $item->name }}</td><td><code>{{ $item->slug }}</code></td><td>{{ $item->vertical->label() }}</td><td>{{ $item->users_count }}</td>
          <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.tenants.edit', $item) }}">Editar</a>
            <x-delete-button :action="route('admin.tenants.destroy', $item)" confirm="¿Eliminar este negocio? Solo se puede si no tiene información." /></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    @if ($tenants->isEmpty())<x-empty>Todavía no hay negocios.</x-empty>@endif
  </div>
</x-layouts.panel>
