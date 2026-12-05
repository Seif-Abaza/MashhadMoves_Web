<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailRecipient;
use App\Models\MailThread;
use App\Models\MailUserState;
use App\Models\Producer;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail as MailFacade;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailSendTest extends TestCase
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
            $table->string('telegram_id')->nullable();
        });

        $this->admin = Admin::create(['user_name' => 'admin-one', 'full_name' => 'Admin One', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'full_name' => 'Producer One', 'email' => 'producer@example.com', 'status' => 1]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'to' => [['type' => 'producer', 'id' => $this->producer->id]],
            'subject' => 'Hello from admin',
            'body_html' => '<p>Hi producer</p>',
            'priority' => 'normal',
            'read_receipt' => false,
        ], $overrides);
    }

    public function test_admin_can_send_to_a_producer_and_rows_are_created(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', $this->payload([
                'priority' => 'high',
                'read_receipt' => true,
            ]))
            ->assertOk();

        $threadId = $response->json('thread_id');
        $this->assertNotNull($threadId);

        $thread = MailThread::findOrFail($threadId);
        $mail = $thread->mails()->firstOrFail();

        $this->assertSame(1, $thread->message_count);
        $this->assertSame('sent', $mail->status);
        $this->assertSame('high', $mail->priority);
        $this->assertTrue((bool) $mail->read_receipt_requested);
        $this->assertSame('<p>Hi producer</p>', $mail->body_html);

        $this->assertDatabaseHas('mail_recipients', [
            'mail_id' => $mail->id,
            'kind' => 'to',
            'recipient_type' => 'producer',
            'recipient_id' => $this->producer->id,
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'mail_id' => $mail->id,
            'folder' => 'sent',
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'producer',
            'user_id' => $this->producer->id,
            'mail_id' => $mail->id,
            'folder' => 'inbox',
            'unread' => 1,
        ]);
    }

    public function test_producer_can_send_to_an_admin(): void
    {
        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/compose', [
                'to' => [['type' => 'admin', 'id' => $this->admin->id]],
                'subject' => 'Hello admin',
                'body_html' => '<p>Hi admin</p>',
            ])
            ->assertOk();

        $mail = Mail::firstOrFail();
        $this->assertSame('producer', $mail->sender_type);
        $this->assertSame($this->producer->id, $mail->sender_id);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'producer',
            'user_id' => $this->producer->id,
            'folder' => 'sent',
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'folder' => 'inbox',
            'unread' => 1,
        ]);
    }

    public function test_rich_text_body_is_purified_before_storage(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', $this->payload([
                'body_html' => '<script>alert(1)</script><p>Hi</p>',
            ]))
            ->assertOk();

        $mail = Mail::firstOrFail();
        $this->assertStringNotContainsString('<script', (string) $mail->body_html);
        $this->assertStringNotContainsString('alert(1)', (string) $mail->body_html);
        $this->assertSame('Hi', $mail->body_text);
    }

    public function test_send_succeeds_when_broadcast_fails(): void
    {
        Bus::fake();
        MailFacade::fake();
        Log::spy();
        Broadcast::shouldReceive('event')->once()->andThrow(new BroadcastException('Reverb down'));

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', $this->payload())
            ->assertOk();

        $this->assertSame(1, Mail::count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_send_rejects_unknown_recipient(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', $this->payload([
                'to' => [['type' => 'producer', 'id' => 99999]],
            ]))
            ->assertStatus(422);

        $this->assertSame(0, Mail::count());
    }

    public function test_cc_and_bcc_recipients_get_inbox_states(): void
    {
        $otherAdmin = Admin::create(['user_name' => 'admin-two', 'full_name' => 'Admin Two', 'email' => 'admin2@example.com', 'role_id' => 0, 'status' => 1]);

        $this->actingAs($this->admin, 'admin')
            ->postJson('/admin/mail/compose', $this->payload([
                'cc' => [['type' => 'producer', 'id' => $this->producer->id]],
                'bcc' => [['type' => 'admin', 'id' => $otherAdmin->id]],
            ]))
            ->assertOk();

        $mail = Mail::firstOrFail();
        $bcc = MailRecipient::where('mail_id', $mail->id)->where('kind', 'bcc')->firstOrFail();
        $this->assertSame('admin', $bcc->recipient_type);
        $this->assertSame($otherAdmin->id, $bcc->recipient_id);
        $this->assertTrue(MailUserState::where('mail_id', $mail->id)->where('user_type', 'admin')->where('user_id', $otherAdmin->id)->where('unread', 1)->exists());
    }
}
