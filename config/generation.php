<?php

declare(strict_types=1);

return [
    'prompt_max_length' => 4000,
    'max_reference_images' => 4,

    'sizes' => ['1024x1024', '1536x1024', '1024x1536'],
    'qualities' => ['low', 'medium', 'high'],
    'default_size' => '1024x1024',
    'default_quality' => 'medium',

    'per_page' => 15,
    'studio_per_page' => 24,
    'poll_after_seconds' => 45,
    'terminal_timeout_minutes' => 15,

    // Past this age a generation is failed even if the provider cannot be
    // reached to confirm its state (terminal_timeout_minutes only fails rows
    // the provider confirms are still unfinished).
    'hard_timeout_minutes' => 60,

    'rate_limits' => [
        'create_per_minute' => (int) env('GENERATION_CREATE_PER_MINUTE', 30),
        'estimate_per_minute' => (int) env('GENERATION_ESTIMATE_PER_MINUTE', 120),
    ],

    'max_submit_attempts' => 8,
    'max_poll_attempts' => 8,
    'submit_retry_until_minutes' => 45,
    'poll_retry_until_minutes' => 20,
];
