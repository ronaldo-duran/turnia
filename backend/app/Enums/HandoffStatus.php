<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum HandoffStatus: string
{
    use HasValues;

    case Open = 'open';
    case Resolved = 'resolved';
}
