<?php

/*
|--------------------------------------------------------------------------
| Producer Upload API
|--------------------------------------------------------------------------
|
| Settings for the token-authenticated producer upload API. Login/create
| limits are requests per minute; token expiry and idempotency are minutes.
| The defaults are safe for production and may be tuned per environment.
|
*/

return [

    'token_expiry_minutes' => (int) env('PRODUCER_TOKEN_EXPIRY_MINUTES', 720),

    'rate_limits' => [
        'login' => (int) env('PRODUCER_LOGIN_RATE_LIMIT', 5),
        'create' => (int) env('PRODUCER_CREATE_RATE_LIMIT', 20),
    ],

    'idempotency_ttl_minutes' => 1440,
];
