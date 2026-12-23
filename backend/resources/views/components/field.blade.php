{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'help' => null, 'placeholder' => null, 'id' => null])
@php
  $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
  $id ??= 'f-'.str_replace('.', '-', $key).'-'.Str::random(4);
  $current = $type === 'password' ? null : old($key, $value instanceof BackedEnum ? $value->value : $value);
  $invalid = $errors->has($key);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'mb-3']) }}>
  @if ($type === 'checkbox')
    <div class="form-check form-switch">
      <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @checked($errors->any() ? old($key) : $value)>
      <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    </div>
  @else
    <label class="form-label" for="{{ $id }}">{{ $label }}@if ($attributes->has('required'))<span class="text-danger" aria-hidden="true"> *</span>@endif</label>
    @if ($options !== null)
      <select id="{{ $id }}" name="{{ $name }}" @class(['form-select', 'is-invalid' => $invalid]) {{ $attributes->except('class') }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $optionValue => $optionLabel)<option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>@endforeach
      </select>
    @elseif ($type === 'textarea')
      <textarea id="{{ $id }}" name="{{ $name }}" @class(['form-control', 'is-invalid' => $invalid]) placeholder="{{ $placeholder }}" {{ $attributes->except('class')->merge(['rows' => 3]) }}>{{ $current }}</textarea>
    @else
      <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ $current }}" @class(['form-control', 'is-invalid' => $invalid]) placeholder="{{ $placeholder }}" {{ $attributes->except('class') }}>
    @endif
    @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
  @endif
  @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
