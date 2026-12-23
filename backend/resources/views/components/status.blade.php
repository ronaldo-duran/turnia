{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@props(['value'])
@php
  $tone = match ($value->value) {
    'confirmed', 'sent', 'resolved', 'done' => 'ok',
    'pending_confirmation', 'requested', 'open', 'pending' => 'warn',
    'cancelled', 'rejected', 'no_show' => 'bad',
    default => 'neutral',
  };
@endphp
<span class="status status-{{ $tone }}">{{ $value->label() }}</span>
