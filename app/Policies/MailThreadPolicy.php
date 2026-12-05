<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailThread;
use App\Models\Producer;
use App\Models\User;
use App\Support\MailUser;

class MailThreadPolicy
{
    public function view(Admin|Producer|User $user, MailThread $thread): bool
    {
        [$type, $id] = $this->identity($user);

        return Mail::query()
            ->where('thread_id', $thread->id)
            ->where(function ($query) use ($type, $id): void {
                $query->where(function ($query) use ($type, $id): void {
                    $query->where('sender_type', $type)->where('sender_id', $id);
                })->orWhereHas('recipients', function ($query) use ($type, $id): void {
                    $query->where('recipient_type', $type)->where('recipient_id', $id);
                });
            })
            ->exists();
    }

    /**
     * @return array{0:string,1:int}
     */
    private function identity(Admin|Producer|User $user): array
    {
        if ($user instanceof Admin) {
            return [MailUser::TYPE_ADMIN, (int) $user->getAuthIdentifier()];
        }

        if ($user instanceof Producer) {
            return [MailUser::TYPE_PRODUCER, (int) $user->getAuthIdentifier()];
        }

        return [MailUser::TYPE_USER, (int) $user->getAuthIdentifier()];
    }
}
