<?php

namespace App\Services;

use App\Jobs\SendAdminTelegramAlert;
use App\Jobs\SendProducerTelegramAlert;
use App\Mail\ProducerMessageMail;
use App\Models\Message;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

final class MessageNotificationService
{
    public function __construct(private readonly MessageBroadcastService $broadcast)
    {
    }

    public function notify(Message $message): void
    {
        $this->broadcast->broadcastSent($message);

        if ($message->sender_type === 'admin') {
            $producer = $message->conversation->producer;

            if ($producer && ! empty($producer->email)) {
                Mail::to($producer->email)->queue(new ProducerMessageMail($message->conversation, $message));
            }

            if ($producer && ! empty($producer->telegram_id)) {
                Bus::dispatch(new SendProducerTelegramAlert($message->conversation, $message));
            }

            return;
        }

        if ($message->sender_type === 'producer'
            && app(TelegramSettingService::class)->chatId() !== '') {
            Bus::dispatch(new SendAdminTelegramAlert($message->conversation, $message));
        }
    }
}
