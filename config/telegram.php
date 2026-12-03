<?php

/*
|--------------------------------------------------------------------------
| Telegram service configuration
|--------------------------------------------------------------------------
| Key names only — credentials live in tbl_general_setting and are never
| stored in config or source control.
*/

return [
    'default' => env('TELEGRAM_DRIVER', 'api'),

    'token_key' => 'telegram_bot_token',
    'api_url_key' => 'telegram_api_url',
    'chat_id_key' => 'telegram_user_id',
    'bot_name_key' => 'telegram_bot_name',
    'encrypted_flag_key' => 'telegram_token_encrypted',

    'api_url_default' => 'https://api.telegram.org/bot',
    'bot_name_default' => '@mashhad_movies_bot',
];
