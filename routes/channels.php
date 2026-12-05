<?php

use App\Models\Admin;
use App\Models\Mail;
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

// Internal Mail typing indicator: only thread participants may listen.
Broadcast::channel('mail-thread.{threadId}', function ($user, $threadId) {
    $type = match (true) {
        $user instanceof Admin => 'admin',
        $user instanceof Producer => 'producer',
        default => 'user',
    };
    $id = (int) $user->id;

    $isParticipant = Mail::query()
        ->where('thread_id', (int) $threadId)
        ->where(function ($query) use ($type, $id): void {
            $query->where(function ($query) use ($type, $id): void {
                $query->where('sender_type', $type)->where('sender_id', $id);
            })->orWhereHas('recipients', function ($query) use ($type, $id): void {
                $query->where('recipient_type', $type)->where('recipient_id', $id);
            });
        })
        ->exists();

    if (! $isParticipant) {
        return false;
    }

    return ['id' => $id, 'name' => $user->user_name ?? $user->full_name ?? ''];
}, ['guards' => ['admin', 'producer']]);
