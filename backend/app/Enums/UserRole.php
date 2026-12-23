<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum UserRole: string
{
    use HasValues;

    case Superadmin = 'superadmin';
    case Owner = 'owner';
    case Vet = 'vet';
    case Staff = 'staff';
    case Receptionist = 'receptionist';

    /** @return list<self> Roles that belong to a tenant. */
    public static function tenantRoles(): array
    {
        return [self::Owner, self::Vet, self::Staff, self::Receptionist];
    }
}
