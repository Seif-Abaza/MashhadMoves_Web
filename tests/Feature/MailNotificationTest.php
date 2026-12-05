<?php

namespace Tests\Feature;

use App\Events\MailReceived;
use App\Jobs\SendAdminMailTelegramAlert;
use App\Jobs\SendProducerMailTelegramAlert;
use App\Mail\NewMailMessage;
use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailThread;
use App\Models\Producer;
use App\Services\MailNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail as MailFacade;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailNotificationTest extends TestCase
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
        $this->producer = Producer::create(['user_name' => 'producer-one', 'full_name' => 'Producer One', 'email' => 'producer@example.com', 'telegram_id' => '555', 'status' => 1]);
    }

    private function seedMail(string $senderType, array $recipients): Mail
    {
        $senderId = $senderType === 'admin' ? $this->admin->id : $this->producer->id;

        $thread = MailThread::create([
            'subject' => 'Notification subject',
            'created_by_type' => $senderType,
            'created_by_id' => $senderId,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'subject' => 'Notification subject',
            'body_html' => '<p>Body text</p>',
            'body_text' => 'Body text',
            'priority' => 'normal',
            'status' => 'sent',
        ]);

        foreach ($recipients as $recipient) {
            $mail->recipients()->create([
                'kind' => 'to',
                'recipient_type' => $recipient['type'],
                'recipient_id' => $recipient['id'],
                'recipient_name' => $recipient['name'] ?? null,
            ]);
        }

        return $mail;
    }

    public function test_producer_to_admin_dispatches_telegram_only_when_chat_id_is_set(): void
    {
        Bus::fake();
        MailFacade::fake();

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '']);
        app(MailNotificationService::class)->notify($this->seedMail('producer', [
            ['type' => 'admin', 'id' => $this->admin->id, 'name' => 'Admin One'],
        ]));
        Bus::assertNotDispatched(SendAdminMailTelegramAlert::class);

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '1743894073']);
        app(MailNotificationService::class)->notify($this->seedMail('producer', [
            ['type' => 'admin', 'id' => $this->admin->id, 'name' => 'Admin One'],
        ]));
        Bus::assertDispatched(SendAdminMailTelegramAlert::class);
        MailFacade::assertNothingQueued();
    }

    public function test_admin_to_producer_dispatches_telegram_and_email_per_contact_details(): void
    {
        Bus::fake();
        MailFacade::fake();

        app(MailNotificationService::class)->notify($this->seedMail('admin', [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ]));

        Bus::assertDispatched(SendProducerMailTelegramAlert::class);
        MailFacade::assertQueued(NewMailMessage::class);

        $this->producer->forceFill(['telegram_id' => null, 'email' => null])->save();
        Bus::fake();
        MailFacade::fake();

        app(MailNotificationService::class)->notify($this->seedMail('admin', [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ]));

        Bus::assertNotDispatched(SendProducerMailTelegramAlert::class);
        MailFacade::assertNothingQueued();
    }

    public function test_same_type_sends_dispatch_no_telegram_or_email(): void
    {
        Bus::fake();
        MailFacade::fake();
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '1743894073']);

        $otherAdmin = Admin::create(['user_name' => 'admin-two', 'full_name' => 'Admin Two', 'email' => 'admin2@example.com', 'role_id' => 0, 'status' => 1]);

        app(MailNotificationService::class)->notify($this->seedMail('admin', [
            ['type' => 'admin', 'id' => $otherAdmin->id, 'name' => 'Admin Two'],
        ]));

        Bus::assertNotDispatched(SendAdminMailTelegramAlert::class);
        Bus::assertNotDispatched(SendProducerMailTelegramAlert::class);
        MailFacade::assertNothingQueued();
    }

    public function test_mail_received_broadcasts_on_the_recipient_private_channels(): void
    {
        $mail = $this->seedMail('admin', [
            ['type' => 'producer', 'id' => $this->producer->id, 'name' => 'Producer One'],
        ]);

        $event = new MailReceived($mail);

        $this->assertSame('private-mail.producer.'.$this->producer->id, $event->broadcastOn()[0]->name);
        $this->assertSame([
            'thread_id', 'mail_id', 'sender_type', 'sender_id', 'sender_name',
            'subject', 'snippet', 'has_attachments', 'sent_at',
        ], array_keys($event->broadcastWith()));
        $this->assertSame('Body text', $event->broadcastWith()['snippet']);
    }
}
