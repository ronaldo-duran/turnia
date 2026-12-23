<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class UserPolicy extends RolePolicy
{
    protected function readers(): array
    {
        return [UserRole::Owner];
    }

    protected function writers(): array
    {
        return [UserRole::Owner];
    }

    /** Users are deactivated, not deleted: clinical records and logs reference them. */
    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
