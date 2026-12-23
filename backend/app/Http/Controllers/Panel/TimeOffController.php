<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\TimeOff;
use App\Support\Tenancy\TenantContext;
use App\Support\TenantRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class TimeOffController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', TimeOff::class);

        return view('panel.time-offs.index', [
            'timeOffs' => TimeOff::with('professional')->where('ends_at', '>=', now()->subMonth())->orderByDesc('starts_at')->paginate(20),
            'professionals' => Professional::where('active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        Gate::authorize('create', TimeOff::class);
        $data = $request->validate([
            'professional_id' => ['required', TenantRule::exists('professionals')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $timezone = $context->require()->timezone;
        TimeOff::create([
            ...$data,
            'starts_at' => CarbonImmutable::parse($data['starts_at'], $timezone),
            'ends_at' => CarbonImmutable::parse($data['ends_at'], $timezone),
        ]);

        return back()->with('success', 'Ausencia registrada. Las citas ya agendadas en ese rango no se cancelan.');
    }

    public function destroy(TimeOff $timeOff): RedirectResponse
    {
        Gate::authorize('delete', $timeOff);
        $timeOff->delete();

        return back()->with('success', 'Ausencia eliminada.');
    }
}
