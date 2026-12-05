<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Mail;
use App\Models\MailAttachment;
use App\Models\MailThread;
use App\Models\MailUserState;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailPurgeTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;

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
    }

    private function seedMail(?array $stateUsers = null): array
    {
        $thread = MailThread::create([
            'subject' => 'Purge me',
            'created_by_type' => 'admin',
            'created_by_id' => $this->admin->id,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = $thread->mails()->create([
            'sender_type' => 'admin',
            'sender_id' => $this->admin->id,
            'subject' => 'Purge me',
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

        Storage::disk('local')->put('private/mail_attachments/purge.pdf', '%PDF purge');

        $mail->attachments()->create([
            'uuid' => 'purge-attachment-'.$mail->id,
            'original_name' => 'purge.pdf',
            'mime' => 'application/pdf',
            'size' => 9,
            'disk' => 'local',
            'path' => 'private/mail_attachments/purge.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);

        $stateUsers = $stateUsers ?? [['admin', $this->admin->id, 'sent'], ['producer', $this->producer->id, 'inbox']];

        foreach ($stateUsers as [$type, $id, $folder]) {
            MailUserState::create([
                'user_type' => $type,
                'user_id' => $id,
                'mail_id' => $mail->id,
                'folder' => $folder,
                'unread' => 0,
            ]);
        }

        return [$thread, $mail];
    }

    public function test_purge_deletes_only_trashed_states_older_than_thirty_days(): void
    {
        [, $oldMail] = $this->seedMail([['producer', $this->producer->id, 'trash']]);
        [, $freshMail] = $this->seedMail([['producer', $this->producer->id, 'trash']]);

        MailUserState::where('mail_id', $oldMail->id)->update(['trashed_at' => now()->subDays(31)]);
        MailUserState::where('mail_id', $freshMail->id)->update(['trashed_at' => now()->subDays(3)]);

        $this->artisan('mail:purge-trash')->assertExitCode(0);

        $this->assertDatabaseMissing('mail_user_states', ['mail_id' => $oldMail->id]);
        $this->assertDatabaseHas('mail_user_states', ['mail_id' => $freshMail->id]);
    }

    public function test_purge_deletes_only_trashed_states_and_keeps_shared_mails(): void
    {
        [, $mail] = $this->seedMail();

        MailUserState::where('mail_id', $mail->id)
            ->where('user_type', 'producer')
            ->update(['folder' => 'trash', 'trashed_at' => now()->subDays(31)]);

        $this->artisan('mail:purge-trash')->assertExitCode(0);

        $this->assertDatabaseMissing('mail_user_states', [
            'mail_id' => $mail->id,
            'user_type' => 'producer',
            'user_id' => $this->producer->id,
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'mail_id' => $mail->id,
            'user_type' => 'admin',
            'user_id' => $this->admin->id,
            'folder' => 'sent',
        ]);
        $this->assertDatabaseHas('mails', ['id' => $mail->id]);
        $this->assertTrue(Storage::disk('local')->exists('private/mail_attachments/purge.pdf'));
    }

    public function test_mail_is_hard_deleted_when_its_last_state_is_purged(): void
    {
        [$thread, $mail] = $this->seedMail([['producer', $this->producer->id, 'trash']]);

        MailUserState::where('mail_id', $mail->id)->update(['trashed_at' => now()->subDays(40)]);

        $this->artisan('mail:purge-trash')->assertExitCode(0);

        $this->assertDatabaseMissing('mail_user_states', ['mail_id' => $mail->id]);
        $this->assertDatabaseMissing('mail_recipients', ['mail_id' => $mail->id]);
        $this->assertDatabaseMissing('mail_attachments', ['mail_id' => $mail->id]);
        $this->assertDatabaseMissing('mails', ['id' => $mail->id]);
        $this->assertDatabaseMissing('mail_threads', ['id' => $thread->id]);
        $this->assertFalse(Storage::disk('local')->exists('private/mail_attachments/purge.pdf'));
    }

    public function test_orphan_attachments_and_old_zip_files_are_purged(): void
    {
        Storage::disk('local')->put('private/mail_attachments/orphan.pdf', '%PDF orphan');

        $orphan = MailAttachment::create([
            'uuid' => 'orphan-one',
            'original_name' => 'orphan.pdf',
            'mime' => 'application/pdf',
            'size' => 8,
            'disk' => 'local',
            'path' => 'private/mail_attachments/orphan.pdf',
            'owner_type' => 'admin',
            'owner_id' => $this->admin->id,
        ]);
        $orphan->forceFill(['created_at' => now()->subDays(2)])->save();

        Storage::disk('local')->put('private/mail_zips/1/old.zip', 'zip');

        $this->artisan('mail:purge-orphans')->assertExitCode(0);

        $this->assertDatabaseMissing('mail_attachments', ['id' => $orphan->id]);
        $this->assertFalse(Storage::disk('local')->exists('private/mail_attachments/orphan.pdf'));
    }
}
