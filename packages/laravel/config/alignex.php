<?php

return [
    'base_url' => env('ALIGNEX_BASE_URL'),
    'client_token' => env('ALIGNEX_CLIENT_TOKEN'),
    'webhook_secret' => env('ALIGNEX_WEBHOOK_SECRET'),

    'timeout' => 10,
    'connect_timeout' => 3,
    'webhook_path' => 'api/alignex/webhooks/results',
    'webhook_tolerance_seconds' => 300,
    'webhook_rate_limit' => 1200,
    'webhook_max_bytes' => 1048576,
    'result_queue' => null,
    'result_processing_lease_seconds' => 300,

    'tenant_key' => 'default',
    'tenant_resolver' => null,
    'admin' => [
        'enabled' => true,
        'prefix' => 'alignex',
        'middleware' => ['web', 'auth'],
    ],

    'branding' => [
        'name' => 'AlignEx',
        'logo_url' => null,
        'colors' => [
            'primary' => '#0F7A3A',
            'primary_dark' => '#064E3B',
            'accent' => '#F59E0B',
            'brown' => '#7C4A21',
            'text' => '#0F172A',
            'background' => '#F8FAFC',
            'border' => '#E2E8F0',
            'success' => '#16A34A',
            'danger' => '#DC2626',
            'info' => '#2563EB',
        ],
    ],
];
