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

class SendAdminTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly Conversation $conversation,
        public readonly Message $message,
    ) {
    }

    public function handle(TelegramManager $telegram, TelegramSettingService $settings): void
    {
        $chatId = $settings->chatId();
        if ($chatId === '') {
            return;
        }

        $producer = $this->conversation->producer;
        $hasAttachments = $this->message->attachments()->exists() ? 'Yes' : 'No';
        $link = URL::signedRoute('admin.message.show', ['conversation' => $this->conversation->id]);

        $text = implode("\n", [
            'New producer message — '.App_Name(),
            'Name: '.($producer?->full_name ?? 'Unknown'),
            'ID: '.($producer?->id ?? '-'),
            'Email: '.($producer?->email ?? '-'),
            'Company: '.($producer?->company ?? '-'),
            '',
            Str::limit(strip_tags((string) $this->message->body), 500),
            '',
            'Attachments: '.$hasAttachments,
            'Read & reply: '.$link,
        ]);

        app(TelegramChannel::class)->send($chatId, $text);
    }
}
