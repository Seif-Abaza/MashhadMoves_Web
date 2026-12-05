<?php

namespace App\Events;

use App\Models\Mail;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class MailReceived implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Mail $mail)
    {
    }

    /**
     * @return array<int,PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $this->mail->loadMissing('recipients');

        return $this->mail->recipients
            ->whereIn('kind', ['to', 'cc'])
            ->map(fn ($recipient) => new PrivateChannel('mail.'.$recipient->recipient_type.'.'.$recipient->recipient_id))
            ->unique(fn (PrivateChannel $channel) => $channel->name)
            ->values()
            ->all();
    }

    /**
     * @return array<string,mixed>
     */
    public function broadcastWith(): array
    {
        $sender = $this->mail->sender;
        $name = $sender === null
            ? ''
            : ($sender->full_name ?? $sender->user_name ?? $sender->name ?? '');

        return [
            'thread_id' => (int) $this->mail->thread_id,
            'mail_id' => (int) $this->mail->id,
            'sender_type' => (string) $this->mail->sender_type,
            'sender_id' => (int) $this->mail->sender_id,
            'sender_name' => (string) $name,
            'subject' => (string) $this->mail->subject,
            'snippet' => Str::limit((string) $this->mail->body_text, 160),
            'has_attachments' => $this->mail->attachments()->exists(),
            'sent_at' => optional($this->mail->created_at)->toIso8601String(),
        ];
    }
}
