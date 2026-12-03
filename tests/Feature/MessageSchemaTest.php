<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Producer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessageSchemaTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    public function test_message_tables_exist_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('tbl_conversation', [
            'id', 'subject', 'admin_id', 'producer_id', 'last_message_at', 'status',
        ]));
        $this->assertTrue(Schema::hasColumns('tbl_message', [
            'id', 'conversation_id', 'sender_type', 'sender_id', 'body', 'is_read', 'read_at',
        ]));
        $this->assertTrue(Schema::hasColumns('tbl_message_attachment', [
            'id', 'message_id', 'uuid', 'disk', 'path', 'original_name', 'mime', 'size',
        ]));
    }

    public function test_one_conversation_per_admin_producer_pair_is_enforced(): void
    {
        Conversation::create(['admin_id' => 1, 'producer_id' => 2, 'status' => 1]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        Conversation::create(['admin_id' => 1, 'producer_id' => 2, 'status' => 1]);
    }

    public function test_conversation_has_messages_and_attachments_relationship(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 3, 'status' => 1]);
        $message = $conversation->messages()->create([
            'sender_type' => 'admin',
            'sender_id' => 1,
            'body' => 'Hello producer',
            'is_read' => false,
        ]);
        $message->attachments()->create([
            'uuid' => 'abc-123',
            'disk' => 'local',
            'path' => 'private/message-attachments/abc-123.png',
            'original_name' => 'photo.png',
            'mime' => 'image/png',
            'size' => 123,
        ]);

        $this->assertSame($message->id, $conversation->messages()->first()->id);
        $this->assertSame('abc-123', $conversation->attachments()->first()->uuid);
        $this->assertTrue($message->is_read === false);
    }

    public function test_broadcast_channel_authorization_scopes_producers(): void
    {
        config()->set('broadcasting.default', 'reverb');
        Broadcast::purge();
        require base_path('routes/channels.php');

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'panel_normal_no_img'], ['value' => '']);

        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'status' => 1],
            ['id' => 2, 'user_name' => 'foreign', 'status' => 1],
        ]);
        Conversation::create(['id' => 1, 'admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $foreign = Producer::findOrFail(2);
        $this->actingAs($foreign, 'producer')
            ->post('/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => 'private-conversation.1',
            ])
            ->assertForbidden();

        $owner = Producer::findOrFail(1);
        $this->actingAs($owner, 'producer')
            ->post('/broadcasting/auth', [
                'socket_id' => '123.456',
                'channel_name' => 'private-conversation.1',
            ])
            ->assertOk();
    }

    public function test_attachment_signed_urls_use_the_requested_portal_prefix(): void
    {
        Route::get('admin/message/attachment/{attachment}/download', fn () => 'ok')
            ->name('admin.message.attachment.download');
        Route::get('producer/message/attachment/{attachment}/download', fn () => 'ok')
            ->name('producer.message.attachment.download');
        Route::getRoutes()->refreshNameLookups();

        $this->assertNotNull(Route::getRoutes()->getByName('admin.message.attachment.download'));

        $attachment = new MessageAttachment(['id' => 9]);

        $adminUrl = $attachment->downloadUrl('admin');
        $producerUrl = $attachment->downloadUrl('producer');

        $this->assertStringContainsString('/admin/message/attachment/', $adminUrl);
        $this->assertStringContainsString('signature=', $adminUrl);
        $this->assertStringContainsString('/producer/message/attachment/', $producerUrl);
        $this->assertStringContainsString('signature=', $producerUrl);
    }
}
