{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@props(['action', 'confirm' => '¿Eliminar este registro?'])
<form method="post" action="{{ $action }}" data-confirm="{{ $confirm }}" class="d-inline">
  @csrf @method('delete')
  <button class="btn btn-sm btn-outline-danger" aria-label="Eliminar" title="Eliminar"><i class="bi bi-trash"></i></button>
</form>
