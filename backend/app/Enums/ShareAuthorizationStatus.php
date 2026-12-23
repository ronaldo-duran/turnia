<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum ShareAuthorizationStatus: string
{
    use HasValues;

    case Requested = 'requested';
    case ApprovedByClinic = 'approved_by_clinic';
    case Sent = 'sent';
    case Rejected = 'rejected';
}
