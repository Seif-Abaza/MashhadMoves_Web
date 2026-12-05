<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Forward-only migration from the legacy conversation/message tables into the
 * internal mail schema. Conversation pairs become threads, messages become
 * mails, and the "other party" becomes a To recipient with a per-user state.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_conversation') || ! Schema::hasTable('tbl_message')) {
            return;
        }

        $now = now();
        $conversations = DB::table('tbl_conversation')->orderBy('id')->get();

        foreach ($conversations as $conversation) {
            $messages = DB::table('tbl_message')
                ->where('conversation_id', $conversation->id)
                ->orderBy('id')
                ->get();

            if ($messages->isEmpty()) {
                continue;
            }

            $first = $messages->first();
            $subject = trim((string) ($conversation->subject ?? ''));

            if ($subject === '') {
                $excerpt = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $first->body)));
                $subject = $excerpt === ''
                    ? 'Conversation #'.$conversation->id
                    : Str::limit($excerpt, 60);
            }

            $firstSenderType = $this->senderType($first, $conversation);
            $firstSenderId = $this->senderId($first, $conversation, $firstSenderType);
            $createdAt = $first->created_at ?? $now;

            $threadId = DB::table('mail_threads')->insertGetId([
                'subject' => $subject,
                'created_by_type' => $firstSenderType,
                'created_by_id' => $firstSenderId,
                'last_message_at' => $messages->last()->created_at ?? $createdAt,
                'message_count' => $messages->count(),
                'created_at' => $createdAt,
                'updated_at' => $messages->last()->updated_at ?? $createdAt,
            ]);

            $messageCount = 0;

            foreach ($messages as $message) {
                $senderType = $this->senderType($message, $conversation);
                $senderId = $this->senderId($message, $conversation, $senderType);
                $body = (string) ($message->body ?? '');
                $bodyHtml = $this->bodyHtml($body);
                $bodyText = $this->bodyText($body);
                $created = $message->created_at ?? $createdAt;

                $mailId = DB::table('mails')->insertGetId([
                    'thread_id' => $threadId,
                    'sender_type' => $senderType,
                    'sender_id' => $senderId,
                    'subject' => $subject,
                    'body_html' => $bodyHtml,
                    'body_text' => $bodyText,
                    'priority' => 'normal',
                    'status' => 'sent',
                    'read_receipt_requested' => 0,
                    'created_at' => $created,
                    'updated_at' => $message->updated_at ?? $created,
                ]);

                $messageCount++;

                $recipientType = $senderType === 'admin' ? 'producer' : 'admin';
                $recipientId = $senderType === 'admin'
                    ? (int) $conversation->producer_id
                    : (int) $conversation->admin_id;

                $isRead = (bool) ($message->is_read ?? false);
                $readAt = $isRead ? ($message->read_at ?? $created) : null;

                if ($recipientId > 0) {
                    DB::table('mail_recipients')->insert([
                        'mail_id' => $mailId,
                        'kind' => 'to',
                        'recipient_type' => $recipientType,
                        'recipient_id' => $recipientId,
                        'recipient_name' => null,
                        'read_at' => $readAt,
                        'created_at' => $created,
                        'updated_at' => $message->updated_at ?? $created,
                    ]);

                    DB::table('mail_user_states')->insert([
                        'user_type' => $recipientType,
                        'user_id' => $recipientId,
                        'mail_id' => $mailId,
                        'folder' => 'inbox',
                        'unread' => $isRead ? 0 : 1,
                        'starred' => 0,
                        'important' => 0,
                        'created_at' => $created,
                        'updated_at' => $message->updated_at ?? $created,
                    ]);
                }

                DB::table('mail_user_states')->insert([
                    'user_type' => $senderType,
                    'user_id' => $senderId,
                    'mail_id' => $mailId,
                    'folder' => 'sent',
                    'unread' => 0,
                    'starred' => 0,
                    'important' => 0,
                    'created_at' => $created,
                    'updated_at' => $message->updated_at ?? $created,
                ]);

                $this->migrateAttachments($message, $mailId, $senderType, $senderId, $created);
            }

            DB::table('mail_threads')->where('id', $threadId)->update([
                'message_count' => $messageCount,
                'last_message_at' => $messages->last()->created_at ?? $createdAt,
                'updated_at' => $messages->last()->updated_at ?? $createdAt,
            ]);
        }
    }

    public function down(): void
    {
        // Forward-only: the legacy tables are dropped by the next migration and
        // there is no reliable way to rebuild conversation pairing from mail.
    }

    private function senderType(object $message, object $conversation): string
    {
        return in_array((string) ($message->sender_type ?? ''), ['admin', 'producer'], true)
            ? (string) $message->sender_type
            : 'admin';
    }

    private function senderId(object $message, object $conversation, string $senderType): int
    {
        $id = (int) ($message->sender_id ?? 0);

        if ($id > 0) {
            return $id;
        }

        return $senderType === 'admin'
            ? (int) $conversation->admin_id
            : (int) $conversation->producer_id;
    }

    private function bodyHtml(string $body): string
    {
        if ($body === '') {
            return '<p></p>';
        }

        if (preg_match('/<[^>]+>/', $body) === 1) {
            return $body;
        }

        return nl2br(e($body), false);
    }

    private function bodyText(string $body): string
    {
        return trim((string) html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function migrateAttachments(object $message, int $mailId, string $senderType, int $senderId, $createdAt): void
    {
        if (! Schema::hasTable('tbl_message_attachment')) {
            return;
        }

        $attachments = DB::table('tbl_message_attachment')
            ->where('message_id', $message->id)
            ->orderBy('id')
            ->get();

        foreach ($attachments as $attachment) {
            DB::table('mail_attachments')->insert([
                'mail_id' => $mailId,
                'uuid' => (string) ($attachment->uuid ?: Str::uuid()),
                'original_name' => (string) ($attachment->original_name ?: 'attachment'),
                'mime' => $attachment->mime ?: null,
                'size' => (int) ($attachment->size ?? 0),
                'disk' => (string) ($attachment->disk ?: 'local'),
                'path' => (string) ($attachment->path ?? ''),
                'owner_type' => $senderType,
                'owner_id' => $senderId,
                'created_at' => $attachment->created_at ?? $createdAt,
                'updated_at' => $attachment->updated_at ?? $createdAt,
            ]);
        }
    }
};
