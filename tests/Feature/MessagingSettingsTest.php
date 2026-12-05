<?php

namespace Tests\Feature;

use App\Services\OtpGatewayService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessagingSettingsTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    public function test_otp_telegram_uses_decrypted_token(): void
    {
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'telegram_bot_token'],
            ['value' => Crypt::encryptString('super-secret-token')]
        );
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_token_encrypted'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'telegram_api_url'],
            ['value' => 'https://api.telegram.org/bot']
        );

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $result = app(OtpGatewayService::class)->send('telegram', '1743894073', '654321');

        $this->assertSame(['ok' => true], $result);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'super-secret-token/sendMessage'));
    }

    public function test_whatsapp_is_removed_even_when_the_legacy_setting_is_enabled(): void
    {
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_enabled'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'whatsapp_enabled'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'default_otp_channel'], ['value' => 'whatsapp']);

        $gateway = app(OtpGatewayService::class);

        $this->assertSame(['telegram'], $gateway->enabledChannels());
        $this->assertSame('telegram', $gateway->defaultChannel());
        $this->assertSame('telegram', $gateway->resolveChannel('whatsapp'));
        $this->assertSame(['ok' => false, 'error' => 'unsupported_channel'], $gateway->send('whatsapp', '15551234567', '123456'));
    }
}
