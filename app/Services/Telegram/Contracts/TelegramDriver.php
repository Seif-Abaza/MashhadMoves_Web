<?php

namespace App\Services\Telegram\Contracts;

interface TelegramDriver
{
    public function sendMessage(string $chatId, string $text, bool $retry = true): bool;
}
