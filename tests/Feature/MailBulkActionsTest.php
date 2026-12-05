<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailLabel;
use App\Models\MailRecipient;
use App\Models\MailThread;
use App\Models\MailUserSettings;
use App\Models\MailUserState;
use App\Models\Producer;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailBulkActionsTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        $this->admin = Admin::create(['user_name' => 'admin-one', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'status' => 1]);
    }

    private function seedMail(string $subject = 'Hello'): array
    {
        $thread = MailThread::create([
            'subject' => $subject,
            'created_by_type' => 'admin',
            'created_by_id' => $this->admin->id,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => $this->admin->id,
            'subject' => $subject,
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
        $mail->states()->create([
            'user_type' => 'producer',
            'user_id' => $this->producer->id,
            'folder' => 'inbox',
            'unread' => 1,
        ]);
        $mail->states()->create([
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'folder' => 'sent',
            'unread' => 0,
        ]);

        return [$thread, $mail];
    }

    private function producerState(int $mailId): MailUserState
    {
        return MailUserState::where('user_type', 'producer')
            ->where('user_id', $this->producer->id)
            ->where('mail_id', $mailId)
            ->firstOrFail();
    }

    public function test_trash_does_not_touch_other_users_state(): void
    {
        [$thread, $mail] = $this->seedMail();

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'trash'])
            ->assertOk();

        $this->assertSame('trash', $this->producerState($mail->id)->folder);
        $this->assertNotNull($this->producerState($mail->id)->trashed_at);

        $adminState = MailUserState::where('user_type', 'admin')->where('mail_id', $mail->id)->firstOrFail();
        $this->assertSame('sent', $adminState->folder);
    }

    public function test_restore_moves_the_thread_back_to_inbox(): void
    {
        [$thread, $mail] = $this->seedMail();

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'trash'])
            ->assertOk();
        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'restore'])
            ->assertOk();

        $state = $this->producerState($mail->id);
        $this->assertSame('inbox', $state->folder);
        $this->assertNull($state->trashed_at);
    }

    public function test_mark_read_and_unread_only_update_the_caller(): void
    {
        [$thread, $mail] = $this->seedMail();

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'mark_read'])
            ->assertOk();
        $this->assertFalse($this->producerState($mail->id)->unread);
        $this->assertNotNull(MailRecipient::where('mail_id', $mail->id)->first()->read_at);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'mark_unread'])
            ->assertOk();
        $this->assertTrue($this->producerState($mail->id)->unread);
    }

    public function test_star_important_archive_and_spam_actions_update_only_the_caller(): void
    {
        [$thread, $mail] = $this->seedMail();

        foreach (['star' => ['starred', true], 'important' => ['important', true]] as $action => [$column, $value]) {
            $this->actingAs($this->producer, 'producer')
                ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => $action])
                ->assertOk();
            $this->assertSame($value, $this->producerState($mail->id)->{$column});
        }

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'archive'])
            ->assertOk();
        $this->assertSame('archived', $this->producerState($mail->id)->folder);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', ['threads' => [$thread->id], 'action' => 'spam'])
            ->assertOk();
        $this->assertSame('spam', $this->producerState($mail->id)->folder);

        $this->assertSame('sent', MailUserState::where('user_type', 'admin')->where('mail_id', $mail->id)->first()->folder);
    }

    public function test_snooze_hides_the_thread_until_due_and_then_resurfaces_it(): void
    {
        [$thread, $mail] = $this->seedMail();

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', [
                'threads' => [$thread->id],
                'action' => 'snooze',
                'until' => now()->addDay()->toDateTimeString(),
            ])
            ->assertOk();

        $this->assertNotNull($this->producerState($mail->id)->snoozed_until);
        $threads = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?folder=inbox')
            ->json('threads');
        $this->assertCount(0, $threads);

        $this->producerState($mail->id)->forceFill(['snoozed_until' => now()->subMinute()])->save();

        $threads = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads?folder=inbox')
            ->json('threads');
        $this->assertCount(1, $threads);
        $this->assertNull($this->producerState($mail->id)->fresh()->snoozed_until);
    }

    public function test_labels_can_be_added_and_foreign_labels_are_rejected(): void
    {
        [$thread, $mail] = $this->seedMail();
        $ownLabel = MailLabel::create([
            'user_type' => 'producer',
            'user_id' => $this->producer->id,
            'name' => 'Urgent',
            'color' => '#ff0000',
        ]);
        $foreignLabel = MailLabel::create([
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'name' => 'Admin only',
            'color' => '#00ff00',
        ]);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', [
                'threads' => [$thread->id],
                'action' => 'label_add',
                'label_id' => $ownLabel->id,
            ])
            ->assertOk();
        $this->assertDatabaseHas('mail_label_assignments', ['label_id' => $ownLabel->id, 'mail_id' => $mail->id]);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/bulk', [
                'threads' => [$thread->id],
                'action' => 'label_add',
                'label_id' => $foreignLabel->id,
            ])
            ->assertForbidden();
    }

    public function test_label_crud_is_scoped_to_the_owner(): void
    {
        $label = $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/labels', ['name' => 'Follow up', 'color' => '#123456'])
            ->assertOk()
            ->json('label');

        $this->assertSame('Follow up', $label['name']);

        $this->actingAs($this->producer, 'producer')
            ->putJson('/producer/mail/labels/'.$label['id'], ['name' => 'Renamed', 'color' => '#654321'])
            ->assertOk();
        $this->assertDatabaseHas('mail_labels', ['id' => $label['id'], 'name' => 'Renamed']);

        $this->actingAs($this->admin, 'admin')
            ->deleteJson('/admin/mail/labels/'.$label['id'])
            ->assertForbidden();

        $this->actingAs($this->producer, 'producer')
            ->deleteJson('/producer/mail/labels/'.$label['id'])
            ->assertOk();
        $this->assertDatabaseMissing('mail_labels', ['id' => $label['id']]);
    }

    public function test_mail_settings_default_and_update(): void
    {
        $defaults = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/settings')
            ->assertOk()
            ->json('settings');

        $this->assertNull($defaults['signature']);
        $this->assertFalse($defaults['muted']);

        $this->actingAs($this->producer, 'producer')
            ->postJson('/producer/mail/settings', ['signature' => '<p>Regards</p>', 'muted' => true])
            ->assertOk();

        $settings = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/settings')
            ->json('settings');

        $this->assertSame('<p>Regards</p>', $settings['signature']);
        $this->assertTrue($settings['muted']);
    }

    public function test_opening_a_thread_marks_it_read_for_the_viewer(): void
    {
        [$thread, $mail] = $this->seedMail();

        $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/threads/'.$thread->id)
            ->assertOk();

        $this->assertFalse($this->producerState($mail->id)->fresh()->unread);
        $this->assertNotNull(MailRecipient::where('mail_id', $mail->id)->where('recipient_type', 'producer')->first()->read_at);
    }

    public function test_unread_count_endpoint_returns_the_viewers_unread_threads(): void
    {
        $this->seedMail('One');
        $this->seedMail('Two');

        $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/unread-count')
            ->assertOk()
            ->assertJson(['status' => 200, 'unread' => 2]);
    }
}
