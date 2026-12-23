<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;

final class ServiceRecordPolicy extends RolePolicy
{
    protected function writers(): array
    {
        return [UserRole::Owner, UserRole::Vet, UserRole::Staff];
    }
}
