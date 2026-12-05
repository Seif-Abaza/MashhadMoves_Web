<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MailTyping implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly int $threadId,
        public readonly string $userType,
        public readonly int $userId,
        public readonly string $userName,
    ) {
    }

    /**
     * @return array<int,PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('mail-thread.'.$this->threadId)];
    }

    /**
     * @return array<string,mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'thread_id' => $this->threadId,
            'user_type' => $this->userType,
            'user_id' => $this->userId,
            'user_name' => $this->userName,
        ];
    }
}
