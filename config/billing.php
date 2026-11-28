<?php

declare(strict_types=1);

return [
    /*
    | Credit balances are a stretch feature that is enabled by default so the
    | affordability rules apply end to end. Set BILLING_ENABLED=false to skip
    | holds entirely (charges are still recorded in the ledger).
    */
    'enabled' => (bool) env('BILLING_ENABLED', true),

    'welcome_credit_nano_usd' => (int) env('BILLING_WELCOME_CREDIT_NANO_USD', 5_000_000_000),

    'purchase_presets_nano_usd' => [
        5_000_000_000,
        10_000_000_000,
        25_000_000_000,
    ],

    'min_purchase_nano_usd' => 1_000_000_000,
    'max_purchase_nano_usd' => 100_000_000_000,
];
