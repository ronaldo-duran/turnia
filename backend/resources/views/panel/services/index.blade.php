{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Servicios">
  @can('create', App\Models\Service::class)<x-slot:actions><a class="btn btn-primary" href="{{ route('panel.services.create') }}">Nuevo servicio</a></x-slot:actions> @endcan
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Servicio</th><th class="text-end">Duración</th><th class="text-end">Preparación</th><th class="text-end">Precio</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      @foreach ($services as $service)
        <tr><td><span class="fw-semibold">{{ $service->name }}</span><span class="d-block small text-secondary">{{ $service->description }}</span></td>
          <td class="text-end text-nowrap">{{ $service->duration_minutes }} min</td><td class="text-end text-nowrap">{{ $service->buffer_minutes }} min</td><td class="text-end text-nowrap">${{ number_format((float) $service->price, 0, ',', '.') }}</td>
          <td>{{ $service->active ? 'Activo' : 'Inactivo' }}</td>
          <td class="text-end text-nowrap">@can('update', $service)<a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.services.edit', $service) }}">Editar</a> <x-delete-button :action="route('panel.services.destroy', $service)" />@endcan</td></tr>
      @endforeach
      </tbody>
    </table>
    @if ($services->isEmpty())<x-empty>Crea el primer servicio para poder agendar citas.</x-empty>@endif
  </div>
</x-layouts.panel>
