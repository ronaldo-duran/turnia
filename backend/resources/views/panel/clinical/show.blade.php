{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<x-layouts.panel :title="$record->reason_for_visit" :subtitle="$record->subject->name.' · '.App\Support\LocalTime::label($record->occurred_at)">
  <x-slot:actions>
    @can('update', $record)<a class="btn btn-outline-secondary" href="{{ route('panel.clinical.edit', $record) }}">Editar borrador</a>
      <form method="post" action="{{ route('panel.clinical.sign', $record) }}" data-confirm="Después de firmar no podrás modificar ni borrar este registro. ¿Firmar?">@csrf<button class="btn btn-primary">Firmar</button></form>@endcan
    <a class="btn btn-outline-secondary" href="{{ route('panel.clinical.index', $record->subject) }}">Volver</a>
  </x-slot:actions>
  <article class="card card-body form-narrow mb-3">
    <p>@if ($record->isSigned())<span class="status status-ok">Firmado</span> por {{ $record->author->name }} el @local($record->signed_at)@else<span class="status status-warn">Borrador</span> de {{ $record->author->name }}@endif</p>
    <dl class="facts">
      @foreach (['Anamnesis' => $record->anamnesis, 'Diagnóstico' => $record->diagnosis, 'Plan de tratamiento' => $record->treatment_plan, 'Observaciones' => $record->observations] as $label => $value)@if ($value)<dt>{{ $label }}</dt><dd class="prose">{{ $value }}</dd>@endif @endforeach
      @foreach ($record->physical_exam as $key => $value)<dt>{{ __('clinical.exam.'.$key) }}</dt><dd>{{ $value }}</dd>@endforeach
      @foreach ($record->prescriptions as $prescription)<dt>{{ $loop->first ? 'Fórmula' : '' }}</dt><dd>{{ implode(' · ', $prescription) }}</dd>@endforeach
    </dl>
  </article>
  <section class="card card-body form-narrow"><h2>Notas aclaratorias</h2>
    @forelse ($record->addenda as $addendum)<div class="addendum"><p class="small text-secondary mb-1">{{ $addendum->author->name }} · @local($addendum->created_at)</p><p class="prose mb-0">{{ $addendum->content }}</p></div>@empty<p class="text-secondary">Sin notas.</p>@endforelse
    @can('addAddendum', $record)<form method="post" action="{{ route('panel.clinical.addendum', $record) }}">@csrf<x-field name="content" label="Agregar nota" type="textarea" required /><button class="btn btn-outline-secondary">Agregar nota</button></form>@endcan
  </section>
</x-layouts.panel>
