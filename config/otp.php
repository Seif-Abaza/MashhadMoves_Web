<?php

/*
|--------------------------------------------------------------------------
| OTP authentication configuration
|--------------------------------------------------------------------------
| Credentials live in tbl_general_setting (admin-managed). This file holds
| only the protocol rules, never secrets.
*/

return [
    'length' => (int) env('OTP_LENGTH', 6),
    'ttl_seconds' => (int) env('OTP_TTL_SECONDS', 300),
    'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    'rate_limit' => (int) env('OTP_RATE_LIMIT', 5),
    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN', 60),
    'channels' => ['email', 'telegram', 'whatsapp'],
    'default_channel' => 'whatsapp',
    'legacy_app_type' => 1, // tbl_user.type for OTP-created accounts
];
