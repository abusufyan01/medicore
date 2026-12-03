<?php

declare(strict_types=1);

return [
    'admin_name' => env('HMS_ADMIN_NAME', 'System Administrator'),
    'admin_email' => env('HMS_ADMIN_EMAIL', 'admin@hospital.local'),
    'admin_password' => env('HMS_ADMIN_PASSWORD', 'Admin@123456'),

    'online_payments' => [
        'default_gateway' => env('PAYMENT_DEFAULT_GATEWAY', 'sandbox'),
        'sandbox_secret' => env('PAYMENT_SANDBOX_SECRET', 'medicore-sandbox-webhook-secret'),
        'currency' => env('PAYMENT_CURRENCY', 'PKR'),
    ],

    'report_export' => [
            'prefix' => 'RPT',
            'padding' => 6,
            'yearly' => true,
        ],

];
