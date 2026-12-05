<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailMigrationTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        $this->createLegacySchema();

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'status' => 1,
        ]);
        DB::table('tbl_producer')->insert([
            'id' => 1, 'user_name' => 'owner', 'status' => 1,
        ]);
    }

    private function createLegacySchema(): void
    {
        Schema::create('tbl_conversation', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('subject')->nullable();
            $table->unsignedInteger('admin_id')->default(0);
            $table->unsignedInteger('producer_id')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->unique(['admin_id', 'producer_id']);
        });

        Schema::create('tbl_message', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('conversation_id')->default(0);
            $table->string('sender_type', 16)->nullable();
            $table->unsignedInteger('sender_id')->default(0);
            $table->text('body')->nullable();
            $table->unsignedTinyInteger('is_read')->default(0);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('tbl_message_attachment', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('message_id')->default(0);
            $table->string('uuid')->nullable();
            $table->string('disk', 32)->default('local');
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
            $table->index('message_id');
        });
    }

    private function runMigration(string $file): void
    {
        $migration = require database_path('migrations/'.$file);
        $migration->up();
    }

    public function test_legacy_conversations_become_threads_with_recipients_states_and_attachments(): void
    {
        $now = now();

        $conversationId = DB::table('tbl_conversation')->insertGetId([
            'subject' => 'Legacy thing',
            'admin_id' => 1,
            'producer_id' => 1,
            'last_message_at' => $now,
            'status' => 1,
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now,
        ]);

        $firstId = DB::table('tbl_message')->insertGetId([
            'conversation_id' => $conversationId,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'body' => 'Hello producer',
            'is_read' => 0,
            'created_at' => $now->copy()->subDays(2),
            'updated_at' => $now->copy()->subDays(2),
        ]);

        $secondId = DB::table('tbl_message')->insertGetId([
            'conversation_id' => $conversationId,
            'sender_type' => 'producer',
            'sender_id' => 1,
            'body' => '<p>Hello admin</p>',
            'is_read' => 1,
            'read_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tbl_message_attachment')->insert([
            'message_id' => $firstId,
            'uuid' => 'legacy-uuid',
            'disk' => 'local',
            'path' => 'private/message_attachments/legacy.pdf',
            'original_name' => 'legacy.pdf',
            'mime' => 'application/pdf',
            'size' => 1234,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->runMigration('2026_12_04_200002_migrate_legacy_messages_to_mail.php');

        $this->assertSame(1, DB::table('mail_threads')->count());
        $thread = DB::table('mail_threads')->first();
        $this->assertSame('Legacy thing', $thread->subject);
        $this->assertSame(2, (int) $thread->message_count);
        $this->assertSame('admin', $thread->created_by_type);

        $mails = DB::table('mails')->orderBy('id')->get();
        $this->assertCount(2, $mails);
        $this->assertSame('admin', $mails[0]->sender_type);
        $this->assertSame('producer', $mails[1]->sender_type);
        $this->assertStringContainsString('Hello producer', (string) $mails[0]->body_html);
        $this->assertSame('Hello admin', $mails[1]->body_text);

        $this->assertDatabaseHas('mail_recipients', [
            'mail_id' => $mails[0]->id,
            'kind' => 'to',
            'recipient_type' => 'producer',
            'recipient_id' => 1,
        ]);
        $this->assertDatabaseHas('mail_recipients', [
            'mail_id' => $mails[1]->id,
            'recipient_type' => 'admin',
            'recipient_id' => 1,
        ]);

        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'admin', 'user_id' => 1, 'mail_id' => $mails[0]->id,
            'folder' => 'sent', 'unread' => 0,
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'producer', 'user_id' => 1, 'mail_id' => $mails[0]->id,
            'folder' => 'inbox', 'unread' => 1,
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'producer', 'user_id' => 1, 'mail_id' => $mails[1]->id,
            'folder' => 'sent', 'unread' => 0,
        ]);
        $this->assertDatabaseHas('mail_user_states', [
            'user_type' => 'admin', 'user_id' => 1, 'mail_id' => $mails[1]->id,
            'folder' => 'inbox', 'unread' => 0,
        ]);

        $this->assertDatabaseHas('mail_attachments', [
            'mail_id' => $mails[0]->id,
            'original_name' => 'legacy.pdf',
            'path' => 'private/message_attachments/legacy.pdf',
            'owner_type' => 'admin',
            'owner_id' => 1,
        ]);
    }

    public function test_missing_legacy_subject_uses_the_first_message_excerpt(): void
    {
        $now = now();
        $conversationId = DB::table('tbl_conversation')->insertGetId([
            'subject' => null,
            'admin_id' => 1,
            'producer_id' => 1,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('tbl_message')->insert([
            'conversation_id' => $conversationId,
            'sender_type' => 'producer',
            'sender_id' => 1,
            'body' => 'A very long opening line that should become the mailbox subject',
            'is_read' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->runMigration('2026_12_04_200002_migrate_legacy_messages_to_mail.php');

        $thread = DB::table('mail_threads')->first();
        $this->assertStringStartsWith('A very long opening line', (string) $thread->subject);
        $this->assertSame('producer', $thread->created_by_type);
    }

    public function test_drop_migration_removes_the_legacy_tables(): void
    {
        $this->assertTrue(Schema::hasTable('tbl_conversation'));
        $this->assertTrue(Schema::hasTable('tbl_message'));
        $this->assertTrue(Schema::hasTable('tbl_message_attachment'));

        $this->runMigration('2026_12_04_200003_drop_legacy_messaging_tables.php');

        $this->assertFalse(Schema::hasTable('tbl_conversation'));
        $this->assertFalse(Schema::hasTable('tbl_message'));
        $this->assertFalse(Schema::hasTable('tbl_message_attachment'));
    }
}
