<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\MailThread;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailAttachmentTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;
    private Producer $otherProducer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        Storage::fake('local');

        Schema::table('tbl_admin', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
        });
        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('telegram_id')->nullable();
        });

        $this->admin = Admin::create(['user_name' => 'admin-one', 'full_name' => 'Admin One', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'full_name' => 'Producer One', 'email' => 'producer@example.com', 'status' => 1]);
        $this->otherProducer = Producer::create(['user_name' => 'producer-two', 'full_name' => 'Producer Two', 'email' => 'producer2@example.com', 'status' => 1]);
    }

    private function seedMailWithAttachment(): array
    {
        $thread = MailThread::create([
            'subject' => 'With a file',
            'created_by_type' => 'admin',
            'created_by_id' => $this->admin->id,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => $this->admin->id,
            'subject' => 'With a file',
            'body_html' => '<p>Body</p>',
            'body_text' => 'Body',
            'priority' => 'normal',
            'status' => 'sent',
        ]);

        $mail->recipients()->create([
            'kind' => 'to',
            'recipient_type' => 'producer',
            'recipient_id' => $this->producer->id,
            'recipient_name' => 'Producer One',
        ]);

        Storage::disk('local')->put('private/mail_attachments/file.pdf', '%PDF-1.4 test');

        $attachment = $mail->attachments()->create([
            'uuid' => 'attachment-one',
            'original_name' => 'file.pdf',
            'mime' => 'application/pdf',
            'size' => 13,
            'disk' => 'local',
            'path' => 'private/mail_attachments/file.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);

        return [$thread, $mail, $attachment];
    }

    public function test_store_accepts_a_real_png_and_returns_attachment_ids(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/attachments', [
                'files' => [UploadedFile::fake()->image('photo.png', 20, 20)],
            ])
            ->assertOk();

        $attachments = $response->json('attachments');
        $this->assertCount(1, $attachments);
        $this->assertSame('photo.png', $attachments[0]['original_name']);
        $this->assertSame('image/png', $attachments[0]['mime']);

        $row = MailAttachment::findOrFail($attachments[0]['id']);
        $this->assertNull($row->mail_id);
        $this->assertSame('admin', $row->owner_type);
        $this->assertSame($this->admin->id, $row->owner_id);
        $this->assertTrue(Storage::disk('local')->exists($row->path));
    }

    public function test_store_rejects_a_disguised_png_with_non_png_bytes(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/attachments', [
                'files' => [UploadedFile::fake()->createWithContent('evil.png', 'this is definitely not a png')],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('files.0');

        $this->assertSame(0, MailAttachment::count());
    }

    public function test_recipient_can_download_the_attachment_via_a_signed_url(): void
    {
        [, , $attachment] = $this->seedMailWithAttachment();

        $url = URL::signedRoute('producer.mail.attachment.download', ['attachment' => $attachment->id]);

        $response = $this->actingAs($this->producer, 'producer')
            ->getJson($url)
            ->assertOk();

        $this->assertStringContainsString('file.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_unsigned_attachment_url_is_rejected(): void
    {
        [, , $attachment] = $this->seedMailWithAttachment();

        $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/attachments/'.$attachment->id.'/download')
            ->assertForbidden();
    }

    public function test_foreign_user_cannot_download_attachment(): void
    {
        [, , $attachment] = $this->seedMailWithAttachment();

        $url = URL::signedRoute('producer.mail.attachment.download', ['attachment' => $attachment->id]);

        $this->actingAs($this->otherProducer, 'producer')
            ->getJson($url)
            ->assertForbidden();
    }

    public function test_pending_attachments_are_not_downloadable(): void
    {
        $attachment = MailAttachment::create([
            'uuid' => 'pending-one',
            'original_name' => 'pending.pdf',
            'mime' => 'application/pdf',
            'size' => 4,
            'disk' => 'local',
            'path' => 'private/mail_attachments/pending.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);

        $url = URL::signedRoute('admin.mail.attachment.download', ['attachment' => $attachment->id]);

        $this->actingAs($this->admin, 'admin')
            ->getJson($url)
            ->assertNotFound();
    }
}
