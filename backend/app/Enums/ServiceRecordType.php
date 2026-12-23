<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum ServiceRecordType: string
{
    use HasValues;

    case Service = 'service';
    case Note = 'note';
    case Other = 'other';
}
