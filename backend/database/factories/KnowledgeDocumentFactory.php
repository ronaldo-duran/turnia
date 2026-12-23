<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace Database\Factories;

use App\Models\KnowledgeDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<KnowledgeDocument> */
class KnowledgeDocumentFactory extends Factory
{
    protected $model = KnowledgeDocument::class;

    public function definition(): array
    {
        return [
            'title' => 'Precios',
            'content' => 'La consulta cuesta 50.000 pesos.',
        ];
    }
}
