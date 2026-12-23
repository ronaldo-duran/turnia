<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Seeders\Demo;

use Faker\Provider\Base;

/** Faker has no es_CO locale and would fall back to English names. */
class ColombianNames extends Base
{
    private const FIRST = [
        'Alejandra', 'Andrés', 'Camila', 'Carlos', 'Carolina', 'Catalina', 'Cristian', 'Daniela', 'David', 'Diana', 'Diego', 'Felipe', 'Gloria', 'Isabel',
        'Jorge', 'Juliana', 'Laura', 'Leidy', 'Lina', 'Luis', 'Marcela', 'María', 'Mateo', 'Mauricio', 'Natalia', 'Óscar', 'Paola', 'Santiago', 'Sara', 'Valentina', 'Yolanda',
    ];

    private const LAST = [
        'Acosta', 'Bernal', 'Cárdenas', 'Castaño', 'Correa', 'Duarte', 'Franco', 'Gaitán', 'Hoyos', 'Jaramillo', 'Londoño', 'Mejía', 'Montoya', 'Ospina',
        'Pardo', 'Quintero', 'Restrepo', 'Rincón', 'Salazar', 'Tobón', 'Uribe', 'Valencia', 'Vélez', 'Zapata',
    ];

    public function firstName(): string
    {
        return static::randomElement(self::FIRST);
    }

    public function lastName(): string
    {
        return static::randomElement(self::LAST);
    }

    public function name(): string
    {
        return $this->firstName().' '.$this->lastName().' '.$this->lastName();
    }
}
