<?php

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Producer;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Channel authorization callbacks decide who may listen to a private
| channel. The internal messaging module uses one private channel per
| conversation; admins may listen to all, producers only to their own.
| Pusher-compatible drivers strip the "private-" prefix before matching.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversation.{id}', function ($user, $id) {
    if ($user instanceof Admin) {
        return ['id' => $user->id, 'name' => $user->user_name];
    }

    if ($user instanceof Producer) {
        $conversation = Conversation::find((int) $id);

        if ($conversation && (int) $conversation->producer_id === (int) $user->id) {
            return ['id' => $user->id, 'name' => $user->full_name];
        }
    }

    return false;
}, ['guards' => ['admin', 'producer']]);

// Internal Mail: one private channel per participant, keyed by type and id.
Broadcast::channel('mail.{type}.{id}', function ($user, $type, $id) {
    $actualType = match (true) {
        $user instanceof Admin => 'admin',
        $user instanceof Producer => 'producer',
        default => 'user',
    };

    if ($actualType !== (string) $type || (int) $user->id !== (int) $id) {
        return false;
    }

    return ['id' => $user->id, 'name' => $user->user_name ?? $user->full_name ?? ''];
}, ['guards' => ['admin', 'producer']]);
