<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessagingViewTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private const ASSETS = [
        'assets/plugins/chatty/chatModule.js',
        'assets/plugins/chatty/chat-style.css',
        'assets/plugins/fileinput/fileinput.min.js',
        'assets/plugins/fileinput/fileinput.css',
        'assets/js/velocity-shim.js',
        'assets/js/messaging.js',
    ];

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
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '1743894073']);

        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
        Message::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'producer',
            'sender_id' => 1,
            'body' => '<script>alert(1)</script>',
            'is_read' => 0,
        ]);

        $this->actingAs(Admin::findOrFail(1), 'admin');
    }

    public function test_layouts_load_messaging_plugin_assets(): void
    {
        $layouts = [
            'resources/views/admin/layout/page-app.blade.php',
            'resources/views/producer/layout/page-app.blade.php',
        ];

        foreach ($layouts as $layout) {
            $html = (string) file_get_contents(base_path($layout));

            foreach (self::ASSETS as $asset) {
                $this->assertStringContainsString($asset, $html, "{$layout} must load {$asset}");
            }

            $echoPosition = strpos($html, 'window.Echo = new Echo');
            $messagingPosition = strpos($html, 'assets/js/messaging.js');

            $this->assertNotFalse($echoPosition, "{$layout} must initialise Echo");
            $this->assertNotFalse($messagingPosition, "{$layout} must load messaging.js");
            $this->assertGreaterThan($echoPosition, $messagingPosition, 'messaging.js must load after Echo');
        }
    }

    public function test_plugin_asset_files_and_sound_exist(): void
    {
        $files = array_merge(self::ASSETS, ['assets/sound/message.mp3']);

        foreach ($files as $file) {
            $this->assertFileExists(public_path($file), "Missing public/{$file}");
        }
    }

    public function test_messaging_js_contains_realtime_and_audio_hooks(): void
    {
        $path = public_path('assets/js/messaging.js');
        $this->assertFileExists($path);

        $js = (string) file_get_contents($path);

        foreach (['MessageSent', 'MessageRead', 'MessagingPolling', 'message.mp3', 'textContent'] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
    }

    public function test_admin_thread_view_renders_chatty_composer_and_escaped_body(): void
    {
        $conversation = Conversation::firstOrFail();
        $html = $this->get(route('admin.message.show', $conversation))->assertOk()->getContent();

        foreach (['id="message-app"', 'data-portal="admin"', 'id="chat-context"', 'id="file-previews"',
            'Chat.start', 'fileinput(', 'MessagingApp.init', route('admin.message.reply', $conversation)] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_producer_thread_view_renders_chatty_composer_and_escaped_body(): void
    {
        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $conversation = Conversation::firstOrFail();
        $html = $this->get(route('producer.message.show', $conversation))->assertOk()->getContent();

        foreach (['id="message-app"', 'data-portal="producer"', 'id="chat-context"', 'id="file-previews"',
            'Chat.start', 'fileinput(', 'MessagingApp.init', route('producer.message.store')] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_message_body_is_escaped_in_thread_view(): void
    {
        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $html = $this->get(route('producer.message.show', Conversation::firstOrFail()))
            ->assertOk()->getContent();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }
}
