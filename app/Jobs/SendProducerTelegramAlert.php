<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\Message;
use App\Services\Telegram\TelegramChannel;
use App\Services\Telegram\TelegramManager;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SendProducerTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly Message $message,
    ) {
    }

    public function handle(TelegramManager $telegram, TelegramSettingService $settings): void
    {
        $producer = $this->conversation->producer;
        $chatId = (string) ($producer?->telegram_id ?? '');

        if ($chatId === '') {
            return;
        }

        $hasAttachments = $this->message->attachments()->exists() ? 'Yes' : 'No';
        $link = URL::signedRoute('producer.message.show', ['conversation' => $this->conversation->id]);

        $text = implode("\n", [
            'New admin message — '.App_Name(),
            'Name: '.($producer?->full_name ?? 'Unknown'),
            'ID: '.($producer?->id ?? '-'),
            'Email: '.($producer?->email ?? '-'),
            '',
            Str::limit(strip_tags((string) $this->message->body), 500),
            '',
            'Attachments: '.$hasAttachments,
            'Open your inbox: '.$link,
        ]);

        app(TelegramChannel::class)->send($chatId, $text);
    }
}
