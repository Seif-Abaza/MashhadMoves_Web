<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

final class ProducerMessageCreateTest extends TestCase
{
    use CreatesMinimalContentSchema;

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
        ]);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'panel_normal_no_img'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'panel_profile_no_img'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'panel_landscape_no_img'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'panel_portrait_no_img'], ['value' => '']);

        $conversation = Conversation::create([
            'admin_id' => 1,
            'producer_id' => 1,
            'status' => 1,
            'last_message_at' => now(),
        ]);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'body' => 'Existing message',
        ]);

        Auth::guard('producer')->login(Producer::findOrFail(1));
    }

    public function test_producer_inbox_links_to_a_dedicated_add_message_page(): void
    {
        $html = $this->get(route('producer.message.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Add Message', $html);
        $this->assertStringContainsString(route('producer.message.create'), $html);
        $this->assertStringContainsString('data-message-unread', $html);
        $this->assertStringContainsString('id="message-table"', $html);

        $this->assertStringNotContainsString('id="new_message_form"', $html);
        $this->assertStringNotContainsString('start_message', $html);
        $this->assertStringNotContainsString('data-show-template', $html);
        $this->assertStringNotContainsString('fileinput(', $html);
        $this->assertStringNotContainsString('name="body"', $html);
        $this->assertStringNotContainsString('name="files[]"', $html);
        $this->assertStringNotContainsString('data-messaging-files', $html);
        $this->assertStringNotContainsString('<form id="new_message_form"', $html);
        $this->assertStringNotContainsString('id="start_conversation"', $html);
    }

    public function test_producer_create_page_renders_a_message_composer(): void
    {
        $html = $this->get(route('producer.message.create'))->assertOk()->getContent();

        foreach ([
            'Add Message',
            route('producer.message.store'),
            route('producer.message.index'),
            'name="body"',
            'name="files[]"',
            'data-messaging-files',
            'id="file-previews"',
            'fileinput(',
            'start_conversation()',
            'data-show-template',
            route('producer.message.show', '__ID__'),
            'name="_token"',
            'method="POST"',
            'enctype="multipart/form-data"',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        $this->assertStringNotContainsString('id="new_message_form"', $html);
        $this->assertStringNotContainsString('start_message', $html);
    }
}
