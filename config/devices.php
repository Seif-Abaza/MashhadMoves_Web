<?php

/*
|--------------------------------------------------------------------------
| Device identity & pairing configuration
|--------------------------------------------------------------------------
| Centralised, backend-enforced limits. Subscription overrides are applied
| by DeviceLimitService using the existing package/transaction system.
*/

return [
    'limits' => [
        'max_total' => (int) env('DEVICE_MAX_TOTAL', 5),
        'max_mobile' => (int) env('DEVICE_MAX_MOBILE', 3),
        'max_tablet' => (int) env('DEVICE_MAX_TABLET', 2),
        'max_tv' => (int) env('DEVICE_MAX_TV', 2),
        'subscription_override' => filter_var(
            env('DEVICE_SUBSCRIPTION_LIMITS', true), FILTER_VALIDATE_BOOLEAN
        ),
    ],

    'pairing' => [
        'ttl_seconds' => (int) env('PAIRING_TTL_SECONDS', 300),
        'code_length' => (int) env('PAIRING_CODE_LENGTH', 6),
        'max_attempts' => (int) env('PAIRING_MAX_ATTEMPTS', 5),
        'rate_limit_per_minute' => (int) env('PAIRING_RATE_LIMIT', 10),
        'challenge_bytes' => 32,
    ],

    'identity' => [
        'key_rotation_days' => (int) env('DEVICE_KEY_ROTATION_DAYS', 180),
        'require_public_key' => filter_var(
            env('DEVICE_REQUIRE_PUBLIC_KEY', false), FILTER_VALIDATE_BOOLEAN
        ),
        'min_public_key_bytes' => 32,
        'token_version_on_revoke' => true,
        'inactive_after_days' => 30,
        'active_within_hours' => 24,
    ],

    'notifications' => [
        'channels' => ['in_app', 'push', 'mail'],
        'security_types' => [
            'device_linked', 'device_revoked', 'new_login', 'password_changed',
            'email_changed', 'phone_changed', 'all_devices_logout',
        ],
    ],
];
