<?php

namespace App\Services;

use App\Http\Requests\DraftMailRequest;
use App\Http\Requests\ReplyMailRequest;
use App\Http\Requests\SendMailRequest;
use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\MailThread;
use App\Models\MailUserState;
use App\Models\Producer;
use App\Models\User;
use App\Support\MailUser;
use Illuminate\Support\Str;

final class MailComposer
{
    public function __construct(private readonly HtmlSanitizer $sanitizer)
    {
    }

    public function send(MailUser $from, SendMailRequest $request): MailThread
    {
        $data = $request->validated();
        $bodyHtml = $this->sanitizer->clean((string) $data['body_html']);
        $bodyText = $this->sanitizer->toText($bodyHtml);
        $subject = (string) $data['subject'];
        $recipients = $this->normalizeRecipients($data);

        $draft = null;
        if (! empty($data['draft_id'])) {
            $draft = Mail::query()
                ->where('id', (int) $data['draft_id'])
                ->where('sender_type', $from->type())
                ->where('sender_id', $from->id())
                ->where('status', 'draft')
                ->first();
        }

        if ($draft !== null) {
            $thread = $draft->thread;
            $draft->update([
                'subject' => $subject,
                'body_html' => $bodyHtml,
                'body_text' => $bodyText,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'sent',
                'read_receipt_requested' => (bool) ($data['read_receipt'] ?? false),
            ]);
            $draft->recipients()->delete();
            $draft->states()->delete();
            $mail = $draft;
        } else {
            $thread = MailThread::create([
                'subject' => $subject,
                'created_by_type' => $from->type(),
                'created_by_id' => $from->id(),
                'last_message_at' => now(),
                'message_count' => 0,
            ]);
            $mail = $thread->mails()->create([
                'sender_type' => $from->type(),
                'sender_id' => $from->id(),
                'subject' => $subject,
                'body_html' => $bodyHtml,
                'body_text' => $bodyText,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'sent',
                'read_receipt_requested' => (bool) ($data['read_receipt'] ?? false),
            ]);
        }

        $thread->update(['subject' => $subject]);

        $this->createRecipientRows($mail, $recipients);
        $this->createStates($mail, $from, $recipients);
        $this->attachOwnedAttachments($mail, $from, $data['attachment_ids'] ?? []);

        $thread->update([
            'message_count' => $thread->mails()->where('status', 'sent')->count(),
            'last_message_at' => now(),
        ]);

        return $thread->fresh();
    }

    public function reply(MailUser $from, MailThread $thread, ReplyMailRequest $request): Mail
    {
        $data = $request->validated();
        $lastMail = $thread->mails()->orderByDesc('id')->firstOrFail();
        $mode = (string) ($data['mode'] ?? 'reply');

        $bodyHtml = $this->sanitizer->clean((string) $data['body_html']);
        $bodyText = $this->sanitizer->toText($bodyHtml);
        $subject = $this->replySubject($thread, $lastMail, $mode);
        $recipients = $this->replyRecipients($from, $lastMail, $mode, $data);

        $mail = $thread->mails()->create([
            'sender_type' => $from->type(),
            'sender_id' => $from->id(),
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => $bodyText,
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'sent',
            'read_receipt_requested' => (bool) ($data['read_receipt'] ?? false),
        ]);

        $this->createRecipientRows($mail, $recipients);
        $this->createStates($mail, $from, $recipients);
        $this->attachOwnedAttachments($mail, $from, $data['attachment_ids'] ?? []);

        if (! empty($data['include_attachments'])) {
            $this->copyAttachments($lastMail, $mail);
        }

        $thread->update([
            'subject' => $thread->subject ?: $subject,
            'message_count' => $thread->mails()->where('status', 'sent')->count(),
            'last_message_at' => now(),
        ]);

        return $mail;
    }

    public function saveDraft(MailUser $from, DraftMailRequest $request, ?Mail $draft = null): Mail
    {
        $data = $request->validated();
        $bodyHtml = $this->sanitizer->clean((string) ($data['body_html'] ?? ''));
        $bodyText = $this->sanitizer->toText($bodyHtml);
        $subject = $data['subject'] ?? null;

        if ($draft === null && ! empty($data['draft_id'])) {
            $draft = Mail::query()
                ->where('id', (int) $data['draft_id'])
                ->where('sender_type', $from->type())
                ->where('sender_id', $from->id())
                ->where('status', 'draft')
                ->first();
        }

        if ($draft !== null) {
            $thread = $draft->thread;
            $draft->update([
                'subject' => $subject,
                'body_html' => $bodyHtml,
                'body_text' => $bodyText,
                'priority' => $data['priority'] ?? $draft->priority ?? 'normal',
            ]);
        } else {
            $thread = MailThread::create([
                'subject' => $subject,
                'created_by_type' => $from->type(),
                'created_by_id' => $from->id(),
                'last_message_at' => now(),
                'message_count' => 0,
            ]);
            $draft = $thread->mails()->create([
                'sender_type' => $from->type(),
                'sender_id' => $from->id(),
                'subject' => $subject,
                'body_html' => $bodyHtml,
                'body_text' => $bodyText,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'draft',
                'read_receipt_requested' => false,
            ]);
        }

        $thread->update(['subject' => $subject]);

        $draft->recipients()->delete();
        $this->createRecipientRows($draft, $this->normalizeRecipients($data));

        MailUserState::query()->where('mail_id', $draft->id)->delete();
        MailUserState::create([
            'user_type' => $from->type(),
            'user_id' => $from->id(),
            'mail_id' => $draft->id,
            'folder' => 'draft',
            'unread' => 0,
        ]);

        $this->attachOwnedAttachments($draft, $from, $data['attachment_ids'] ?? []);

        return $draft->fresh();
    }

    private function replySubject(MailThread $thread, Mail $lastMail, string $mode): string
    {
        $base = (string) ($thread->subject ?: $lastMail->subject ?: '');

        if ($mode === 'forward') {
            $base = (string) preg_replace('/^Fwd:\s*/i', '', $base);

            return 'Fwd: '.$base;
        }

        if (preg_match('/^Re:\s*/i', $base) === 1) {
            return $base;
        }

        return 'Re: '.$base;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<int,array{kind:string,type:string,id:int,name:?string}>
     */
    private function replyRecipients(MailUser $from, Mail $lastMail, string $mode, array $data): array
    {
        if ($mode === 'forward') {
            return $this->normalizeRecipients($data);
        }

        $lists = [
            'to' => $data['to'] ?? [],
            'cc' => $data['cc'] ?? [],
            'bcc' => $data['bcc'] ?? [],
        ];

        if ($lists['to'] === []) {
            $senderType = (string) $lastMail->sender_type;
            $senderId = (int) $lastMail->sender_id;
            if (! $from->is($senderType, $senderId)) {
                $lists['to'][] = ['type' => $senderType, 'id' => $senderId];
            }
        }

        if ($mode === 'reply_all') {
            foreach ($lastMail->recipients()->get() as $recipient) {
                if (! in_array($recipient->kind, ['to', 'cc'], true)) {
                    continue;
                }

                $type = (string) $recipient->recipient_type;
                $id = (int) $recipient->recipient_id;

                if ($from->is($type, $id) || $this->listContains($lists['to'], $type, $id) || $this->listContains($lists['cc'], $type, $id)) {
                    continue;
                }

                $lists['cc'][] = ['type' => $type, 'id' => $id];
            }
        }

        return $this->normalizeRecipients($lists);
    }

    /**
     * @param  array<int,array<string,mixed>>  $list
     */
    private function listContains(array $list, string $type, int $id): bool
    {
        foreach ($list as $item) {
            if (is_array($item) && ($item['type'] ?? null) === $type && (int) ($item['id'] ?? 0) === $id) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<int,array{kind:string,type:string,id:int,name:?string}>
     */
    private function normalizeRecipients(array $data): array
    {
        $normalized = [];
        $seen = [];

        foreach (['to', 'cc', 'bcc'] as $kind) {
            $items = $data[$kind] ?? [];
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $type = (string) ($item['type'] ?? '');
                $id = (int) ($item['id'] ?? 0);

                if (! in_array($type, ['admin', 'producer', 'user'], true) || $id <= 0) {
                    continue;
                }

                $key = $kind.'|'.$type.'|'.$id;
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $normalized[] = [
                    'kind' => $kind,
                    'type' => $type,
                    'id' => $id,
                    'name' => $this->recipientName($type, $id),
                ];
            }
        }

        return $normalized;
    }

    /**
     * @param  array<int,array{kind:string,type:string,id:int,name:?string}>  $recipients
     */
    private function createRecipientRows(Mail $mail, array $recipients): void
    {
        foreach ($recipients as $recipient) {
            $mail->recipients()->create([
                'kind' => $recipient['kind'],
                'recipient_type' => $recipient['type'],
                'recipient_id' => $recipient['id'],
                'recipient_name' => $recipient['name'],
            ]);
        }
    }

    /**
     * @param  array<int,array{kind:string,type:string,id:int,name:?string}>  $recipients
     */
    private function createStates(Mail $mail, MailUser $from, array $recipients): void
    {
        MailUserState::updateOrCreate(
            [
                'user_type' => $from->type(),
                'user_id' => $from->id(),
                'mail_id' => $mail->id,
            ],
            [
                'folder' => 'sent',
                'unread' => 0,
                'trashed_at' => null,
                'snoozed_until' => null,
            ]
        );

        foreach ($recipients as $recipient) {
            MailUserState::firstOrCreate(
                [
                    'user_type' => $recipient['type'],
                    'user_id' => $recipient['id'],
                    'mail_id' => $mail->id,
                ],
                [
                    'folder' => 'inbox',
                    'unread' => 1,
                ]
            );
        }
    }

    /**
     * @param  array<int,int|string>  $attachmentIds
     */
    private function attachOwnedAttachments(Mail $mail, MailUser $from, array $attachmentIds): void
    {
        if ($attachmentIds === []) {
            return;
        }

        MailAttachment::query()
            ->whereIn('id', array_map('intval', $attachmentIds))
            ->where('owner_type', $from->type())
            ->where('owner_id', $from->id())
            ->where(function ($query) use ($mail): void {
                $query->whereNull('mail_id')->orWhere('mail_id', $mail->id);
            })
            ->update(['mail_id' => $mail->id]);
    }

    private function copyAttachments(Mail $source, Mail $target): void
    {
        foreach ($source->attachments()->get() as $attachment) {
            $target->attachments()->create([
                'uuid' => (string) Str::uuid(),
                'original_name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => $attachment->size,
                'disk' => $attachment->disk,
                'path' => $attachment->path,
                'owner_type' => $attachment->owner_type,
                'owner_id' => $attachment->owner_id,
            ]);
        }
    }

    private function recipientName(string $type, int $id): ?string
    {
        $model = match ($type) {
            'admin' => Admin::find($id),
            'producer' => Producer::find($id),
            'user' => User::find($id),
            default => null,
        };

        if ($model === null) {
            return null;
        }

        return $model->full_name ?? $model->user_name ?? $model->name ?? null;
    }
}
