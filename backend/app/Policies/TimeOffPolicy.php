<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;

final class TimeOffPolicy extends RolePolicy
{
    protected function writers(): array
    {
        return [UserRole::Owner, UserRole::Receptionist];
    }
}
