{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($days = [1 => 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'])
<x-layouts.panel title="Profesionales">
  @can('create', App\Models\Professional::class)<x-slot:actions><a class="btn btn-primary" href="{{ route('panel.professionals.create') }}">Nuevo profesional</a></x-slot:actions> @endcan
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Nombre</th><th>Servicios</th><th>Horario</th><th>Estado</th><th></th></tr></thead>
      <tbody>
      @foreach ($professionals as $professional)
        <tr><td><span class="fw-semibold">{{ $professional->name }}</span><span class="d-block small text-secondary">{{ $professional->specialty }}</span></td>
          <td class="small">{{ $professional->services->pluck('name')->join(', ') ?: 'Ninguno' }}</td>
          <td class="small">@forelse ($professional->schedules->sortBy(['start_time', 'weekday'])->groupBy(fn ($s) => substr($s->start_time, 0, 5).' a '.substr($s->end_time, 0, 5)) as $range => $items)<div class="text-nowrap">{{ $items->map(fn ($s) => $days[$s->weekday])->join(', ') }}: {{ $range }}</div>@empty Sin horario @endforelse</td>
          <td>{{ $professional->active ? 'Activo' : 'Inactivo' }}</td>
          <td class="text-end">@can('update', $professional)<a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.professionals.edit', $professional) }}">Editar</a>@endcan</td></tr>
      @endforeach
      </tbody>
    </table>
    @if ($professionals->isEmpty())<x-empty>Agrega a quienes atienden citas.</x-empty>@endif
  </div>
</x-layouts.panel>
