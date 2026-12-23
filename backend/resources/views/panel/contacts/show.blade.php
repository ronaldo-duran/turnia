{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$contact->name" :subtitle="$contact->phone.($contact->email ? ' · '.$contact->email : '')">
  <x-slot:actions><a class="btn btn-outline-secondary" href="{{ route('panel.contacts.edit', $contact) }}">Editar</a></x-slot:actions>
  <div class="row g-3">
    <div class="col-lg-5"><section class="card">
      <div class="card-body d-flex align-items-center"><h2 class="me-auto mb-0">{{ ucfirst($tenantConfig->subjectPlural()) }}</h2><a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.subjects.create', ['contact_id' => $contact->id]) }}">Agregar</a></div>
      <div class="list-group list-group-flush">
        @foreach ($contact->subjects as $subject)<a class="list-group-item list-group-item-action" href="{{ route('panel.subjects.show', $subject) }}"><span class="fw-semibold">{{ $subject->name }}</span> <span class="text-secondary">{{ $subject->details()['species'] ?? '' }}</span></a>@endforeach
      </div>
      @if ($contact->subjects->isEmpty())<x-empty>Sin registros.</x-empty>@endif
    </section></div>
    <div class="col-lg-7"><section class="card"><div class="card-body"><h2 class="mb-0">Últimas citas</h2></div>@include('panel.partials.appointments', ['showSubject' => true])</section></div>
  </div>
</x-layouts.panel>
