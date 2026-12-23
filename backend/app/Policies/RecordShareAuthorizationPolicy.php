<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\RecordShareAuthorization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Processing a request gives access to clinical content, so it needs a role that can read it. */
final class RecordShareAuthorizationPolicy extends RolePolicy
{
    protected function readers(): array
    {
        return [UserRole::Owner, UserRole::Vet];
    }

    protected function writers(): array
    {
        return [UserRole::Owner, UserRole::Vet];
    }

    public function viewAny(User $user): bool
    {
        return parent::viewAny($user) && ($user->tenant?->hasClinicalRecords() ?? false);
    }

    public function process(User $user, RecordShareAuthorization $authorization): bool
    {
        return $this->view($user, $authorization);
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }
}
