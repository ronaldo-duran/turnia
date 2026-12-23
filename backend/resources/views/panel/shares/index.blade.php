{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
@php($Status = App\Enums\ShareAuthorizationStatus::class)
<x-layouts.panel title="Solicitudes de envío" subtitle="Historias clínicas que un responsable autorizó compartir con un tercero">
  <div class="d-grid gap-3">
  @foreach ($shares as $share)
    <article class="card card-body">
      <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><h2 class="mb-0 me-auto">{{ $share->subject->name }} <span class="fw-normal text-secondary">de {{ $share->contact->name }}</span></h2><x-status :value="$share->status" /></div>
      <dl class="facts">
        <dt>Destinatario</dt><dd>{{ $share->recipient_name }} · {{ collect([$share->recipient_email, $share->recipient_phone])->filter()->join(' · ') }}</dd>
        <dt>Alcance</dt><dd>{{ $share->scope->label() }}@if ($share->scope_from) del {{ $share->scope_from->format('d/m/Y') }} al {{ $share->scope_to->format('d/m/Y') }}@endif</dd>
        <dt>Autorización</dt><dd>«{{ $share->evidence }}» <span class="d-block small text-secondary">@local($share->authorized_at) por {{ $share->channel->label() }}</span></dd>
        @if ($share->processor)<dt>Procesada por</dt><dd>{{ $share->processor->name }}, @local($share->processed_at)@if ($share->rejection_reason) · {{ $share->rejection_reason }}@endif</dd>@endif
      </dl>
      <div class="d-flex flex-wrap gap-2">
        @if ($share->status === $Status::Requested)
          <form method="post" action="{{ route('panel.shares.approve', $share) }}">@csrf<button class="btn btn-primary">Aprobar</button></form>
          <form method="post" action="{{ route('panel.shares.reject', $share) }}" class="d-flex gap-2">@csrf<input class="form-control" name="reason" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo" required><button class="btn btn-outline-danger">Rechazar</button></form>
        @elseif ($share->status === $Status::ApprovedByClinic)
          @if ($share->recipient_email)<form method="post" action="{{ route('panel.shares.send', $share) }}" data-confirm="Se enviará la historia clínica a {{ $share->recipient_email }}. ¿Enviar?">@csrf<button class="btn btn-primary">Enviar por correo</button></form>@endif
          <a class="btn btn-outline-secondary" href="{{ route('panel.shares.pdf', $share) }}">Descargar PDF</a>
          <form method="post" action="{{ route('panel.shares.mark-sent', $share) }}">@csrf<button class="btn btn-outline-secondary">Marcar como enviada</button></form>
        @endif
      </div>
    </article>
  @endforeach
  </div>
  @if ($shares->isEmpty())<div class="card"><x-empty>No hay solicitudes.</x-empty></div>@endif
  {{ $shares->links() }}
</x-layouts.panel>
