<?php

// SPDX-License-Identifier: AGPL-3.0-only

return [
    // API tokens only. The panel uses its own session guard, never Sanctum.
    'stateful' => [],
    'guard' => [],
    'expiration' => null,
    'token_prefix' => '',
];
