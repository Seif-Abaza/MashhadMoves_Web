<?php

namespace App\Http\Requests\Concerns;

use App\Models\Admin;
use App\Models\Producer;
use App\Models\User;
use Illuminate\Validation\Validator;

trait ValidatesMailRecipients
{
    protected function validateMailRecipients(Validator $validator): void
    {
        foreach (['to', 'cc', 'bcc'] as $kind) {
            $recipients = $this->input($kind, []);
            if (! is_array($recipients)) {
                continue;
            }

            foreach ($recipients as $index => $recipient) {
                if (! is_array($recipient)) {
                    continue;
                }

                $type = $recipient['type'] ?? null;
                $id = $recipient['id'] ?? null;

                if (! in_array($type, ['admin', 'producer', 'user'], true) || ! is_numeric($id)) {
                    continue;
                }

                if (! $this->mailRecipientExists((string) $type, (int) $id)) {
                    $validator->errors()->add(
                        "{$kind}.{$index}.id",
                        __('validation.exists', ['attribute' => "{$kind}.{$index}.id"])
                    );
                }
            }
        }
    }

    protected function mailRecipientExists(string $type, int $id): bool
    {
        return match ($type) {
            'admin' => Admin::query()->whereKey($id)->exists(),
            'producer' => Producer::query()->whereKey($id)->exists(),
            'user' => User::query()->whereKey($id)->exists(),
            default => false,
        };
    }
}
