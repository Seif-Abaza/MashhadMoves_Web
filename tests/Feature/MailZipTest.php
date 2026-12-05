<?php

namespace Tests\Feature;

use App\Jobs\BuildThreadZip;
use App\Models\Admin;
use App\Models\MailAttachment;
use App\Models\MailThread;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailZipTest extends TestCase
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

    private function seedThread(): MailThread
    {
        $thread = MailThread::create([
            'subject' => 'Zip me',
            'created_by_type' => 'admin',
            'created_by_id' => $this->admin->id,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => $this->admin->id,
            'subject' => 'Zip me',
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

        $mail->attachments()->create([
            'uuid' => 'zip-attachment-'.$mail->id,
            'original_name' => 'report.pdf',
            'mime' => 'application/pdf',
            'size' => 10,
            'disk' => 'local',
            'path' => 'private/mail_attachments/report.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);

        Storage::disk('local')->put('private/mail_attachments/report.pdf', '%PDF-1.4 zip');

        return $thread;
    }

    public function test_token_for_is_deterministic_per_thread(): void
    {
        $first = MailThread::create(['subject' => 'A', 'created_by_type' => 'admin', 'created_by_id' => $this->admin->id]);
        $second = MailThread::create(['subject' => 'B', 'created_by_type' => 'admin', 'created_by_id' => $this->admin->id]);

        $this->assertSame(BuildThreadZip::tokenFor($first), BuildThreadZip::tokenFor($first->fresh()));
        $this->assertNotSame(BuildThreadZip::tokenFor($first), BuildThreadZip::tokenFor($second));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', BuildThreadZip::tokenFor($first));
    }

    public function test_requesting_a_zip_dispatches_the_job_and_reports_not_ready(): void
    {
        $thread = $this->seedThread();
        Queue::fake();

        $response = $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/threads/'.$thread->id.'/zip')
            ->assertOk();

        $token = $response->json('token');
        $this->assertSame(BuildThreadZip::tokenFor($thread), $token);
        Queue::assertPushed(BuildThreadZip::class);

        $statusUrl = URL::signedRoute('producer.mail.threads.zipStatus', [
            'thread' => $thread->id,
            'token' => $token,
        ]);

        $this->actingAs($this->producer, 'producer')
            ->getJson($statusUrl)
            ->assertOk()
            ->assertJson(['status' => 200, 'ready' => false]);
    }

    public function test_status_and_download_work_after_the_job_builds_the_zip(): void
    {
        $thread = $this->seedThread();
        $token = BuildThreadZip::tokenFor($thread);

        (new BuildThreadZip($thread))->handle();

        $statusUrl = URL::signedRoute('producer.mail.threads.zipStatus', [
            'thread' => $thread->id,
            'token' => $token,
        ]);

        $url = $this->actingAs($this->producer, 'producer')
            ->getJson($statusUrl)
            ->assertOk()
            ->assertJson(['status' => 200, 'ready' => true])
            ->json('url');

        $this->assertNotNull($url);

        $this->actingAs($this->producer, 'producer')
            ->getJson($url)
            ->assertOk()
            ->assertHeader('content-type', 'application/zip');
    }

    public function test_foreign_user_cannot_download_or_request_the_zip(): void
    {
        $thread = $this->seedThread();
        $token = BuildThreadZip::tokenFor($thread);

        $this->actingAs($this->otherProducer, 'producer')
            ->postJson('/producer/mail/threads/'.$thread->id.'/zip')
            ->assertForbidden();

        $downloadUrl = URL::signedRoute('producer.mail.threads.zipDownload', [
            'thread' => $thread->id,
            'token' => $token,
        ]);

        $this->actingAs($this->otherProducer, 'producer')
            ->getJson($downloadUrl)
            ->assertForbidden();
    }
}
