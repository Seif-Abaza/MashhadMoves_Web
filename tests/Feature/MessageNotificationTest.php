<?php

namespace Tests\Feature;

use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Jobs\SendAdminTelegramAlert;
use App\Jobs\SendProducerTelegramAlert;
use App\Mail\ProducerMessageMail;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Producer;
use App\Services\MessageNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessageNotificationTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('telegram_id')->nullable();
        });

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'status' => 1,
        ]);
        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'full_name' => 'Owner Name', 'email' => 'owner@example.com', 'status' => 1],
        ]);
        Conversation::create(['id' => 1, 'admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
    }

    private function message(string $senderType): Message
    {
        return Message::create([
            'conversation_id' => 1,
            'sender_type' => $senderType,
            'sender_id' => 1,
            'body' => 'Hello there',
            'is_read' => false,
        ]);
    }

    public function test_message_sent_event_broadcasts_on_the_private_conversation_channel(): void
    {
        $event = new MessageSent($this->message('admin'));

        $this->assertSame('private-conversation.1', $event->broadcastOn()->name);
        $this->assertSame([
            'message_id', 'conversation_id', 'sender_type', 'sender_name',
            'body_excerpt', 'attachment_count', 'created_at',
        ], array_keys($event->broadcastWith()));
        $this->assertArrayNotHasKey('email', $event->broadcastWith());
        $this->assertArrayNotHasKey('token', $event->broadcastWith());
    }

    public function test_message_read_event_broadcasts_on_the_same_channel(): void
    {
        $event = new MessageRead($this->message('producer'), 'admin');

        $this->assertSame('private-conversation.1', $event->broadcastOn()->name);
        $this->assertSame('admin', $event->broadcastWith()['reader_type']);
    }

    public function test_admin_message_queues_producer_email_and_no_telegram_job(): void
    {
        Mail::fake();
        Bus::fake();

        app(MessageNotificationService::class)->notify($this->message('admin'));

        Mail::assertQueued(ProducerMessageMail::class);
        Bus::assertNotDispatched(SendAdminTelegramAlert::class);
    }

    public function test_producer_message_dispatches_telegram_job_and_no_email(): void
    {
        Mail::fake();
        Bus::fake();
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'telegram_user_id'], ['value' => '1743894073']
        );

        app(MessageNotificationService::class)->notify($this->message('producer'));

        Bus::assertDispatched(SendAdminTelegramAlert::class);
        Mail::assertNothingQueued();
    }

    public function test_no_email_when_producer_has_no_email(): void
    {
        Mail::fake();
        DB::table('tbl_producer')->where('id', 1)->update(['email' => '']);

        app(MessageNotificationService::class)->notify($this->message('admin'));

        Mail::assertNothingQueued();
    }

    public function test_no_telegram_job_when_admin_chat_id_is_empty(): void
    {
        Bus::fake();

        app(MessageNotificationService::class)->notify($this->message('producer'));

        Bus::assertNotDispatched(SendAdminTelegramAlert::class);
    }

    public function test_admin_message_dispatches_producer_telegram_job_only_when_id_is_saved(): void
    {
        Mail::fake();
        Bus::fake();

        app(MessageNotificationService::class)->notify($this->message('admin'));

        Bus::assertNotDispatched(SendProducerTelegramAlert::class);
        Mail::assertQueued(ProducerMessageMail::class);

        DB::table('tbl_producer')->where('id', 1)->update(['telegram_id' => '1743894073']);

        app(MessageNotificationService::class)->notify($this->message('admin'));

        Bus::assertDispatched(SendProducerTelegramAlert::class);
    }
}
