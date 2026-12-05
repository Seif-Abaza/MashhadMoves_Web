<?php

namespace App\Jobs;

use App\Models\Mail;
use App\Services\Telegram\TelegramChannel;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class SendAdminMailTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly Mail $mail)
    {
    }

    public function handle(TelegramSettingService $settings): void
    {
        $chatId = $settings->chatId();
        if ($chatId === '') {
            return;
        }

        $this->mail->loadMissing(['thread']);
        $sender = $this->mail->sender;
        $senderName = $sender === null
            ? 'Unknown'
            : ($sender->full_name ?? $sender->user_name ?? $sender->name ?? 'Unknown');
        $hasAttachments = $this->mail->attachments()->exists() ? 'Yes' : 'No';
        $link = URL::signedRoute('admin.mail.thread', ['thread' => $this->mail->thread_id]);

        $text = implode("\n", [
            'New producer mail — '.App_Name(),
            'Name: '.$senderName,
            'ID: '.$this->mail->sender_id,
            'Email: '.($sender->email ?? '-'),
            'Subject: '.$this->mail->subject,
            '',
            Str::limit((string) $this->mail->body_text, 500),
            '',
            'Attachments: '.$hasAttachments,
            'Read & reply: '.$link,
        ]);

        app(TelegramChannel::class)->send($chatId, $text);
    }
}
