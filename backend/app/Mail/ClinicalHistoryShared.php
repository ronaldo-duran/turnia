<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Mail;

use App\Models\RecordShareAuthorization;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Not queued on purpose: the PDF must not sit in Redis. */
final class ClinicalHistoryShared extends Mailable
{
    public function __construct(
        public readonly string $clinicName,
        public readonly RecordShareAuthorization $authorization,
        private readonly string $pdf,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Historia clínica de '.$this->authorization->subject->name.' — '.$this->clinicName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.clinical-history-shared');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, 'historia-clinica.pdf')->withMime('application/pdf')];
    }
}
