<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Producer;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

final class MessagingBroadcastFailureTest extends TestCase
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

        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    private function conversation(): Conversation
    {
        return Conversation::firstOrCreate(
            ['admin_id' => 1, 'producer_id' => 1],
            ['status' => 1, 'last_message_at' => now()]
        );
    }

    private function failBroadcasts(): void
    {
        Bus::fake();
        Mail::fake();
        Log::spy();
        Broadcast::shouldReceive('event')->once()->andThrow(new BroadcastException('Reverb down'));
    }

    public function test_admin_reply_is_saved_when_reverb_is_down(): void
    {
        $conversation = $this->conversation();
        $this->failBroadcasts();

        $this->post(route('admin.message.reply', $conversation), [
            'body' => 'Hello with Reverb down',
        ])->assertRedirect();

        $this->assertSame(1, Message::where('conversation_id', $conversation->id)->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_admin_new_thread_is_saved_when_reverb_is_down(): void
    {
        $this->failBroadcasts();

        $this->post(route('admin.message.store'), [
            'producer_id' => 1,
            'body' => 'New thread with Reverb down',
        ])->assertRedirect();

        $this->assertSame(1, Message::where('sender_type', 'admin')->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_producer_message_is_saved_when_reverb_is_down(): void
    {
        $this->failBroadcasts();
        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $this->post(route('producer.message.store'), [
            'body' => 'Producer message with Reverb down',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(1, Message::where('sender_type', 'producer')->count());
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_admin_mark_read_completes_when_reverb_is_down(): void
    {
        $conversation = $this->conversation();
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'producer',
            'sender_id' => 1,
            'body' => 'Unread from producer',
            'is_read' => 0,
        ]);
        $this->failBroadcasts();

        $this->post(route('admin.message.markRead', $conversation))
            ->assertOk()
            ->assertJsonPath('status', 200);

        $this->assertSame(1, (int) $message->fresh()->is_read);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_producer_mark_read_completes_when_reverb_is_down(): void
    {
        $conversation = $this->conversation();
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'body' => 'Unread from admin',
            'is_read' => 0,
        ]);
        $this->failBroadcasts();
        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $this->post(route('producer.message.markRead', $conversation))
            ->assertOk()
            ->assertJsonPath('status', 200);

        $this->assertSame(1, (int) $message->fresh()->is_read);
        Log::shouldHaveReceived('warning')->once();
    }
}
