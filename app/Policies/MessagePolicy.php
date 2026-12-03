<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Message;
use App\Models\Producer;

class MessagePolicy
{
    public function view(Admin|Producer $user, Message $message): bool
    {
        $conversation = $message->conversation;

        if (! $conversation) {
            return false;
        }

        return $user instanceof Admin
            || (int) $conversation->producer_id === (int) $user->id;
    }
}
