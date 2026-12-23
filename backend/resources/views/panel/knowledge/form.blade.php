{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$document->exists ? 'Editar documento' : 'Nuevo documento'">
  <form method="post" action="{{ $document->exists ? route('panel.knowledge.update', $document) : route('panel.knowledge.store') }}" class="card card-body form-narrow">
    @csrf @if ($document->exists) @method('put') @endif
    <x-field name="title" label="Título" :value="$document->title" required />
    <x-field name="content" label="Contenido" type="textarea" rows="14" :value="$document->content" required help="Separa cada tema con una línea en blanco: el agente busca por párrafos." />
    <x-form-actions :back="route('panel.knowledge.index')" />
  </form>
</x-layouts.panel>
