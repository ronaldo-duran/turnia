<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

enum ClinicalAccessAction: string
{
    use HasValues;

    case List = 'list';
    case View = 'view';
    case Export = 'export';
    case Share = 'share';
}
