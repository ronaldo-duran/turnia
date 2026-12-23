<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Admin;

use App\Enums\SubjectType;
use App\Enums\UserRole;
use App\Enums\Vertical;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

final class TenantController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Tenant::class);

        return view('admin.tenants.index', ['tenants' => Tenant::withCount('users')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', Tenant::class);

        return view('admin.tenants.form', ['tenant' => new Tenant(['vertical' => Vertical::Veterinary]), 'settings' => TenantSettings::defaults(Vertical::Veterinary)]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Tenant::class);
        $data = $this->validated($request);
        $owner = $request->validate([
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'unique:users,email'],
            'owner_password' => ['required', Password::min(10)],
        ]);

        DB::transaction(function () use ($data, $owner) {
            $tenant = Tenant::create($data);
            $user = new User(['name' => $owner['owner_name'], 'email' => $owner['owner_email'], 'password' => $owner['owner_password'], 'role' => UserRole::Owner]);
            $user->tenant()->associate($tenant)->save();
        });

        return redirect()->route('admin.tenants.index')->with('success', 'Negocio creado.');
    }

    public function edit(Tenant $tenant): View
    {
        Gate::authorize('update', $tenant);

        return view('admin.tenants.form', ['tenant' => $tenant, 'settings' => $tenant->config()->toArray()]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        Gate::authorize('update', $tenant);
        $tenant->update($this->validated($request, $tenant));

        return redirect()->route('admin.tenants.index')->with('success', 'Cambios guardados.');
    }

    /** Only an empty tenant can be deleted: every foreign key to tenants is RESTRICT. */
    public function destroy(Tenant $tenant): RedirectResponse
    {
        Gate::authorize('delete', $tenant);
        DB::transaction(function () use ($tenant) {
            $tenant->users()->delete();
            $tenant->delete();
        });

        return redirect()->route('admin.tenants.index')->with('success', 'Negocio eliminado.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Tenant $tenant = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'alpha_dash:ascii', 'lowercase', 'max:60', Rule::unique('tenants')->ignore($tenant)],
            'vertical' => ['required', Rule::enum(Vertical::class)],
            'timezone' => ['required', 'timezone'],
            'subject_singular' => ['required', 'string', 'max:40'],
            'subject_plural' => ['required', 'string', 'max:40'],
            'subject_types' => ['required', 'array', 'min:1'],
            'subject_types.*' => [Rule::enum(SubjectType::class)],
            'min_booking_notice_hours' => ['required', 'integer', 'between:0,720'],
            'cancellation_policy_hours' => ['required', 'integer', 'between:0,720'],
            'slot_interval_minutes' => ['required', 'integer', Rule::in([10, 15, 20, 30, 60])],
            'agent_tone' => ['required', 'string', 'max:200'],
            'business_hours_text' => ['nullable', 'string', 'max:500'],
            'handoff_keywords' => ['nullable', 'string', 'max:500'],
        ]);

        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'vertical' => $data['vertical'],
            'timezone' => $data['timezone'],
            'settings' => [
                'subject_label' => ['singular' => $data['subject_singular'], 'plural' => $data['subject_plural']],
                'subject_types' => array_values($data['subject_types']),
                'min_booking_notice_hours' => (int) $data['min_booking_notice_hours'],
                'cancellation_policy_hours' => (int) $data['cancellation_policy_hours'],
                'slot_interval_minutes' => (int) $data['slot_interval_minutes'],
                'agent_tone' => $data['agent_tone'],
                'business_hours_text' => $data['business_hours_text'] ?? '',
                'handoff_keywords' => array_values(array_filter(array_map(trim(...), explode(',', $data['handoff_keywords'] ?? '')))),
                'clinical_records_enabled' => $data['vertical'] === Vertical::Veterinary->value && $request->boolean('clinical_records_enabled'),
            ],
        ];
    }
}
