<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Domain\Clinical\ClinicalHistoryPdf;
use App\Domain\Clinical\ClinicalRecordService;
use App\Http\Controllers\Controller;
use App\Models\ClinicalRecord;
use App\Models\ClinicalRecordAccessLog;
use App\Models\Subject;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Content is read only through ClinicalRecordService and ClinicalHistoryPdf, which authorize and log. */
final class ClinicalRecordController extends Controller
{
    public const EXAM_FIELDS = ['weight_kg', 'temperature_c', 'heart_rate', 'respiratory_rate', 'mucous_membranes', 'capillary_refill', 'body_condition'];

    public function __construct(private readonly ClinicalRecordService $records, private readonly TenantContext $context) {}

    public function index(Request $request, Subject $subject): View
    {
        return view('panel.clinical.index', ['subject' => $subject->load('contact'), 'records' => $this->records->history($this->user($request), $subject)]);
    }

    public function create(Subject $subject): View
    {
        Gate::authorize('create', ClinicalRecord::class);

        return view('panel.clinical.form', ['subject' => $subject, 'record' => new ClinicalRecord(['occurred_at' => now(), 'physical_exam' => [], 'prescriptions' => []])]);
    }

    public function store(Request $request, Subject $subject): RedirectResponse
    {
        $record = $this->records->draft($this->user($request), $subject, $this->validated($request));

        return $this->afterSave($request, $record);
    }

    public function show(Request $request, ClinicalRecord $record): View
    {
        return view('panel.clinical.show', ['record' => $this->records->open($this->user($request), $record)]);
    }

    public function edit(Request $request, ClinicalRecord $record): View
    {
        Gate::authorize('update', $record);

        return view('panel.clinical.form', ['subject' => $record->subject, 'record' => $this->records->open($this->user($request), $record)]);
    }

    public function update(Request $request, ClinicalRecord $record): RedirectResponse
    {
        $this->records->updateDraft($this->user($request), $record, $this->validated($request));

        return $this->afterSave($request, $record);
    }

    public function sign(Request $request, ClinicalRecord $record): RedirectResponse
    {
        $this->records->sign($this->user($request), $record);

        return redirect()->route('panel.clinical.show', $record)->with('success', 'Registro firmado. Ya no se puede modificar.');
    }

    public function addendum(Request $request, ClinicalRecord $record): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:5000']]);
        $this->records->addAddendum($this->user($request), $record, $data['content']);

        return back()->with('success', 'Nota aclaratoria agregada.');
    }

    public function pdf(Request $request, Subject $subject, ClinicalHistoryPdf $pdf): Response
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $content = $pdf->export(
            $this->user($request),
            $subject,
            isset($data['from']) ? CarbonImmutable::parse($data['from']) : null,
            isset($data['to']) ? CarbonImmutable::parse($data['to']) : null,
        );

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="historia-clinica-'.$subject->id.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function accessLog(): View
    {
        Gate::authorize('viewAny', ClinicalRecordAccessLog::class);

        return view('panel.clinical.access-log', ['logs' => ClinicalRecordAccessLog::with('subject')->orderByDesc('id')->paginate(30)]);
    }

    private function afterSave(Request $request, ClinicalRecord $record): RedirectResponse
    {
        if ($request->input('action') === 'sign') {
            return $this->sign($request, $record);
        }

        return redirect()->route('panel.clinical.show', $record)->with('success', 'Borrador guardado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason_for_visit' => ['required', 'string', 'max:500'],
            'anamnesis' => ['nullable', 'string', 'max:10000'],
            'physical_exam' => ['array:'.implode(',', self::EXAM_FIELDS)],
            'physical_exam.*' => ['nullable', 'string', 'max:120'],
            'diagnosis' => ['nullable', 'required_if:action,sign', 'string', 'max:10000'],
            'treatment_plan' => ['nullable', 'string', 'max:10000'],
            'prescriptions' => ['array', 'max:20'],
            'prescriptions.*' => ['array:drug,dose,frequency,duration'],
            'prescriptions.*.*' => ['nullable', 'string', 'max:200'],
            'observations' => ['nullable', 'string', 'max:10000'],
        ], ['diagnosis.required_if' => 'Para firmar debes escribir el diagnóstico.']);
        $data['occurred_at'] = CarbonImmutable::parse($data['occurred_at'], $this->context->require()->timezone);
        $data['physical_exam'] = array_filter($data['physical_exam'] ?? []);
        $data['prescriptions'] = array_values(array_filter(array_map(array_filter(...), $data['prescriptions'] ?? [])));

        return $data;
    }
}
