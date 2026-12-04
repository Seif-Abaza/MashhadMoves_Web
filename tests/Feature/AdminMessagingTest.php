<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Producer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class AdminMessagingTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
        });

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'role_id' => 0, 'status' => 1,
        ]);
        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'full_name' => 'Owner', 'email' => 'owner@example.com', 'status' => 1],
        ]);

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);

        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    public function test_admin_can_open_inbox_new_thread_and_conversation(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $this->get(route('admin.message.index'))->assertOk();
        $this->get(route('admin.message.create'))->assertOk();
        $this->get(route('admin.message.show', $conversation))->assertOk();
    }

    public function test_admin_reply_creates_an_admin_message(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $response = $this->post(route('admin.message.reply', $conversation), [
            'body' => 'Welcome aboard',
        ]);

        $response->assertRedirect();
        $this->assertSame(1, Message::where('conversation_id', $conversation->id)
            ->where('sender_type', 'admin')->count());
    }

    public function test_starting_a_thread_with_an_existing_producer_reuses_it(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $this->post(route('admin.message.store'), [
            'producer_id' => 1,
            'body' => 'Second message',
        ])->assertRedirect();

        $this->assertSame(1, Conversation::where('admin_id', 1)->where('producer_id', 1)->count());
        $this->assertSame('Second message', $conversation->messages()->latest()->first()->body);
    }

    public function test_poll_returns_only_messages_after_the_given_id(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
        $old = Message::create([
            'conversation_id' => $conversation->id, 'sender_type' => 'admin',
            'sender_id' => 1, 'body' => 'Old',
        ]);
        $new = Message::create([
            'conversation_id' => $conversation->id, 'sender_type' => 'producer',
            'sender_id' => 1, 'body' => 'New',
        ]);

        $response = $this->get(route('admin.message.poll', $conversation).'?after_id='.$old->id);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([$new->id], array_column($response->json('messages'), 'id'));
    }

    public function test_unread_count_endpoint_returns_an_integer(): void
    {
        $this->get(route('admin.message.unreadCount'))
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonStructure(['unread']);
    }

    public function test_attachment_download_requires_a_valid_signature(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
        $message = Message::create([
            'conversation_id' => $conversation->id, 'sender_type' => 'producer',
            'sender_id' => 1, 'body' => 'file',
        ]);
        $attachment = MessageAttachment::create([
            'message_id' => $message->id, 'uuid' => 'u-1', 'disk' => 'local',
            'path' => 'private/message-attachments/u-1.png', 'original_name' => 'photo.png',
            'mime' => 'image/png', 'size' => 10,
        ]);

        $this->get(route('admin.message.attachment.download', $attachment))->assertForbidden();
    }

    public function test_disguised_php_upload_is_rejected(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $this->post(route('admin.message.reply', $conversation), [
            'body' => 'see file',
            'files' => [UploadedFile::fake()->create('evil.png', 1, 'application/x-php')],
        ])->assertSessionHasErrors('files.0');
    }
}
