<?php

declare(strict_types=1);

return [
    'panel_url' => rtrim((string) env('WCODEX_PANEL_URL', 'http://127.0.0.1:8091'), '/'),
    'sync_secret' => (string) env('WCODEX_SYNC_SECRET', ''),
    'keep_zentra_admin' => filter_var(
        env('WCODEX_KEEP_ZENTRA_ADMIN', env('APP_ENV') === 'local' ? 'true' : 'false'),
        FILTER_VALIDATE_BOOLEAN
    ),
];
