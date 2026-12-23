{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@props(['title', 'subtitle' => null])
@php
  use App\Models;
  $user = auth()->user();
  $config = $tenant?->config();
  $isVet = $tenant?->vertical === App\Enums\Vertical::Veterinary;
  $nav = $tenant === null
    ? ['Plataforma' => [['admin.tenants.index', 'admin.tenants.*', 'buildings', 'Negocios', true]]]
    : [
      'Día a día' => [
        ['panel.dashboard', 'panel.dashboard', 'speedometer2', 'Resumen', true],
        ['panel.appointments.index', 'panel.appointments.*', 'calendar3', 'Calendario', true],
        ['panel.handoffs.index', 'panel.handoffs.*', 'headset', 'Asesorías', true],
        ['panel.reminders.index', 'panel.reminders.*', 'bell', 'Recordatorios', true],
      ],
      'Personas' => [
        ['panel.contacts.index', 'panel.contacts.*', 'person-lines-fill', 'Contactos', true],
        ['panel.subjects.index', 'panel.subjects.*', $isVet ? 'heart' : 'person', ucfirst($config->subjectPlural()), true],
        ['panel.service-records.index', 'panel.service-records.*', 'journal-text', 'Historial de servicios', ! $isVet],
        ['panel.vaccinations.index', 'panel.vaccinations.*', 'shield-check', 'Vacunas', $isVet],
      ],
      'Historia clínica' => [
        ['panel.shares.index', 'panel.shares.*', 'send-check', 'Solicitudes de envío', $user->can('viewAny', Models\RecordShareAuthorization::class)],
        ['panel.clinical.access-log', 'panel.clinical.access-log', 'eye', 'Bitácora de accesos', $tenant->hasClinicalRecords() && $user->can('viewAny', Models\ClinicalRecordAccessLog::class)],
      ],
      'Configuración' => [
        ['panel.services.index', 'panel.services.*', 'tags', 'Servicios', true],
        ['panel.professionals.index', 'panel.professionals.*', 'person-badge', 'Profesionales', true],
        ['panel.time-offs.index', 'panel.time-offs.*', 'calendar-x', 'Ausencias', true],
        ['panel.knowledge.index', 'panel.knowledge.*', 'book', 'Base de conocimiento', true],
        ['panel.users.index', 'panel.users.*', 'people', 'Equipo', $user->can('viewAny', Models\User::class)],
      ],
    ];
@endphp
<x-layouts.base :title="$title">
  <div class="shell">
    <aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-label="Menú principal">
      <div class="sidebar-brand">
        <span class="brand">Turnia</span>
        <span class="text-secondary small text-truncate">{{ $tenant?->name ?? 'Administración' }}</span>
      </div>
      <nav>
        @foreach ($nav as $group => $items)
          @php($visible = array_filter($items, fn ($item) => $item[4]))
          @if ($visible)
            <p class="nav-group">{{ $group }}</p>
            @foreach ($visible as [$route, $pattern, $icon, $label])
              <a href="{{ route($route) }}" @class(['nav-item-link', 'active' => request()->routeIs($pattern)]) @if (request()->routeIs($pattern)) aria-current="page" @endif>
                <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}
              </a>
            @endforeach
          @endif
        @endforeach
      </nav>
      <form method="post" action="{{ route('logout') }}" class="sidebar-user">
        @csrf
        <div class="text-truncate"><strong class="d-block text-truncate">{{ $user->name }}</strong><span class="small text-secondary">{{ $user->role->label() }}</span></div>
        <button class="btn btn-sm btn-outline-secondary" title="Cerrar sesión" aria-label="Cerrar sesión"><i class="bi bi-box-arrow-right"></i></button>
      </form>
    </aside>

    <main class="content">
      <header class="page-header">
        <button class="btn btn-outline-secondary d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Abrir menú"><i class="bi bi-list"></i></button>
        <div class="me-auto"><h1>{{ $title }}</h1>@if ($subtitle)<p class="text-secondary mb-0">{{ $subtitle }}</p>@endif</div>
        {{ $actions ?? '' }}
      </header>
      @foreach (['success' => 'success', 'error' => 'danger'] as $key => $style)
        @if (session($key))<div class="alert alert-{{ $style }}" role="alert">{{ session($key) }}</div>@endif
      @endforeach
      @if ($errors->any())<div class="alert alert-danger" role="alert">Revisa los campos marcados. {{ $errors->first() }}</div>@endif
      {{ $slot }}
    </main>
  </div>
  <div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts" aria-live="polite"></div>
</x-layouts.base>
