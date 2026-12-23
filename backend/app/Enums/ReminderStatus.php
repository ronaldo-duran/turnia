<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum ReminderStatus: string
{
    use HasValues;

    case Pending = 'pending';
    case Sent = 'sent';
    case Done = 'done';
}
