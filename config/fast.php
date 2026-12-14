<?php

return [
    'enabled' => ! filter_var(env('FAST_START', false), FILTER_VALIDATE_BOOLEAN),
    'url' => env('FAST_URL', 'http://localhost:8000'),
    'runner' => env('FAST_RUNNER_ENABLED', false),
    'reset_url' => env('FAST_RESET_URL'),
    'yandex_url' => env('FAST_YANDEX_URL'),
];
