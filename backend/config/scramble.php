<?php

// SPDX-License-Identifier: AGPL-3.0-only

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

// Only used in development: the document is exported to docs/api/openapi.json.
return [
    'api_path' => 'api/agent',
    'info' => [
        'version' => '1.0.0',
        'description' => 'API interna que usa el agente de WhatsApp. Requiere un token de servicio y el encabezado `X-Tenant` con el slug del negocio. Ninguna ruta devuelve contenido clínico.',
    ],
    'ui' => ['title' => 'Turnia · API del agente'],
    'servers' => ['Local' => 'api/agent'],
    'middleware' => ['web', RestrictedDocsAccess::class],
];
