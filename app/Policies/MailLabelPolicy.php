<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\MailLabel;
use App\Models\Producer;
use App\Models\User;
use App\Support\MailUser;

class MailLabelPolicy
{
    public function update(Admin|Producer|User $user, MailLabel $label): bool
    {
        return $this->owns($user, $label);
    }

    public function delete(Admin|Producer|User $user, MailLabel $label): bool
    {
        return $this->owns($user, $label);
    }

    private function owns(Admin|Producer|User $user, MailLabel $label): bool
    {
        [$type, $id] = match (true) {
            $user instanceof Admin => [MailUser::TYPE_ADMIN, (int) $user->getAuthIdentifier()],
            $user instanceof Producer => [MailUser::TYPE_PRODUCER, (int) $user->getAuthIdentifier()],
            default => [MailUser::TYPE_USER, (int) $user->getAuthIdentifier()],
        };

        return $label->user_type === $type && (int) $label->user_id === $id;
    }
}
