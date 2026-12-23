<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Users are not globally scoped: every query here filters by tenant and every action goes through UserPolicy. */
final class UserController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        return view('panel.users.index', ['users' => User::where('tenant_id', $request->user()?->tenant_id)->orderBy('name')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('panel.users.form', ['user' => new User(['role' => UserRole::Staff])]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);
        $user = new User($this->validated($request));
        $user->tenant()->associate($request->user()?->tenant)->save();

        return redirect()->route('panel.users.index')->with('success', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        return view('panel.users.form', ['user' => $user]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $data = $this->validated($request, $user);
        if ($user->is($request->user()) && (! $data['active'] || $data['role'] !== UserRole::Owner->value)) {
            throw ValidationException::withMessages(['role' => 'No puedes quitarte a ti mismo el acceso de propietario.']);
        }
        $user->update($data);

        return redirect()->route('panel.users.index')->with('success', 'Cambios guardados.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::in(array_column(UserRole::tenantRoles(), 'value'))],
            'password' => [$user === null ? 'required' : 'nullable', Password::min(10)],
        ]) + ['active' => $user === null || $request->boolean('active')];

        return array_filter($data, fn ($value) => $value !== null);
    }
}
