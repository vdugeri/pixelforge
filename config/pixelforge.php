<?php

declare(strict_types=1);

return [
    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),
    'api_key' => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),
    'webhook_tolerance_seconds' => 300,
    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),

    'timeouts' => [
        'connect' => 5,
        'total' => 15,
    ],

    'pricing_cache_seconds' => 300,
    'requests_per_minute' => 55,
    'webhook_max_attempts' => 8,

    'circuit_breaker' => [
        'enabled' => (bool) env('PIXELFORGE_CIRCUIT_BREAKER', true),
        'failure_threshold' => 5,
        'failure_window_seconds' => 60,
        'cooldown_seconds' => 30,
        'max_cooldown_seconds' => 300,
        'half_open_lease_seconds' => 20,
    ],

    'queues' => [
        'webhooks' => 'webhooks',
        'default' => 'default',
    ],
];
