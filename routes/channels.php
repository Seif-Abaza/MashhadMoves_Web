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
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('private-conversation.{id}', function ($user, $id, $socketId = null) {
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
