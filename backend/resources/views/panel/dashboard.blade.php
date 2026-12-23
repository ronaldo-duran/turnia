{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Resumen">
  <div class="stats">
    @foreach ([[$today->count(), 'Citas hoy', 'panel.appointments.index'], [$pending, 'Por confirmar', 'panel.appointments.index'], [$openHandoffs, 'Esperan un asesor', 'panel.handoffs.index'], [$dueReminders, 'Recordatorios esta semana', 'panel.reminders.index']] as [$count, $label, $route])
      <a class="stat" href="{{ route($route) }}"><span class="stat-value">{{ $count }}</span><span>{{ $label }}</span></a>
    @endforeach
  </div>
  <div class="row g-3">
    <div class="col-lg-7"><section class="card h-100"><div class="card-body"><h2>Citas de hoy</h2></div>
      <ul class="list-group list-group-flush">
      @foreach ($today as $appointment)
        <li class="list-group-item d-flex gap-3 align-items-center">
          <span class="time">{{ App\Support\LocalTime::local($appointment->starts_at)->format('H:i') }}</span>
          <span class="me-auto"><a class="fw-semibold" href="{{ route('panel.subjects.show', $appointment->subject_id) }}">{{ $appointment->subject->name }}</a><span class="d-block small text-secondary">{{ $appointment->service->name }} con {{ $appointment->professional->name }}</span></span>
          <x-status :value="$appointment->status" />
        </li>
      @endforeach
      </ul>
      @if ($today->isEmpty())<x-empty>No hay citas para hoy.</x-empty>@endif
    </section></div>
    <div class="col-lg-5"><section class="card h-100"><div class="card-body"><h2>Próximos 14 días</h2><div class="chart"><canvas data-bar-chart='@json($chart)' role="img" aria-label="Citas por día en los próximos 14 días"></canvas></div></div></section></div>
  </div>
</x-layouts.panel>
