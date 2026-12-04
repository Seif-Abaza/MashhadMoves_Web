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
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessagingReviewFixesTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('type')->nullable();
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
            ['id' => 1, 'user_name' => 'owner', 'full_name' => 'Bob</script><script>alert(1)</script>', 'email' => 'owner@example.com', 'status' => 1],
        ]);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '']);

        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
        $message = Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'producer',
            'sender_id' => 1,
            'body' => '<script>alert(1)</script>',
        ]);
        MessageAttachment::create([
            'message_id' => $message->id,
            'uuid' => 'u-evil',
            'disk' => 'local',
            'path' => 'private/message-attachments/u-evil.png',
            'original_name' => 'photo</script><script>alert(2)</script>.png',
            'mime' => 'image/png',
            'size' => 10,
        ]);

        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    private function messagingJs(): string
    {
        return (string) file_get_contents(public_path('assets/js/messaging.js'));
    }

    private function headFile(string $path): string
    {
        return (string) shell_exec('cd '.escapeshellarg(base_path()).' && git show HEAD:'.escapeshellarg($path).' 2>/dev/null');
    }

    public function test_seed_script_cannot_be_broken_out_by_producer_controlled_fields(): void
    {
        $conversation = Conversation::firstOrFail();

        $adminHtml = $this->get(route('admin.message.show', $conversation))->assertOk()->getContent();
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $adminHtml);
        $this->assertStringNotContainsString('</script><script>alert(2)</script>', $adminHtml);
        $this->assertStringContainsString('\\u003C/script\\u003E', $adminHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $adminHtml);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $adminHtml);

        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $producerHtml = $this->get(route('producer.message.show', $conversation))->assertOk()->getContent();
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $producerHtml);
        $this->assertStringNotContainsString('</script><script>alert(2)</script>', $producerHtml);
        $this->assertStringContainsString('\\u003C/script\\u003E', $producerHtml);
    }

    public function test_composer_survives_thread_re_renders(): void
    {
        $js = $this->messagingJs();

        $this->assertStringContainsString('state.composer', $js);
        $this->assertStringContainsString('.clone()', $js);
    }

    public function test_echo_channel_and_polling_fallback_are_configured_correctly(): void
    {
        $html = $this->get(route('admin.message.show', Conversation::firstOrFail()))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-channel="conversation.1"', $html);
        $this->assertStringNotContainsString('data-channel="private-conversation.1"', $html);

        $js = $this->messagingJs();
        $this->assertStringContainsString('echoConnected', $js);
        $this->assertStringContainsString("connection.state === 'connected'", $js);
        $this->assertStringContainsString('!echoConnected()', $js);
    }

    public function test_chatty_rendering_uses_nonblocking_delay_and_aligns_each_bubble(): void
    {
        $js = $this->messagingJs();

        $this->assertStringContainsString('delay: 1', $js);
        $this->assertStringNotContainsString('delay: 0', $js);
        $this->assertStringContainsString('ChatResponseLoaded', $js);
        $this->assertStringContainsString('alignBubbles', $js);
        $this->assertStringContainsString('clearChattyTimers', $js);
    }

    public function test_branch_contains_required_messaging_dependencies(): void
    {
        $tracked = (string) shell_exec('cd '.escapeshellarg(base_path()).' && git ls-tree -r --name-only HEAD');

        foreach ([
            'app/Http/Requests/StoreMessageRequest.php',
            'app/Http/Requests/StoreConversationRequest.php',
        ] as $file) {
            $this->assertStringContainsString($file, $tracked);
        }

        $this->assertStringContainsString('admin.message.reply', $this->headFile('routes/admin.php'));
        $this->assertStringContainsString('producer_type_validation_rule', $this->headFile('app/Helpers/functions.php'));
        $this->assertStringContainsString('Crypt::encryptString', $this->headFile('app/Http/Controllers/Admin/AppSettingController.php'));
        $this->assertStringNotContainsString("// Route::get('video/add", $this->headFile('routes/producer.php'));
    }
}
