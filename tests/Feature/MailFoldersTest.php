<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailThread;
use App\Models\Producer;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailFoldersTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Admin $otherAdmin;
    private Producer $producer;
    private Producer $otherProducer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        $this->admin = Admin::create(['user_name' => 'admin-one', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->otherAdmin = Admin::create(['user_name' => 'admin-two', 'email' => 'admin2@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'status' => 1]);
        $this->otherProducer = Producer::create(['user_name' => 'producer-two', 'status' => 1]);
    }

    private function seedMail(string $senderType, int $senderId, array $recipients, string $subject, string $body, array $attachment = []): array
    {
        $thread = MailThread::create([
            'subject' => $subject,
            'created_by_type' => $senderType,
            'created_by_id' => $senderId,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'subject' => $subject,
            'body_html' => '<p>'.$body.'</p>',
            'body_text' => $body,
            'priority' => 'normal',
            'status' => 'sent',
        ]);

        foreach ($recipients as $recipient) {
            $mail->recipients()->create([
                'kind' => $recipient['kind'] ?? 'to',
                'recipient_type' => $recipient['type'],
                'recipient_id' => $recipient['id'],
                'recipient_name' => $recipient['name'] ?? null,
            ]);
            $mail->states()->create([
                'user_type' => $recipient['type'],
                'user_id' => $recipient['id'],
                'folder' => 'inbox',
                'unread' => 1,
            ]);
        }

        $mail->states()->create([
            'user_type' => $senderType,
            'user_id' => $senderId,
            'folder' => 'sent',
            'unread' => 0,
        ]);

        if ($attachment !== []) {
            $mail->attachments()->create($attachment);
        }

        return [$thread, $mail];
    }

    public function test_folder_counts_are_scoped_per_user(): void
    {
        [$threadA] = $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Hello Producer', 'Body A');
        [$threadB] = $this->seedMail('producer', $this->producer->id, [
            ['type' => 'admin', 'id' => $this->admin->id, 'name' => 'Admin One'],
        ], 'Reply from producer', 'Body B');
        $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'With attachment', 'Body C', [
            'uuid' => 'att-1',
            'original_name' => 'photo.png',
            'mime' => 'image/png',
            'size' => 10,
            'path' => 'private/mail_attachments/att-1.png',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);

        $producerFolders = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/folders')
            ->assertOk()
            ->json('folders');

        $this->assertSame(2, $producerFolders['inbox']);
        $this->assertSame(2, $producerFolders['unread']);
        $this->assertSame(1, $producerFolders['sent']);
        $this->assertSame(0, $producerFolders['drafts']);

        $adminFolders = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/mail/folders')
            ->assertOk()
            ->json('folders');

        $this->assertSame(1, $adminFolders['inbox']);
        $this->assertSame(1, $adminFolders['unread']);
        $this->assertSame(2, $adminFolders['sent']);
    }

    public function test_thread_listing_returns_only_the_viewers_inbox_threads(): void
    {
        [$threadA] = $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Hello Producer', 'Body A');
        [$threadB] = $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->otherProducer->id, 'name' => 'Producer Two'],
        ], 'For the other producer', 'Body B');

        $payload = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?folder=inbox')
            ->assertOk()
            ->json();

        $this->assertCount(1, $payload['threads']);
        $this->assertSame($threadA->id, $payload['threads'][0]['id']);
        $this->assertTrue($payload['threads'][0]['unread']);
        $this->assertFalse($payload['has_more']);
    }

    public function test_search_matches_subject_body_recipient_and_sender_names(): void
    {
        $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Quarterly budget', 'Please review the numbers');
        $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Other subject', 'Nothing to see');

        $bySubject = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?q=budget')
            ->assertOk()
            ->json('threads');
        $this->assertCount(1, $bySubject);

        $byBody = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?q=numbers')
            ->assertOk()
            ->json('threads');
        $this->assertCount(1, $byBody);

        $bySender = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?q=admin-one')
            ->assertOk()
            ->json('threads');
        $this->assertCount(2, $bySender);
    }

    public function test_has_attachment_filter_returns_only_threads_with_files(): void
    {
        [$withAttachment] = $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Has a file', 'Body', [
            'uuid' => 'att-2',
            'original_name' => 'file.pdf',
            'mime' => 'application/pdf',
            'size' => 20,
            'path' => 'private/mail_attachments/att-2.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);
        $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'No file', 'Body');

        $threads = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?folder=inbox&has_attachment=1')
            ->assertOk()
            ->json('threads');

        $this->assertCount(1, $threads);
        $this->assertSame($withAttachment->id, $threads[0]['id']);
        $this->assertTrue($threads[0]['has_attachment']);
    }

    public function test_bcc_recipients_are_hidden_from_non_bcc_viewers(): void
    {
        [$thread, $mail] = $this->seedMail('admin', $this->otherAdmin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
            ['type' => 'producer', 'id' => $this->otherProducer->id, 'name' => 'Producer Two', 'kind' => 'bcc'],
        ], 'Confidential', 'Only for one of you');

        $asTo = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads/'.$thread->id)
            ->assertOk()
            ->json('mails.0.recipients');

        $this->assertSame(['to'], collect($asTo)->pluck('kind')->unique()->values()->all());
        $this->assertNotContains($this->otherProducer->id, collect($asTo)->where('kind', 'bcc')->pluck('recipient_id'));

        $asBcc = $this->actingAs($this->otherProducer, 'producer')
            ->getJson('/producer/mail/threads/'.$thread->id)
            ->assertOk()
            ->json('mails.0.recipients');

        $this->assertTrue(collect($asBcc)->contains(fn ($r) => $r['kind'] === 'bcc' && $r['recipient_id'] === $this->otherProducer->id));

        $asSender = $this->actingAs($this->otherAdmin, 'admin')
            ->getJson('/admin/mail/threads/'.$thread->id)
            ->assertOk()
            ->json('mails.0.recipients');

        $this->assertTrue(collect($asSender)->contains(fn ($r) => $r['kind'] === 'bcc'));
    }

    public function test_non_participant_cannot_open_a_thread(): void
    {
        [$thread] = $this->seedMail('admin', $this->admin->id, [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ], 'Private', 'Body');

        $this->actingAs($this->otherProducer, 'producer')
            ->getJson('/producer/mail/threads/'.$thread->id)
            ->assertForbidden();
    }
}
