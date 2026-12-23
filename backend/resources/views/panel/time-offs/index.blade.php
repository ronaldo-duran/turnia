{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Ausencias">
  @can('create', App\Models\TimeOff::class)
  <form method="post" action="{{ route('panel.time-offs.store') }}" class="card card-body mb-3">
    @csrf
    <div class="row align-items-end">
      <x-field class="col-md-3 mb-3" name="professional_id" label="Profesional" :options="$professionals" required />
      <x-field class="col-md-3 mb-3" name="starts_at" type="datetime-local" label="Desde" required />
      <x-field class="col-md-3 mb-3" name="ends_at" type="datetime-local" label="Hasta" required />
      <x-field class="col-md-3 mb-3" name="reason" label="Motivo" />
    </div>
    <div><button class="btn btn-primary">Registrar ausencia</button></div>
  </form>
  @endcan
  <div class="card table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Profesional</th><th>Desde</th><th>Hasta</th><th>Motivo</th><th></th></tr></thead>
      <tbody>
      @foreach ($timeOffs as $timeOff)
        <tr><td>{{ $timeOff->professional->name }}</td><td>@local($timeOff->starts_at)</td><td>@local($timeOff->ends_at)</td><td>{{ $timeOff->reason }}</td>
          <td class="text-end">@can('delete', $timeOff)<x-delete-button :action="route('panel.time-offs.destroy', $timeOff)" />@endcan</td></tr>
      @endforeach
      </tbody>
    </table>
    @if ($timeOffs->isEmpty())<x-empty>No hay ausencias registradas.</x-empty>@endif
  </div>
  {{ $timeOffs->links() }}
</x-layouts.panel>
