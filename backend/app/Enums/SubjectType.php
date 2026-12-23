<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum SubjectType: string
{
    use HasValues;

    case Oneself = 'self';
    case Pet = 'pet';
    case Child = 'child';
    case Other = 'other';
}
