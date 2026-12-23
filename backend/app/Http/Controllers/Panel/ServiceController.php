<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class ServiceController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Service::class);

        return view('panel.services.index', ['services' => Service::orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Service::class);

        return view('panel.services.form', ['service' => new Service(['duration_minutes' => 30])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Service::class);
        Service::create($this->validated($request));

        return redirect()->route('panel.services.index')->with('success', 'Servicio creado.');
    }

    public function edit(Service $service): View
    {
        Gate::authorize('update', $service);

        return view('panel.services.form', ['service' => $service]);
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        Gate::authorize('update', $service);
        $service->update($this->validated($request));

        return redirect()->route('panel.services.index')->with('success', 'Cambios guardados.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        Gate::authorize('delete', $service);
        DB::transaction(fn () => $service->delete());

        return redirect()->route('panel.services.index')->with('success', 'Servicio eliminado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'duration_minutes' => ['required', 'integer', 'between:5,600'],
            'buffer_minutes' => ['required', 'integer', 'between:0,240'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]) + ['active' => $request->boolean('active')];
    }
}
