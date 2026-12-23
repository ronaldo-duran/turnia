<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Policies;

use App\Enums\UserRole;

/** Read-only: rows are written by ClinicalAccessLogger alone. */
final class ClinicalRecordAccessLogPolicy extends RolePolicy
{
    protected function readers(): array
    {
        return [UserRole::Owner, UserRole::Vet];
    }

    protected function writers(): array
    {
        return [];
    }
}
