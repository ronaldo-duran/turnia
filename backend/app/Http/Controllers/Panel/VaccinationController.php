<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\Vaccination;
use App\Support\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class VaccinationController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Vaccination::class);

        return view('panel.vaccinations.index', [
            'vaccinations' => Vaccination::with(['subject.contact', 'professional'])->orderByRaw('next_due_at asc nulls last')->paginate(20),
        ]);
    }

    public function store(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('create', Vaccination::class);
        $subject->vaccinations()->create($request->validate([
            'vaccine_name' => ['required', 'string', 'max:120'],
            'applied_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'next_due_at' => ['nullable', 'date_format:Y-m-d', 'after:applied_at'],
            'professional_id' => ['nullable', TenantRule::exists('professionals')],
            'lot' => ['nullable', 'string', 'max:60'],
        ]));

        return back()->with('success', 'Vacuna registrada.');
    }

    public function destroy(Vaccination $vaccination): RedirectResponse
    {
        Gate::authorize('delete', $vaccination);
        $vaccination->delete();

        return back()->with('success', 'Vacuna eliminada.');
    }
}
