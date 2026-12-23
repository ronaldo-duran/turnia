<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support;

use App\Enums\SubjectType;
use App\Enums\Vertical;

/** Typed view over tenants.settings, with defaults per vertical. */
final readonly class TenantSettings
{
    /** @param array<string, mixed> $values */
    private function __construct(private array $values) {}

    /** @param array<string, mixed>|null $stored */
    public static function make(Vertical $vertical, ?array $stored): self
    {
        return new self(array_replace(self::defaults($vertical), array_filter($stored ?? [], fn ($v) => $v !== null)));
    }

    /** @return array<string, mixed> */
    public static function defaults(Vertical $vertical): array
    {
        $common = [
            'min_booking_notice_hours' => 2,
            'cancellation_policy_hours' => 12,
            'slot_interval_minutes' => 30,
            'agent_tone' => 'cercano, claro y breve',
            'business_hours_text' => '',
            'handoff_keywords' => [],
            'clinical_records_enabled' => false,
        ];

        return $common + match ($vertical) {
            Vertical::Veterinary => [
                'subject_label' => ['singular' => 'mascota', 'plural' => 'mascotas'],
                'subject_types' => [SubjectType::Pet->value],
            ],
            Vertical::BeautySalon => [
                'subject_label' => ['singular' => 'cliente', 'plural' => 'clientes'],
                'subject_types' => [SubjectType::Oneself->value],
            ],
            Vertical::Other => [
                'subject_label' => ['singular' => 'cliente', 'plural' => 'clientes'],
                'subject_types' => SubjectType::values(),
            ],
        };
    }

    public function subjectSingular(): string
    {
        return (string) $this->values['subject_label']['singular'];
    }

    public function subjectPlural(): string
    {
        return (string) $this->values['subject_label']['plural'];
    }

    /** @return list<string> */
    public function subjectTypes(): array
    {
        return array_values($this->values['subject_types']);
    }

    public function minBookingNoticeHours(): int
    {
        return (int) $this->values['min_booking_notice_hours'];
    }

    public function cancellationPolicyHours(): int
    {
        return (int) $this->values['cancellation_policy_hours'];
    }

    public function slotIntervalMinutes(): int
    {
        return max(5, (int) $this->values['slot_interval_minutes']);
    }

    public function agentTone(): string
    {
        return (string) $this->values['agent_tone'];
    }

    public function businessHoursText(): string
    {
        return (string) $this->values['business_hours_text'];
    }

    /** @return list<string> */
    public function handoffKeywords(): array
    {
        return array_values($this->values['handoff_keywords']);
    }

    public function clinicalRecordsEnabled(): bool
    {
        return (bool) $this->values['clinical_records_enabled'];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->values;
    }
}
