// SPDX-License-Identifier: AGPL-3.0-only
import { Calendar } from '@fullcalendar/core';
import esLocale from '@fullcalendar/core/locales/es';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';
import timeGridPlugin from '@fullcalendar/timegrid';
import Modal from 'bootstrap/js/dist/modal';
import { notify, request } from './http.js';

const element = document.getElementById('calendar');
const professionalFilter = document.getElementById('calendar-professional');
const isSmall = window.matchMedia('(max-width: 767px)').matches;
const loadedAt = Date.now();
const serverNow = Date.parse(`${element.dataset.now}Z`);

// The server sends the tenant's wall-clock times without an offset. "UTC" shows them
// unchanged, whatever the time zone of the browser is.
const calendar = new Calendar(element, {
  plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
  locale: esLocale,
  timeZone: 'UTC',
  now: () => new Date(serverNow + Date.now() - loadedAt).toISOString(),
  initialView: isSmall ? 'timeGridDay' : 'timeGridWeek',
  headerToolbar: { start: 'prev,next today', center: 'title', end: 'timeGridWeek,timeGridDay,listWeek' },
  allDaySlot: false,
  nowIndicator: true,
  slotMinTime: '06:00:00',
  slotMaxTime: '21:00:00',
  height: 'auto',
  editable: true,
  eventDurationEditable: false,
  events: {
    url: element.dataset.eventsUrl,
    extraParams: () => (professionalFilter.value ? { professional_id: professionalFilter.value } : {}),
    failure: () => notify('No se pudieron cargar las citas.', 'danger'),
  },
  eventClick: ({ event }) => showDetail(event),
  dateClick: ({ dateStr }) => openBooking(dateStr.slice(0, 10)),
  eventDrop: async (info) => {
    if (!window.confirm(`¿Mover la cita de ${info.event.extendedProps.subject}?`)) return info.revert();
    try {
      await request(`${element.dataset.baseUrl}/${info.event.id}/move`, { method: 'PATCH', body: { start: info.event.startStr.slice(0, 19) } });
      notify('Cita reprogramada.');
      calendar.refetchEvents();
    } catch (error) {
      info.revert();
      notify(error.message, 'danger');
    }
  },
});
calendar.render();
professionalFilter.addEventListener('change', () => calendar.refetchEvents());

// --- Detail ---
const detailModal = new Modal('#detail-modal');
const detailActions = document.getElementById('detail-actions');
let current = null;

function showDetail(event) {
  current = event;
  const p = event.extendedProps;
  document.getElementById('detail-title').textContent = p.when;
  const body = document.getElementById('detail-body');
  body.replaceChildren();
  const rows = [['Para', p.subject, p.subjectUrl], ['Contacto', `${p.contact} · ${p.phone}`], ['Servicio', p.service], ['Profesional', p.professional], ['Estado', p.statusLabel], ['Origen', p.source], ['Notas', p.notes]];
  rows.filter(([, value]) => value).forEach(([label, value, url]) => {
    const dt = document.createElement('dt');
    const dd = document.createElement('dd');
    dt.textContent = label;
    if (url) {
      const link = document.createElement('a');
      link.href = url;
      link.textContent = value;
      dd.append(link);
    } else dd.textContent = value;
    body.append(dt, dd);
  });
  const active = ['pending_confirmation', 'confirmed'].includes(p.status);
  const started = event.startStr.slice(0, 19) <= calendar.formatIso(calendar.getOption('now')()).slice(0, 19);
  const visible = { cancelled: active, completed: active && started, no_show: active && started, confirmed: p.status === 'pending_confirmation' };
  detailActions.querySelectorAll('[data-status]').forEach((button) => { button.hidden = !visible[button.dataset.status]; });
  detailActions.hidden = !active;
  detailModal.show();
}

detailActions.addEventListener('click', async (clickEvent) => {
  const status = clickEvent.target.dataset.status;
  if (!status || (status === 'cancelled' && !window.confirm('¿Cancelar esta cita?'))) return;
  try {
    await request(`${element.dataset.baseUrl}/${current.id}/status`, { method: 'PATCH', body: { status } });
    detailModal.hide();
    calendar.refetchEvents();
    notify('Cita actualizada.');
  } catch (error) {
    notify(error.message, 'danger');
  }
});

// --- Booking ---
const bookingModal = new Modal('#booking-modal');
const form = document.getElementById('booking-form');
const slots = document.getElementById('slots');
const search = document.getElementById('subject-search');
const suggestions = document.getElementById('subject-suggestions');

function openBooking(date) {
  form.elements.date.value = date;
  bookingModal.show();
  loadSlots();
}

async function loadSlots() {
  const { service_id: service, professional_id: professional, date } = form.elements;
  if (!service.value || !date.value) return;
  const params = new URLSearchParams({ service_id: service.value, date: date.value });
  if (professional.value) params.set('professional_id', professional.value);
  try {
    const free = await request(`${form.dataset.slotsUrl}?${params}`);
    slots.replaceChildren(...free.map((slot, index) => {
      const wrapper = document.createElement('div');
      const input = Object.assign(document.createElement('input'), { type: 'radio', className: 'btn-check', name: 'slot', id: `slot-${index}`, value: `${slot.start}|${slot.professional_id}`, required: true });
      const label = Object.assign(document.createElement('label'), { className: 'btn btn-sm btn-outline-secondary', htmlFor: input.id, textContent: professional.value ? slot.time : `${slot.time} ${slot.professional}` });
      wrapper.append(input, label);
      return wrapper;
    }));
    if (!free.length) slots.textContent = 'No hay horarios libres ese día.';
  } catch (error) {
    slots.textContent = error.message;
  }
}
document.getElementById('booking-modal').addEventListener('shown.bs.modal', loadSlots);
['service_id', 'professional_id', 'date'].forEach((name) => form.elements[name].addEventListener('change', loadSlots));

let timer;
search.addEventListener('input', () => {
  form.elements.subject_id.value = '';
  clearTimeout(timer);
  timer = setTimeout(async () => {
    if (search.value.trim().length < 2) return suggestions.replaceChildren();
    const results = await request(`${form.dataset.lookupUrl}?${new URLSearchParams({ q: search.value })}`).catch(() => []);
    suggestions.replaceChildren(...results.map((result) => {
      const option = Object.assign(document.createElement('button'), { type: 'button', className: 'list-group-item list-group-item-action', textContent: result.label });
      option.addEventListener('click', () => {
        form.elements.subject_id.value = result.id;
        search.value = result.label;
        suggestions.replaceChildren();
      });
      return option;
    }));
  }, 250);
});

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  const { subject_id: subject, service_id: service, slot, notes } = form.elements;
  if (!subject.value) return notify('Elige a la persona o mascota de la lista.', 'danger');
  const [start, professional] = (form.querySelector('[name="slot"]:checked')?.value ?? '').split('|');
  if (!slot || !start) return notify('Elige un horario.', 'danger');
  try {
    await request(form.dataset.storeUrl, { method: 'POST', body: { subject_id: subject.value, service_id: service.value, professional_id: professional, start, notes: notes.value } });
    bookingModal.hide();
    form.reset();
    calendar.refetchEvents();
    notify('Cita agendada.');
  } catch (error) {
    notify(error.message, 'danger');
    loadSlots();
  }
});
