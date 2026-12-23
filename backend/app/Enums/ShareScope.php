<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum ShareScope: string
{
    use HasValues;

    case Full = 'full';
    case Range = 'range';
}
