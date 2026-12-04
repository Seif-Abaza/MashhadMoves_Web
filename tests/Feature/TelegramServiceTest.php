<?php

namespace Tests\Feature;

use App\Services\Telegram\Drivers\ApiDriver;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramManager;
use App\Services\Telegram\TelegramSettingService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class TelegramServiceTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    private function seedSetting(string $key, string $value): void
    {
        DB::table('tbl_general_setting')->updateOrInsert(['key' => $key], ['value' => $value]);
    }

    public function test_legacy_plain_token_is_returned_as_is(): void
    {
        $this->seedSetting('telegram_bot_token', 'plain-token');
        $this->seedSetting('telegram_token_encrypted', '0');

        $this->assertSame('plain-token', app(TelegramSettingService::class)->token());
    }

    public function test_encrypted_token_is_decrypted_and_never_masked_in_plain_text(): void
    {
        $raw = 'super-secret-token';
        $this->seedSetting('telegram_bot_token', Crypt::encryptString($raw));
        $this->seedSetting('telegram_token_encrypted', '1');
        $service = app(TelegramSettingService::class);

        $this->assertSame($raw, $service->token());
        $this->assertStringNotContainsString($raw, $service->maskedToken());
    }

    public function test_null_driver_sends_nothing_and_returns_true(): void
    {
        Http::preventStrayRequests();

        $this->assertTrue(app(TelegramManager::class)->driver('null')->sendMessage('123', 'hello'));
    }

    public function test_api_driver_posts_to_configured_url_and_returns_true_on_success(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $driver = new ApiDriver('https://api.telegram.org/bot');
        $this->assertTrue($driver->sendMessage('123', '<b>hello</b>'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'https://api.telegram.org/bot/sendMessage'));
    }

    public function test_api_driver_throws_telegram_exception_on_failure(): void
    {
        Http::fake(['*' => Http::response(['ok' => false], 500)]);

        $this->expectException(TelegramException::class);

        (new ApiDriver('https://api.telegram.org/bot'))->sendMessage('123', 'hello');
    }
}
