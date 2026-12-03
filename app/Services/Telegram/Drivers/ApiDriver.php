<?php

namespace App\Services\Telegram\Drivers;

use App\Services\Telegram\Contracts\TelegramDriver;
use App\Services\Telegram\Exceptions\TelegramException;
use Illuminate\Support\Facades\Http;

final class ApiDriver implements TelegramDriver
{
    public function __construct(private readonly string $apiUrl)
    {
    }

    public function sendMessage(string $chatId, string $text): bool
    {
        $response = Http::timeout(10)
            ->retry(2, 500, null, false)
            ->post(rtrim($this->apiUrl, '/').'/sendMessage', [
                'chat_id' => $chatId,
                'text' => e($text),
                'parse_mode' => 'HTML',
            ]);

        if (! $response->successful()) {
            throw TelegramException::requestFailed($response->status());
        }

        return true;
    }
}
