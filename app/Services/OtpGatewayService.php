<?php

namespace App\Services;

use App\Mail\OtpMail;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

/** Delivers OTP codes through admin-configured Telegram / email gateways. */
final class OtpGatewayService
{
    private TelegramSettingService $telegramSettings;

    public function __construct(?TelegramSettingService $telegramSettings = null)
    {
        $this->telegramSettings = $telegramSettings ?? app(TelegramSettingService::class);
    }

    public function enabledChannels(): array
    {
        $channels = [];
        if ((string) Setting_Data('telegram_enabled') === '1') {
            $channels[] = 'telegram';
        }

        return $channels;
    }

    /** Email OTP uses the admin-configured MAIL_* env settings. */
    public function emailEnabled(): bool
    {
        $default = (string) config('mail.default');
        if (in_array($default, ['array', 'log', 'fake'], true)) {
            return true;
        }
        $host = (string) config('mail.mailers.smtp.host');
        $from = (string) config('mail.from.address');

        return $host !== '' && $from !== '' && ! str_contains($host, 'example');
    }

    public function defaultChannel(): string
    {
        $configured = (string) Setting_Data('default_otp_channel');
        if (in_array($configured, ['telegram', 'user_choice'], true)) {
            return $configured;
        }
        return (string) config('otp.default_channel', 'telegram');
    }

    public function resolveChannel(?string $requested): string
    {
        $enabled = $this->enabledChannels();
        if ($requested === 'email' && $this->emailEnabled()) {
            return 'email';
        }
        if (is_string($requested) && in_array($requested, $enabled, true)) {
            return $requested;
        }
        $default = $this->defaultChannel();
        if ($default !== 'user_choice' && in_array($default, $enabled, true)) {
            return $default;
        }
        return $enabled[0] ?? 'telegram';
    }

    /** @return array{ok: bool, error?: string} */
    public function send(string $channel, string $destination, string $code): array
    {
        return match ($channel) {
            'email' => $this->sendEmail($destination, $code),
            'telegram' => $this->sendTelegram($destination, $code),
            default => ['ok' => false, 'error' => 'unsupported_channel'],
        };
    }

    private function sendEmail(string $email, string $code): array
    {
        if (! $this->emailEnabled()) {
            return ['ok' => false, 'error' => 'email_not_configured'];
        }

        try {
            Mail::to($email)->send(new OtpMail(
                $code,
                (int) ceil((int) config('otp.ttl_seconds', 300) / 60),
            ));
            return ['ok' => true];
        } catch (\Throwable $e) {
            Log::warning('Email OTP delivery failed', ['message' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'email_delivery_failed'];
        }
    }

    private function sendTelegram(string $chatId, string $code): array
    {
        $token = $this->telegramSettings->token();
        $base = rtrim($this->telegramSettings->apiUrl(), '/');
        if ($token === '' || $base === '') {
            return ['ok' => false, 'error' => 'telegram_not_configured'];
        }

        try {
            $response = Http::timeout(20)->post($base.$token.'/sendMessage', [
                'chat_id' => $chatId,
                'text' => App_Name().': your verification code is '.$code,
                'parse_mode' => 'HTML',
            ]);
            if ($response->failed()) {
                Log::warning('Telegram OTP delivery failed', ['status' => $response->status()]);
                return ['ok' => false, 'error' => 'telegram_delivery_failed'];
            }
            return ['ok' => true];
        } catch (\Throwable $e) {
            Log::warning('Telegram OTP delivery exception', ['message' => $e->getMessage()]);
            return ['ok' => false, 'error' => 'telegram_delivery_failed'];
        }
    }
}
