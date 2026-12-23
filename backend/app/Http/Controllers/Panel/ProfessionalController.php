<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Support\TenantRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ProfessionalController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Professional::class);

        return view('panel.professionals.index', ['professionals' => Professional::with(['services', 'schedules'])->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Professional::class);

        return $this->form(new Professional);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Professional::class);
        $this->save($request, new Professional);

        return redirect()->route('panel.professionals.index')->with('success', 'Profesional creado.');
    }

    public function edit(Professional $professional): View
    {
        Gate::authorize('update', $professional);

        return $this->form($professional->load(['services', 'schedules']));
    }

    public function update(Request $request, Professional $professional): RedirectResponse
    {
        Gate::authorize('update', $professional);
        $this->save($request, $professional);

        return redirect()->route('panel.professionals.index')->with('success', 'Cambios guardados.');
    }

    private function form(Professional $professional): View
    {
        return view('panel.professionals.form', [
            'professional' => $professional,
            'services' => Service::orderBy('name')->get(),
            'users' => User::where('tenant_id', auth()->user()?->tenant_id)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    private function save(Request $request, Professional $professional): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'user_id' => ['nullable', TenantRule::exists('users')],
            'services' => ['array'],
            'services.*' => [TenantRule::exists('services')],
            'schedules' => ['array'],
            'schedules.*.weekday' => ['required', 'integer', 'between:1,7'],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
        ], attributes: ['schedules.*.end_time' => 'hora de fin', 'schedules.*.start_time' => 'hora de inicio']);

        DB::transaction(function () use ($request, $professional, $data) {
            $professional->fill(['name' => $data['name'], 'specialty' => $data['specialty'] ?? null, 'user_id' => $data['user_id'] ?? null, 'active' => $request->boolean('active')])->save();
            $professional->services()->sync($data['services'] ?? []);
            $professional->schedules()->delete();
            $professional->schedules()->createMany($data['schedules'] ?? []);
        });
    }
}
