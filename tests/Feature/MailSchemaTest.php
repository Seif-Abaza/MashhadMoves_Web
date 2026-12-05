<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\MailLabel;
use App\Models\MailLabelAssignment;
use App\Models\MailRecipient;
use App\Models\MailThread;
use App\Models\MailUserSettings;
use App\Models\MailUserState;
use App\Models\Producer;
use App\Services\MailUserResolver;
use App\Support\MailUser;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailSchemaTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    public function test_mail_tables_exist_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('mail_threads', [
            'id', 'subject', 'created_by_type', 'created_by_id', 'last_message_at', 'message_count',
        ]));
        $this->assertTrue(Schema::hasColumns('mails', [
            'id', 'thread_id', 'sender_type', 'sender_id', 'subject', 'body_html', 'body_text',
            'priority', 'status', 'read_receipt_requested',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_recipients', [
            'id', 'mail_id', 'kind', 'recipient_type', 'recipient_id', 'recipient_name', 'read_at',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_user_states', [
            'id', 'user_type', 'user_id', 'mail_id', 'folder', 'unread', 'starred', 'important',
            'snoozed_until', 'trashed_at',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_labels', [
            'id', 'user_type', 'user_id', 'name', 'color', 'sort_order',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_label_assignments', [
            'id', 'label_id', 'mail_id',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_attachments', [
            'id', 'mail_id', 'uuid', 'original_name', 'mime', 'size', 'disk', 'path',
            'owner_type', 'owner_id',
        ]));
        $this->assertTrue(Schema::hasColumns('mail_user_settings', [
            'id', 'user_type', 'user_id', 'signature', 'muted',
        ]));
    }

    public function test_thread_mail_recipient_state_and_attachment_relationships_persist(): void
    {
        $thread = MailThread::create([
            'subject' => 'Hello',
            'created_by_type' => 'admin',
            'created_by_id' => 1,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => 1,
            'subject' => 'Hello',
            'body_html' => '<p>Hello producer</p>',
            'body_text' => 'Hello producer',
            'priority' => 'normal',
            'status' => 'sent',
            'read_receipt_requested' => false,
        ]);

        $mail->recipients()->create([
            'kind' => 'to',
            'recipient_type' => 'producer',
            'recipient_id' => 2,
            'recipient_name' => 'Producer Two',
        ]);
        $mail->states()->create([
            'user_type' => 'producer',
            'user_id' => 2,
            'folder' => 'inbox',
            'unread' => true,
        ]);
        $mail->attachments()->create([
            'uuid' => 'abc-123',
            'original_name' => 'photo.png',
            'mime' => 'image/png',
            'size' => 123,
            'disk' => 'local',
            'path' => 'private/mail_attachments/abc-123.png',
            'owner_type' => 'admin',
            'owner_id' => 1,
        ]);

        $this->assertTrue($thread->mails()->exists());
        $this->assertSame($mail->id, $thread->lastMail->id);
        $this->assertCount(1, $thread->recipients);
        $this->assertCount(1, $thread->attachments);
        $this->assertSame('Producer Two', $mail->recipients()->first()->recipient_name);
        $this->assertTrue($mail->states()->first()->unread);
        $this->assertSame('photo.png', $mail->attachments()->first()->original_name);
    }

    public function test_duplicate_user_state_is_rejected_by_the_unique_index(): void
    {
        $mail = Mail::create([
            'thread_id' => 1,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'subject' => 'Hello',
            'body_html' => '<p>Hi</p>',
            'body_text' => 'Hi',
            'priority' => 'normal',
            'status' => 'sent',
        ]);

        $mail->states()->create(['user_type' => 'producer', 'user_id' => 2, 'folder' => 'inbox']);

        $this->expectException(QueryException::class);

        $mail->states()->create(['user_type' => 'producer', 'user_id' => 2, 'folder' => 'trash']);
    }

    public function test_labels_assignments_and_settings_persist(): void
    {
        $label = MailLabel::create([
            'user_type' => 'admin',
            'user_id' => 1,
            'name' => 'Urgent',
            'color' => '#ff0000',
            'sort_order' => 1,
        ]);
        MailLabelAssignment::create(['label_id' => $label->id, 'mail_id' => 7]);

        MailUserSettings::create([
            'user_type' => 'admin',
            'user_id' => 1,
            'signature' => '<p>Regards</p>',
            'muted' => true,
        ]);

        $this->assertSame('#ff0000', $label->color);
        $this->assertTrue(MailLabelAssignment::where('label_id', $label->id)->where('mail_id', 7)->exists());
        $this->assertTrue((bool) MailUserSettings::where('user_type', 'admin')->where('user_id', 1)->first()->muted);
    }

    public function test_mail_user_value_object_exposes_identity(): void
    {
        $user = new MailUser(MailUser::TYPE_ADMIN, 5);

        $this->assertSame('admin', $user->type());
        $this->assertSame(5, $user->id());
        $this->assertSame('admin', MailUser::TYPE_ADMIN);
        $this->assertSame('producer', MailUser::TYPE_PRODUCER);
        $this->assertSame('user', MailUser::TYPE_USER);
    }

    public function test_mail_user_resolver_uses_the_authenticated_guard(): void
    {
        $admin = new Admin(['id' => 3]);
        $admin->id = 3;
        Auth::guard('admin')->setUser($admin);
        Auth::guard('producer')->logout();

        $resolved = (new MailUserResolver())->resolve();
        $this->assertSame('admin', $resolved->type());
        $this->assertSame(3, $resolved->id());

        Auth::guard('admin')->logout();
        $producer = new Producer(['id' => 9]);
        $producer->id = 9;
        Auth::guard('producer')->setUser($producer);

        $resolved = (new MailUserResolver())->resolve();
        $this->assertSame('producer', $resolved->type());
        $this->assertSame(9, $resolved->id());
    }

    public function test_mail_user_resolver_throws_when_no_guard_is_authenticated(): void
    {
        Auth::guard('admin')->logout();
        Auth::guard('producer')->logout();

        $this->expectException(\RuntimeException::class);

        (new MailUserResolver())->resolve();
    }

    public function test_mails_permission_module_is_registered(): void
    {
        $this->assertSame(
            ['can_view', 'can_create', 'can_edit'],
            config('permissions.modules.mails')
        );
        $this->assertSame('mails', config('permissions.route_modules')['admin.mail']);
    }
}
