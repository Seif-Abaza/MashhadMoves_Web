<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

final class MessagingViewTest extends TestCase
{
    use CreatesApplication;

    private const ASSETS = [
        'assets/plugins/chatty/chatModule.js',
        'assets/plugins/chatty/chat-style.css',
        'assets/plugins/fileinput/fileinput.min.js',
        'assets/plugins/fileinput/fileinput.css',
        'assets/js/velocity-shim.js',
        'assets/js/messaging.js',
    ];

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
}
