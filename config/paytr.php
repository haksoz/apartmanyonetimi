<?php

return [
    'merchant_id' => env('PAYTR_MERCHANT_ID'),
    'merchant_key' => env('PAYTR_MERCHANT_KEY'),
    'merchant_salt' => env('PAYTR_MERCHANT_SALT'),
    'test_mode' => env('PAYTR_TEST_MODE', true),
    'allow_test_settlement' => env('PAYTR_ALLOW_TEST_SETTLEMENT', false),
    'public_url' => env('PAYTR_PUBLIC_URL', env('APP_URL')),
    'payment_timeout_minutes' => 30,
    // Ignored outside APP_ENV=local and for non-test attempts.
    'local_test_ip' => env('PAYTR_LOCAL_TEST_IP'),
];
