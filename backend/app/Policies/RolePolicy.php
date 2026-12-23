<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Role-based policy for tenant-owned models. Besides the role, every check on an
 * instance verifies the tenant, on top of the global scope.
 */
abstract class RolePolicy
{
    /** @return list<UserRole> */
    protected function readers(): array
    {
        return UserRole::tenantRoles();
    }

    /** @return list<UserRole> */
    abstract protected function writers(): array;

    public function viewAny(User $user): bool
    {
        return $user->hasRole(...$this->readers());
    }

    public function view(User $user, Model $model): bool
    {
        return $this->viewAny($user) && $this->sameTenant($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(...$this->writers());
    }

    public function update(User $user, Model $model): bool
    {
        return $this->create($user) && $this->sameTenant($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->update($user, $model);
    }

    protected function sameTenant(User $user, Model $model): bool
    {
        return $user->tenant_id !== null && $user->tenant_id === $model->getAttribute('tenant_id');
    }
}
