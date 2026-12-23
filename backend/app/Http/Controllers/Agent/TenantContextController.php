<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\Service;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

final class TenantContextController extends Controller
{
    /**
     * Tenant context
     *
     * Name, labels, policies, active services and professionals.
     */
    public function __invoke(TenantContext $context): JsonResponse
    {
        $tenant = $context->require();
        $settings = $tenant->config();

        return response()->json([
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'vertical' => $tenant->vertical->value,
            'timezone' => $tenant->timezone,
            'today' => now($tenant->timezone)->toDateString(),
            'subject_label' => ['singular' => $settings->subjectSingular(), 'plural' => $settings->subjectPlural()],
            'subject_types' => $settings->subjectTypes(),
            'agent_tone' => $settings->agentTone(),
            'business_hours' => $settings->businessHoursText(),
            'handoff_keywords' => $settings->handoffKeywords(),
            'clinical_records_enabled' => $tenant->hasClinicalRecords(),
            'policies' => [
                'min_booking_notice_hours' => $settings->minBookingNoticeHours(),
                'cancellation_policy_hours' => $settings->cancellationPolicyHours(),
            ],
            'services' => Service::where('active', true)->orderBy('id')->get()->map(fn (Service $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'description' => $s->description,
                'duration_minutes' => $s->duration_minutes,
                'price' => (float) $s->price,
            ]),
            'professionals' => Professional::with('services:services.id')->where('active', true)->orderBy('id')->get()->map(fn (Professional $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'specialty' => $p->specialty,
                'service_ids' => $p->services->pluck('id'),
            ]),
        ]);
    }
}
