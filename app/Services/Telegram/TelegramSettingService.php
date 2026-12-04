<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Crypt;

final class TelegramSettingService
{
    public function token(): string
    {
        $token = $this->raw(config('telegram.token_key'));

        if ($this->raw(config('telegram.encrypted_flag_key')) === '1' && $token !== '') {
            try {
                return (string) Crypt::decryptString($token);
            } catch (\Throwable) {
                return '';
            }
        }

        return $token;
    }

    public function apiUrl(): string
    {
        return $this->raw(config('telegram.api_url_key'))
            ?: (string) config('telegram.api_url_default');
    }

    public function botName(): string
    {
        return $this->raw(config('telegram.bot_name_key'))
            ?: (string) config('telegram.bot_name_default');
    }

    public function chatId(): string
    {
        return $this->raw(config('telegram.chat_id_key'));
    }

    public function maskedToken(): string
    {
        $token = $this->token();

        return $token === '' ? '' : str_repeat('*', min(strlen($token), 32));
    }

    private function raw(string $key): string
    {
        $value = Setting_Data($key);

        return is_scalar($value) ? (string) $value : '';
    }
}
