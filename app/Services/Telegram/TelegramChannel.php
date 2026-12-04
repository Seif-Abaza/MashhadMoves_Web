<?php

namespace App\Services\Telegram;

use App\Services\Telegram\Exceptions\TelegramException;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TelegramChannel
{
    public function __construct(private readonly TelegramManager $telegram)
    {
    }

    public function send(string $chatId, string $text, bool $retry = false): bool
    {
        if ($chatId === '') {
            return false;
        }

        try {
            return $this->telegram->driver()->sendMessage($chatId, $text, $retry);
        } catch (TelegramException $exception) {
            Log::warning('telegram_alert_failed', ['exception' => TelegramException::class]);

            return false;
        } catch (Throwable $exception) {
            Log::warning('telegram_alert_failed', ['exception' => get_class($exception)]);

            return false;
        }
    }
}
