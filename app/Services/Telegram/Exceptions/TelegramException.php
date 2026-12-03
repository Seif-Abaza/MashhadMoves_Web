<?php

namespace App\Services\Telegram\Exceptions;

use Exception;

class TelegramException extends Exception
{
    public static function requestFailed(int $status): self
    {
        return new self("Telegram Bot API request failed with status {$status}");
    }
}
