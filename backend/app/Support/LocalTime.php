<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Support;

use App\Support\Tenancy\TenantContext;
use Carbon\CarbonInterface;

/** Times as the tenant's customers read them. */
final class LocalTime
{
    public static function iso(CarbonInterface $time): string
    {
        return self::local($time)->toIso8601String();
    }

    /** For example: martes 3 de marzo, 9:00 a. m. */
    public static function label(CarbonInterface $time): string
    {
        $local = self::local($time)->locale('es');

        return $local->isoFormat('dddd D [de] MMMM, h:mm').($local->hour < 12 ? ' a. m.' : ' p. m.');
    }

    public static function local(CarbonInterface $time): CarbonInterface
    {
        return $time->copy()->setTimezone(app(TenantContext::class)->require()->timezone);
    }
}
