<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Domain\Clinical\ClinicalRecordService;
use App\Enums\ReminderStatus;
use App\Enums\ServiceRecordType;
use App\Enums\Vertical;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\ReminderResource;
use App\Http\Resources\Agent\SubjectResource;
use App\Models\Contact;
use App\Models\ServiceRecord;
use App\Models\Vaccination;
use App\Support\LocalTime;
use App\Support\Tenancy\TenantContext;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class SubjectController extends Controller
{
    use OwnedByContact;

    public function __construct(private readonly TenantContext $context) {}

    /** Register a subject (a pet, or the customer) */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'type' => ['required', Rule::in($this->context->require()->config()->subjectTypes())],
            'name' => ['required', 'string', 'max:120'],
            'birthdate' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'species' => ['nullable', 'string', 'max:60'],
            'breed' => ['nullable', 'string', 'max:60'],
        ]);
        $subject = Contact::findOrFail((int) $data['contact_id'])->subjects()->create([
            'type' => $data['type'],
            'name' => $data['name'],
            'birthdate' => $data['birthdate'] ?? null,
            'attributes' => array_filter(['species' => $data['species'] ?? null, 'breed' => $data['breed'] ?? null]),
        ]);

        return (new SubjectResource($subject))->response()->setStatusCode(201);
    }

    /**
     * Summary of a subject
     *
     * Veterinary tenants: administrative data only (vaccinations, due dates and the date of the
     * last visit). It never includes diagnoses or any other clinical content.
     */
    #[QueryParameter('contact_id', 'Owner of the subject. Anyone else gets a 404.', required: true, type: 'int')]
    public function summary(Request $request, int $subject, ClinicalRecordService $clinical): JsonResponse
    {
        $subject = $this->ownedSubject($request, $subject);
        if ($this->context->require()->vertical === Vertical::Veterinary) {
            $vaccinations = $subject->vaccinations()->orderByDesc('applied_at')->limit(10)->get();

            return response()->json([
                'id' => $subject->id,
                'name' => $subject->name,
                'vaccinations' => $vaccinations->map(fn (Vaccination $v) => [
                    'vaccine' => $v->vaccine_name,
                    'applied_at' => $v->applied_at->toDateString(),
                    'next_due_at' => $v->next_due_at?->toDateString(),
                ]),
                'last_visit_date' => ($visit = $clinical->lastVisitAt($subject)) ? LocalTime::local($visit)->toDateString() : null,
            ]);
        }

        return response()->json([
            'id' => $subject->id,
            'name' => $subject->name,
            'services' => $subject->serviceRecords()->with('professional')->where('type', ServiceRecordType::Service)->orderByDesc('occurred_at')->limit(5)->get()->map(fn (ServiceRecord $r) => [
                'date' => LocalTime::local($r->occurred_at)->toDateString(),
                'summary' => $r->summary,
                'professional' => $r->professional->name,
            ]),
        ]);
    }

    /** Pending reminders of a subject */
    #[QueryParameter('contact_id', 'Owner of the subject. Anyone else gets a 404.', required: true, type: 'int')]
    public function reminders(Request $request, int $subject): AnonymousResourceCollection
    {
        return ReminderResource::collection(
            $this->ownedSubject($request, $subject)->reminders()->where('status', '!=', ReminderStatus::Done)->orderBy('due_date')->limit(10)->get()
        );
    }
}
