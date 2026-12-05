<?php

namespace App\Jobs;

use App\Models\Mail;
use App\Models\Producer;
use App\Services\Telegram\TelegramChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SendProducerMailTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly Mail $mail,
        public readonly Producer $producer,
    ) {
    }

    public function handle(): void
    {
        $chatId = (string) ($this->producer->telegram_id ?? '');
        if ($chatId === '') {
            return;
        }

        $this->mail->loadMissing('thread');
        $hasAttachments = $this->mail->attachments()->exists() ? 'Yes' : 'No';
        $link = URL::signedRoute('producer.mail.thread', ['thread' => $this->mail->thread_id]);

        $text = implode("\n", [
            'New admin mail — '.App_Name(),
            'Subject: '.$this->mail->subject,
            '',
            Str::limit((string) $this->mail->body_text, 500),
            '',
            'Attachments: '.$hasAttachments,
            'Open your inbox: '.$link,
        ]);

        app(TelegramChannel::class)->send($chatId, $text);
    }
}
