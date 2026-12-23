<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Enums\ServiceRecordType;
use App\Http\Controllers\Controller;
use App\Models\ServiceRecord;
use App\Models\Subject;
use App\Support\Tenancy\TenantContext;
use App\Support\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ServiceRecordController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(): View
    {
        Gate::authorize('viewAny', ServiceRecord::class);

        return view('panel.service-records.index', ['records' => ServiceRecord::with(['subject', 'professional'])->orderByDesc('occurred_at')->paginate(20)]);
    }

    public function store(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('create', ServiceRecord::class);
        $subject->serviceRecords()->create($this->validated($request));

        return back()->with('success', 'Servicio registrado.');
    }

    public function update(Request $request, ServiceRecord $serviceRecord): RedirectResponse
    {
        Gate::authorize('update', $serviceRecord);
        $serviceRecord->update($this->validated($request));

        return back()->with('success', 'Cambios guardados.');
    }

    public function destroy(ServiceRecord $serviceRecord): RedirectResponse
    {
        Gate::authorize('delete', $serviceRecord);
        $serviceRecord->delete();

        return back()->with('success', 'Registro eliminado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'professional_id' => ['required', TenantRule::exists('professionals')],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'type' => ['required', Rule::enum(ServiceRecordType::class)],
            'summary' => ['required', 'string', 'max:1000'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        return [
            'professional_id' => $data['professional_id'],
            'occurred_at' => CarbonImmutable::parse($data['occurred_at'], $this->context->require()->timezone),
            'type' => $data['type'],
            'summary' => $data['summary'],
            'data' => array_filter(['details' => $data['details'] ?? null]),
        ];
    }
}
