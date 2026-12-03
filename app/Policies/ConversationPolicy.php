<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Producer;

class ConversationPolicy
{
    public function view(Admin|Producer $user, Conversation $conversation): bool
    {
        return $user instanceof Admin
            || (int) $conversation->producer_id === (int) $user->id;
    }

    public function reply(Admin|Producer $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation) && (int) $conversation->status === 1;
    }
}
