<?php

namespace App\Services;

use App\Models\Mail;
use App\Models\MailLabel;
use App\Models\MailLabelAssignment;
use App\Models\MailRecipient;
use App\Models\MailUserState;
use App\Support\MailUser;
use Illuminate\Support\Carbon;

final class MailStateService
{
    private const LABEL_ACTIONS = ['label_add', 'label_remove'];

    /**
     * Apply a state transition to the caller's own mail_user_states rows only.
     *
     * @param  array<int,int|string>  $threadIds
     * @param  array<string,mixed>  $options
     */
    public function apply(MailUser $user, array $threadIds, string $action, array $options = []): void
    {
        $threadIds = array_values(array_unique(array_map('intval', $threadIds)));
        if ($threadIds === []) {
            return;
        }

        $mailIds = Mail::whereIn('thread_id', $threadIds)->pluck('id')->all();
        if ($mailIds === []) {
            return;
        }

        $participantMailIds = $this->participantMailIds($user, $mailIds);

        if (in_array($action, self::LABEL_ACTIONS, true)) {
            $this->applyLabel($user, $participantMailIds, $action, (int) ($options['label_id'] ?? 0));

            return;
        }

        if ($participantMailIds === []) {
            return;
        }

        $this->ensureStates($user, $participantMailIds);

        $states = MailUserState::query()
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->whereIn('mail_id', $participantMailIds);

        switch ($action) {
            case 'mark_read':
                $states->update(['unread' => 0]);
                MailRecipient::query()
                    ->whereIn('mail_id', $participantMailIds)
                    ->where('recipient_type', $user->type())
                    ->where('recipient_id', $user->id())
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
                break;
            case 'mark_unread':
                $states->update(['unread' => 1]);
                break;
            case 'archive':
                $states->update(['folder' => 'archived']);
                break;
            case 'trash':
                $states->update(['folder' => 'trash', 'trashed_at' => now()]);
                break;
            case 'restore':
                $states->update(['folder' => 'inbox', 'trashed_at' => null, 'snoozed_until' => null]);
                break;
            case 'spam':
                $states->update(['folder' => 'spam']);
                break;
            case 'unspam':
                $states->update(['folder' => 'inbox']);
                break;
            case 'star':
                $states->update(['starred' => 1]);
                break;
            case 'unstar':
                $states->update(['starred' => 0]);
                break;
            case 'important':
                $states->update(['important' => 1]);
                break;
            case 'unimportant':
                $states->update(['important' => 0]);
                break;
            case 'snooze':
                $states->update([
                    'folder' => 'inbox',
                    'trashed_at' => null,
                    'snoozed_until' => Carbon::parse($options['until'] ?? now()->addDay()),
                ]);
                break;
            case 'unsnooze':
                $states->update(['snoozed_until' => null]);
                break;
        }
    }

    /**
     * @param  array<int,int>  $mailIds
     * @return array<int,int>
     */
    private function participantMailIds(MailUser $user, array $mailIds): array
    {
        return Mail::query()
            ->whereIn('id', $mailIds)
            ->where(function ($query) use ($user): void {
                $query->where(function ($query) use ($user): void {
                    $query->where('sender_type', $user->type())->where('sender_id', $user->id());
                })->orWhereHas('recipients', function ($query) use ($user): void {
                    $query->where('recipient_type', $user->type())->where('recipient_id', $user->id());
                });
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<int,int>  $mailIds
     */
    private function ensureStates(MailUser $user, array $mailIds): void
    {
        $existing = MailUserState::query()
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->whereIn('mail_id', $mailIds)
            ->pluck('mail_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $missing = array_values(array_diff($mailIds, $existing));
        if ($missing === []) {
            return;
        }

        $mails = Mail::query()->whereIn('id', $missing)->get(['id', 'sender_type', 'sender_id']);

        foreach ($mails as $mail) {
            $isSender = $mail->sender_type === $user->type() && (int) $mail->sender_id === $user->id();

            MailUserState::firstOrCreate(
                [
                    'user_type' => $user->type(),
                    'user_id' => $user->id(),
                    'mail_id' => $mail->id,
                ],
                [
                    'folder' => $isSender ? 'sent' : 'inbox',
                    'unread' => $isSender ? 0 : 1,
                ]
            );
        }
    }

    /**
     * @param  array<int,int>  $mailIds
     */
    private function applyLabel(MailUser $user, array $mailIds, string $action, int $labelId): void
    {
        if ($labelId <= 0 || $mailIds === []) {
            return;
        }

        $ownsLabel = MailLabel::query()
            ->where('id', $labelId)
            ->where('user_type', $user->type())
            ->where('user_id', $user->id())
            ->exists();

        if (! $ownsLabel) {
            return;
        }

        if ($action === 'label_add') {
            foreach ($mailIds as $mailId) {
                MailLabelAssignment::firstOrCreate(['label_id' => $labelId, 'mail_id' => $mailId]);
            }

            return;
        }

        MailLabelAssignment::query()
            ->where('label_id', $labelId)
            ->whereIn('mail_id', $mailIds)
            ->delete();
    }
}
