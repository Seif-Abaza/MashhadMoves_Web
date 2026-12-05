<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailThread;
use App\Models\MailUserState;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailDraftTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_admin', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
        });
        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
        });

        $this->admin = Admin::create(['user_name' => 'admin-one', 'full_name' => 'Admin One', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'full_name' => 'Producer One', 'email' => 'producer@example.com', 'status' => 1]);
    }

    public function test_draft_store_creates_a_draft_and_draft_state(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/drafts', [
                'to' => [['type' => 'producer', 'id' => $this->producer->id]],
                'subject' => 'Unfinished',
                'body_html' => '<p>Draft body</p>',
            ])
            ->assertOk();

        $draftId = $response->json('draft_id');
        $mail = Mail::findOrFail($draftId);

        $this->assertSame('draft', $mail->status);
        $this->assertSame(0, (int) $mail->thread->message_count);
        $this->assertDatabaseHas('mail_user_states', [
            'mail_id' => $mail->id,
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'folder' => 'draft',
        ]);
        $this->assertDatabaseHas('mail_recipients', [
            'mail_id' => $mail->id,
            'recipient_type' => 'producer',
            'recipient_id' => $this->producer->id,
        ]);
    }

    public function test_draft_update_updates_the_same_mail(): void
    {
        $draftId = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/drafts', [
                'subject' => 'First',
                'body_html' => '<p>Draft one</p>',
            ])
            ->json('draft_id');

        $this->actingAs($this->admin, 'admin')
            ->putJson('/admin/mail/drafts/'.$draftId, [
                'subject' => 'Second',
                'body_html' => '<p>Draft two</p>',
            ])
            ->assertOk();

        $this->assertSame(1, Mail::count());
        $mail = Mail::findOrFail($draftId);
        $this->assertSame('Second', $mail->subject);
        $this->assertSame('Draft two', $mail->body_text);
    }

    public function test_sending_a_draft_flips_status_and_moves_sender_state_to_sent(): void
    {
        $draftId = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/drafts', [
                'to' => [['type' => 'producer', 'id' => $this->producer->id]],
                'subject' => 'Draft to send',
                'body_html' => '<p>Ready</p>',
            ])
            ->json('draft_id');

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', [
                'draft_id' => $draftId,
                'to' => [['type' => 'producer', 'id' => $this->producer->id]],
                'subject' => 'Draft to send',
                'body_html' => '<p>Ready</p>',
            ])
            ->assertOk();

        $mail = Mail::findOrFail($draftId);
        $this->assertSame('sent', $mail->status);
        $this->assertSame(1, Mail::count());
        $this->assertTrue(MailUserState::where('mail_id', $mail->id)->where('user_type', 'admin')->where('folder', 'sent')->exists());
        $this->assertTrue(MailUserState::where('mail_id', $mail->id)->where('user_type', 'producer')->where('folder', 'inbox')->exists());
        $this->assertSame(1, (int) $mail->thread->fresh()->message_count);
    }

    public function test_reply_creates_a_new_mail_in_the_same_thread(): void
    {
        $threadId = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', [
                'to' => [['type' => 'producer', 'id' => $this->producer->id]],
                'subject' => 'Thread subject',
                'body_html' => '<p>Original</p>',
            ])
            ->json('thread_id');

        $thread = MailThread::findOrFail($threadId);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/threads/'.$thread->id.'/reply', [
                'body_html' => '<p>Reply</p>',
            ])
            ->assertOk();

        $this->assertSame(2, Mail::where('thread_id', $thread->id)->count());
        $this->assertSame(2, (int) $thread->fresh()->message_count);
        $this->assertSame('Re: Thread subject', Mail::where('thread_id', $thread->id)->orderByDesc('id')->first()->subject);
    }
}
