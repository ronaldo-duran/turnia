<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum Vertical: string
{
    use HasValues;

    case Veterinary = 'veterinary';
    case BeautySalon = 'beauty_salon';
    case Other = 'other';
}
