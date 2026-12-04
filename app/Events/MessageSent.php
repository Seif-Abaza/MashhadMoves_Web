<?php

namespace App\Events;

use App\Models\Admin;
use App\Models\Message;
use App\Models\Producer;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Message $message)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('conversation.'.$this->message->conversation_id);
    }

    public function broadcastWith(): array
    {
        $sender = $this->message->sender_type === 'admin'
            ? Admin::find($this->message->sender_id)
            : Producer::find($this->message->sender_id);

        $name = $sender
            ? ($sender->full_name ?? $sender->user_name ?? '')
            : '';

        return [
            'message_id' => (int) $this->message->id,
            'conversation_id' => (int) $this->message->conversation_id,
            'sender_type' => (string) $this->message->sender_type,
            'sender_name' => (string) $name,
            'body_excerpt' => \Illuminate\Support\Str::limit(strip_tags((string) $this->message->body), 160),
            'attachment_count' => (int) $this->message->attachments()->count(),
            'created_at' => optional($this->message->created_at)->toIso8601String(),
        ];
    }
}
