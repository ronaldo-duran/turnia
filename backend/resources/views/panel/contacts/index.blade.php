{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Contactos">
  <x-slot:actions><a class="btn btn-primary" href="{{ route('panel.contacts.create') }}">Nuevo contacto</a></x-slot:actions>
  <form class="search mb-3" role="search"><input class="form-control" type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre o teléfono" aria-label="Buscar contactos"></form>
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Nombre</th><th>Teléfono</th><th>{{ ucfirst($tenantConfig->subjectPlural()) }}</th></tr></thead>
      <tbody>
      @foreach ($contacts as $contact)
        <tr><td><a class="fw-semibold" href="{{ route('panel.contacts.show', $contact) }}">{{ $contact->name }}</a></td><td>{{ $contact->phone }}</td><td>{{ $contact->subjects->pluck('name')->join(', ') }}</td></tr>
      @endforeach
      </tbody>
    </table>
    @if ($contacts->isEmpty())<x-empty>{{ $q ? 'Ningún contacto coincide con la búsqueda.' : 'Todavía no hay contactos.' }}</x-empty>@endif
  </div>
  {{ $contacts->links() }}
</x-layouts.panel>
