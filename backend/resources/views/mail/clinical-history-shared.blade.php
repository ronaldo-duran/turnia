{{-- SPDX-License-Identifier: AGPL-3.0-only --}}
<p>Hola, {{ $authorization->recipient_name }}:</p>
<p>{{ $clinicName }} te comparte la historia clínica de <strong>{{ $authorization->subject->name }}</strong>, con autorización de {{ $authorization->contact->name }}, su responsable, registrada el {{ $authorization->authorized_at->format('d/m/Y') }}.</p>
<p>Este documento es privado y está sometido a reserva. Úsalo solo para la atención del paciente.</p>
