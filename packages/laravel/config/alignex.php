<?php

return [
    'base_url' => env('ALIGNEX_BASE_URL'),
    'client_token' => env('ALIGNEX_CLIENT_TOKEN'),
    'webhook_secret' => env('ALIGNEX_WEBHOOK_SECRET'),

    'timeout' => 10,
    'connect_timeout' => 3,

    'tenant_key' => 'default',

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
