<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class ProducerMessagingTest extends TestCase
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
        Schema::table('tbl_notification', function (Blueprint $table): void {
            $table->unsignedInteger('producer_id')->default(0);
            $table->unsignedTinyInteger('is_read')->default(0);
        });

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'status' => 1,
        ]);
        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'full_name' => 'Owner', 'email' => 'owner@example.com', 'status' => 1],
            ['id' => 2, 'user_name' => 'other', 'full_name' => 'Other', 'email' => 'other@example.com', 'status' => 1],
        ]);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '']);
    }

    public function test_producer_cannot_read_or_download_another_producers_thread(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'body' => 'Private',
        ]);
        $attachment = MessageAttachment::create([
            'message_id' => $message->id,
            'uuid' => 'u-foreign',
            'disk' => 'local',
            'path' => 'private/message-attachments/u-foreign.png',
            'original_name' => 'photo.png',
            'mime' => 'image/png',
            'size' => 10,
        ]);

        Auth::guard('producer')->login(Producer::findOrFail(2));

        $this->get(route('producer.message.show', $conversation))->assertForbidden();
        $this->post(route('producer.message.markRead', $conversation))->assertForbidden();
        $this->get(route('producer.message.poll', $conversation).'?after_id=0')->assertForbidden();
        $this->get(URL::signedRoute('producer.message.attachment.download', ['attachment' => $attachment->id]))
            ->assertForbidden();
    }
}
