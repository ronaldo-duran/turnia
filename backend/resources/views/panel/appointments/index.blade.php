{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Calendario">
  <x-slot:actions><button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#booking-modal">Nueva cita</button></x-slot:actions>
  <div class="card card-body">
    <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
      <select class="form-select w-auto" id="calendar-professional" aria-label="Filtrar por profesional"><option value="">Todos los profesionales</option>@foreach ($professionals as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
      <span class="legend"><i class="appointment-confirmed"></i>Confirmada <i class="appointment-pending_confirmation"></i>Por confirmar <i class="appointment-completed"></i>Atendida <i class="appointment-no_show"></i>No asistió</span>
    </div>
    <div id="calendar" data-now="{{ $now }}" data-events-url="{{ route('panel.appointments.events') }}" data-base-url="{{ route('panel.appointments.index') }}"></div>
  </div>

  <div class="modal fade" id="booking-modal" tabindex="-1" aria-labelledby="booking-title"><div class="modal-dialog"><form class="modal-content" id="booking-form" data-slots-url="{{ route('panel.appointments.slots') }}" data-lookup-url="{{ route('panel.subjects.lookup') }}" data-store-url="{{ route('panel.appointments.store') }}">
    <div class="modal-header"><h2 class="modal-title fs-5" id="booking-title">Nueva cita</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
      <div class="mb-3 position-relative"><label class="form-label" for="subject-search">{{ ucfirst($tenantConfig->subjectSingular()) }}</label><input class="form-control" id="subject-search" type="search" autocomplete="off" placeholder="Busca por nombre o teléfono" required><input type="hidden" name="subject_id"><div class="list-group suggestions" id="subject-suggestions"></div></div>
      <x-field name="service_id" label="Servicio" :options="$services" required />
      <x-field name="professional_id" label="Profesional" :options="$professionals" placeholder="Cualquiera" />
      <x-field name="date" label="Fecha" type="date" :value="substr($now, 0, 10)" required />
      <fieldset class="mb-3"><legend class="form-label fs-6">Horarios libres</legend><div class="slots" id="slots" aria-live="polite"></div></fieldset>
      <x-field name="notes" label="Notas administrativas" type="textarea" rows="2" help="No escribas aquí información clínica." />
    </div>
    <div class="modal-footer"><button class="btn btn-primary">Agendar</button></div>
  </form></div></div>

  <div class="modal fade" id="detail-modal" tabindex="-1" aria-labelledby="detail-title"><div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h2 class="modal-title fs-5" id="detail-title"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body"><dl class="facts mb-0" id="detail-body"></dl></div>
    <div class="modal-footer" id="detail-actions"><button class="btn btn-outline-danger me-auto" data-status="cancelled">Cancelar cita</button><button class="btn btn-outline-secondary" data-status="no_show">No asistió</button><button class="btn btn-outline-secondary" data-status="completed">Atendida</button><button class="btn btn-primary" data-status="confirmed">Confirmar</button></div>
  </div></div></div>
</x-layouts.panel>
