{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Asesorías" subtitle="Conversaciones que el agente pasó a una persona. Se responden en Chatwoot.">
  <div class="d-grid gap-3">
    @foreach ($handoffs as $handoff)
      <article class="card card-body">
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
          <strong class="me-auto">{{ $handoff->contact->name ?? 'Sin registrar' }} <span class="fw-normal text-secondary">{{ $handoff->phone }}</span></strong>
          <span class="small text-secondary">@local($handoff->created_at)</span><x-status :value="$handoff->status" />
        </div>
        <p class="prose mb-2">{{ $handoff->summary }}</p>
        @if ($handoff->status === App\Enums\HandoffStatus::Open)<form method="post" action="{{ route('panel.handoffs.resolve', $handoff) }}">@csrf @method('patch')<button class="btn btn-sm btn-outline-secondary">Marcar resuelto</button></form>@endif
      </article>
    @endforeach
  </div>
  @if ($handoffs->isEmpty())<div class="card"><x-empty>Nadie ha pedido un asesor.</x-empty></div>@endif
  {{ $handoffs->links() }}
</x-layouts.panel>
