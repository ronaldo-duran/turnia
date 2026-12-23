{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Vacunas" subtitle="Ordenadas por próxima dosis">
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Próxima</th><th>{{ ucfirst($tenantConfig->subjectSingular()) }}</th><th>Vacuna</th><th>Aplicada</th><th>Contacto</th></tr></thead><tbody>
      @foreach ($vaccinations as $vaccination)<tr><td class="text-nowrap">{{ $vaccination->next_due_at?->format('d/m/Y') ?? '—' }}</td><td><a href="{{ route('panel.subjects.show', $vaccination->subject_id) }}">{{ $vaccination->subject->name }}</a></td><td>{{ $vaccination->vaccine_name }}</td><td>{{ $vaccination->applied_at->format('d/m/Y') }}</td><td>{{ $vaccination->subject->contact->name }} <span class="text-secondary">{{ $vaccination->subject->contact->phone }}</span></td></tr>@endforeach
    </tbody></table>
    @if ($vaccinations->isEmpty())<x-empty>Registra vacunas desde la ficha de cada {{ $tenantConfig->subjectSingular() }}.</x-empty>@endif
  </div>
  {{ $vaccinations->links() }}
</x-layouts.panel>
