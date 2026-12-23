{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<div class="row g-2 mb-2" data-row>
  @foreach (['drug' => ['Medicamento', 4], 'dose' => ['Dosis', 3], 'frequency' => ['Frecuencia', 2], 'duration' => ['Duración', 2]] as $key => [$label, $width])
    <div class="col-6 col-md-{{ $width }}"><input class="form-control" name="prescriptions[{{ $i }}][{{ $key }}]" value="{{ $row[$key] ?? '' }}" placeholder="{{ $label }}" aria-label="{{ $label }}"></div>
  @endforeach
  <div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger" data-row-remove aria-label="Quitar"><i class="bi bi-x-lg"></i></button></div>
</div>
