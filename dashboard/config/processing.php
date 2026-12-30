<?php

return [
    // Com um único processo PHP, manter uma conexão aberta bloquearia a engine.
    'stream' => (int) env('PHP_CLI_SERVER_WORKERS', 1) > 1,
    'retention_days' => env('FILE_RETENTION_DAYS', 0),
];
