{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($isVet = $tenant->vertical === App\Enums\Vertical::Veterinary)
<x-layouts.panel :title="ucfirst($tenantConfig->subjectPlural())">
  <x-slot:actions><a class="btn btn-primary" href="{{ route('panel.subjects.create') }}">Agregar {{ $tenantConfig->subjectSingular() }}</a></x-slot:actions>
  <form class="search mb-3" role="search"><input class="form-control" type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre, contacto o teléfono" aria-label="Buscar"></form>
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Nombre</th>@if ($isVet)<th>Especie y raza</th>@endif<th>Contacto</th></tr></thead>
      <tbody>
      @foreach ($subjects as $subject)
        <tr><td><a class="fw-semibold" href="{{ route('panel.subjects.show', $subject) }}">{{ $subject->name }}</a></td>
          @if ($isVet)<td>{{ collect([$subject->details()['species'] ?? null, $subject->details()['breed'] ?? null])->filter()->join(', ') }}</td>@endif
          <td>{{ $subject->contact->name }} <span class="text-secondary">{{ $subject->contact->phone }}</span></td></tr>
      @endforeach
      </tbody>
    </table>
    @if ($subjects->isEmpty())<x-empty>{{ $q ? 'Nada coincide con la búsqueda.' : 'Todavía no hay registros.' }}</x-empty>@endif
  </div>
  {{ $subjects->links() }}
</x-layouts.panel>
