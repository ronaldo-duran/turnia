<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum AppointmentSource: string
{
    use HasValues;

    case Whatsapp = 'whatsapp';
    case Panel = 'panel';
}
