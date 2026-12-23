<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support;

final class Phone
{
    /** E.164, or null if it cannot be one. */
    public static function normalize(string $raw): ?string
    {
        $phone = '+'.preg_replace('/\D/', '', $raw);

        return preg_match('/^\+[1-9]\d{7,14}$/', $phone) === 1 ? $phone : null;
    }
}
