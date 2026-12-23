<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Models;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 * @property string $content
 */
class KnowledgeDocument extends TenantModel
{
    protected $fillable = ['title', 'content'];
}
