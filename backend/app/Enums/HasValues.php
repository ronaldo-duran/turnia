<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Enums;

trait HasValues
{
    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return __('enums.'.class_basename(self::class).'.'.$this->value);
    }
}
