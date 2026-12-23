{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Historia clínica</title>
<style>
  @page { margin: 2cm 1.8cm; }
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #222; }
  h1 { font-size: 17px; margin: 0; } h2 { font-size: 12px; margin: 0 0 6px; }
  .muted { color: #666; } .record { border-top: 1px solid #999; padding: 10px 0; }
  table { width: 100%; border-collapse: collapse; margin: 8px 0; } td { padding: 3px 4px; vertical-align: top; }
  .label { font-weight: bold; width: 130px; } .addendum { border-left: 3px solid #bbb; padding-left: 8px; margin: 6px 0; }
  .text { white-space: pre-line; }
</style>
</head>
<body>
  <h1>{{ $tenant->name }}</h1>
  <p class="muted">Historia clínica veterinaria · Documento privado sometido a reserva</p>
  <table>
    <tr><td class="label">Paciente</td><td>{{ $subject->name }}</td><td class="label">Responsable</td><td>{{ $subject->contact->name }}</td></tr>
    <tr>
      <td class="label">Especie y raza</td><td>{{ implode(', ', array_filter([$subject->details()['species'] ?? null, $subject->details()['breed'] ?? null])) ?: '—' }}</td>
      <td class="label">Nacimiento</td><td>{{ $subject->birthdate?->format('d/m/Y') ?? '—' }}</td>
    </tr>
    <tr><td class="label">Alcance</td><td colspan="3">{{ $from || $to ? 'Del '.($from?->format('d/m/Y') ?? 'inicio').' al '.($to?->format('d/m/Y') ?? 'presente') : 'Historia completa' }}</td></tr>
    <tr><td class="label">Generado</td><td colspan="3">{{ $generatedAt->format('d/m/Y H:i') }} por {{ $generatedBy->name }}</td></tr>
  </table>

  @forelse ($records as $record)
    <div class="record">
      <h2>{{ $record->occurred_at->setTimezone($tenant->timezone)->format('d/m/Y H:i') }} · {{ $record->reason_for_visit }}</h2>
      <table>
        @foreach (['Anamnesis' => $record->anamnesis, 'Diagnóstico' => $record->diagnosis, 'Plan de tratamiento' => $record->treatment_plan, 'Observaciones' => $record->observations] as $label => $value)
          @if ($value)<tr><td class="label">{{ $label }}</td><td class="text">{{ $value }}</td></tr>@endif
        @endforeach
        @if ($record->physical_exam)
          <tr><td class="label">Examen físico</td><td>@foreach ($record->physical_exam as $key => $value){{ __('clinical.exam.'.$key) }}: {{ $value }}@if (! $loop->last) · @endif @endforeach</td></tr>
        @endif
        @foreach ($record->prescriptions as $prescription)
          <tr><td class="label">{{ $loop->first ? 'Fórmula' : '' }}</td><td>{{ implode(' · ', array_filter($prescription)) }}</td></tr>
        @endforeach
      </table>
      @foreach ($record->addenda as $addendum)
        <div class="addendum"><strong>Nota aclaratoria</strong> · {{ $addendum->created_at?->setTimezone($tenant->timezone)->format('d/m/Y H:i') }} · {{ $addendum->author->name }}<br>{{ $addendum->content }}</div>
      @endforeach
      <p class="muted">Firmado por {{ $record->author->name }} el {{ $record->signed_at->setTimezone($tenant->timezone)->format('d/m/Y H:i') }}</p>
    </div>
  @empty
    <p>No hay registros firmados en el alcance indicado.</p>
  @endforelse
</body>
</html>
