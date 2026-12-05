<?php

namespace Tests\Feature;

use App\Events\MailTyping;
use App\Models\Admin;
use App\Models\MailThread;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailTypingTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;
    private Producer $otherProducer;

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
        $this->otherProducer = Producer::create(['user_name' => 'producer-two', 'full_name' => 'Producer Two', 'email' => 'producer2@example.com', 'status' => 1]);
    }

    private function seedThread(): MailThread
    {
        $thread = MailThread::create([
            'subject' => 'Typing',
            'created_by_type' => 'admin',
            'created_by_id' => $this->admin->id,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => $this->admin->id,
            'subject' => 'Typing',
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

        return $thread;
    }

    public function test_participant_can_broadcast_typing(): void
    {
        $thread = $this->seedThread();

        Broadcast::shouldReceive('event')
            ->once()
            ->with(Mockery::on(fn ($event): bool => $event instanceof MailTyping
                && $event->threadId === $thread->id
                && $event->userType === 'producer'
                && $event->userId === $this->producer->id
                && $event->userName === 'Producer One'));

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/threads/'.$thread->id.'/typing')
            ->assertOk()
            ->assertJson(['status' => 200]);
    }

    public function test_non_participant_cannot_broadcast_typing(): void
    {
        $thread = $this->seedThread();

        $this->actingAs($this->otherProducer, 'producer')
            ->postJson('/producer/mail/threads/'.$thread->id.'/typing')
            ->assertForbidden();
    }

    public function test_typing_event_broadcasts_on_the_private_thread_channel(): void
    {
        $event = new MailTyping(7, 'admin', 3, 'Admin One');

        $this->assertSame('private-mail-thread.7', $event->broadcastOn()[0]->name);
        $this->assertSame([
            'thread_id' => 7,
            'user_type' => 'admin',
            'user_id' => 3,
            'user_name' => 'Admin One',
        ], $event->broadcastWith());
    }
}
