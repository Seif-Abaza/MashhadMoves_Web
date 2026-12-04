<?php

namespace App\Services\Telegram\Drivers;

use App\Services\Telegram\Contracts\TelegramDriver;

final class NullDriver implements TelegramDriver
{
    public function sendMessage(string $chatId, string $text, bool $retry = true): bool
    {
        return true;
    }
}
