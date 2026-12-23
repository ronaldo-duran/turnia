{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel title="Base de conocimiento" subtitle="El agente responde preguntas frecuentes solo con lo que está aquí">
  @can('create', App\Models\KnowledgeDocument::class)<x-slot:actions><a class="btn btn-primary" href="{{ route('panel.knowledge.create') }}">Nuevo documento</a></x-slot:actions> @endcan
  <div class="card table-responsive">
    <table class="table align-middle mb-0"><thead><tr><th>Documento</th><th>Actualizado</th><th></th></tr></thead><tbody>
      @foreach ($documents as $document)<tr><td><span class="fw-semibold">{{ $document->title }}</span><span class="d-block small text-secondary">{{ Str::limit($document->content, 120) }}</span></td><td class="text-nowrap">@local($document->updated_at)</td><td class="text-end text-nowrap">@can('update', $document)<a class="btn btn-sm btn-outline-secondary" href="{{ route('panel.knowledge.edit', $document) }}">Editar</a> <x-delete-button :action="route('panel.knowledge.destroy', $document)" />@endcan</td></tr>@endforeach
    </tbody></table>
    @if ($documents->isEmpty())<x-empty>Agrega precios, ubicación y políticas para que el agente pueda responder.</x-empty>@endif
  </div>
</x-layouts.panel>
