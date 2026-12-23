{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<div class="row g-2 mb-2 align-items-center" data-row>
  <div class="col-5"><select class="form-select" name="schedules[{{ $i }}][weekday]" aria-label="Día">@foreach ($days as $value => $label)<option value="{{ $value }}" @selected((int) $row['weekday'] === $value)>{{ $label }}</option>@endforeach</select></div>
  <div class="col-3"><input class="form-control" type="time" name="schedules[{{ $i }}][start_time]" value="{{ $row['start_time'] }}" aria-label="Desde" required></div>
  <div class="col-3"><input class="form-control" type="time" name="schedules[{{ $i }}][end_time]" value="{{ $row['end_time'] }}" aria-label="Hasta" required></div>
  <div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger" data-row-remove aria-label="Quitar franja"><i class="bi bi-x-lg"></i></button></div>
</div>
