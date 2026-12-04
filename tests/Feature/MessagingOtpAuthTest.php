<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserOtp;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\CreatesApplication;
use Tests\Support\CreatesOtpSchema;

final class MessagingOtpAuthTest extends TestCase
{
    use CreatesApplication, CreatesOtpSchema;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOtpSchema();

        $this->user = User::create([
            'user_name' => 'otpuser',
            'full_name' => 'OTP User',
            'email' => 'otp@example.test',
            'mobile_number' => '15551234567',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'type' => 4,
        ]);
    }

    private function apiHeaders(): array
    {
        return ['Api-Token' => env('API_TOKEN')];
    }

    /** Pull the generated code out of the faked gateway payload (never from the API). */
    private function dispatchedCode(): string
    {
        $body = '';
        Http::assertSent(function ($request) use (&$body) {
            if (str_contains($request->url(), '/sendMessage')) {
                $body = (string) $request->body();
                return true;
            }
            return false;
        });
        preg_match('/\b(\d{6})\b/', $body, $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        return $matches[1];
    }

    public function test_public_config_exposes_enabled_channels_and_default(): void
    {
        Http::fake();
        $response = $this->withHeaders($this->apiHeaders())->getJson('/api/messaging/config');

        $response->assertOk()->assertJson([
            'status' => 200,
            'telegram_enabled' => true,
            'whatsapp_enabled' => true,
            'default_otp_channel' => 'telegram',
        ]);
    }

    public function test_login_with_email_dispatches_otp_and_never_returns_the_code(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/login', [
            'login' => 'otp@example.test',
            'password' => 'secret123',
            'otp_channel' => 'telegram',
        ]);

        $response->assertOk()->assertJson(['status' => 200, 'message' => 'otp_sent']);
        $data = $response->json('result');
        $this->assertSame('telegram', $data['channel']);
        $this->assertSame('o***@example.test', $data['masked_destination']);
        $this->assertNotEmpty($data['session']);
        $body = json_encode($response->json());
        $this->assertDoesNotMatchRegularExpression('/\b\d{6}\b/', $body);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && str_contains((string) $request->body(), 'chat_id'));
    }

    public function test_login_with_phone_number_uses_whatsapp_when_selected(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200),
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/login', [
            'login' => '15551234567',
            'password' => 'secret123',
            'otp_channel' => 'whatsapp',
        ]);

        $response->assertOk()->assertJsonPath('result.channel', 'whatsapp');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/12345/messages')
            && str_contains((string) $request->body(), 'otp_verification'));
    }

    public function test_wrong_password_is_rejected_without_dispatching(): void
    {
        Http::fake();

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/login', [
            'login' => 'otp@example.test',
            'password' => 'wrong-password',
        ]);

        $response->assertOk()->assertJson(['status' => 400]);
        Http::assertNothingSent();
        $this->assertDatabaseCount('tbl_user_otp', 0);
    }

    public function test_verify_consumes_otp_and_rejects_replay(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $login = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/login', [
            'login' => 'otp@example.test',
            'password' => 'secret123',
            'otp_channel' => 'telegram',
        ])->assertOk();

        $session = $login->json('result.session');
        $code = $this->dispatchedCode();

        $bad = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/verify', [
            'session' => $session, 'otp' => '000000' === $code ? '111111' : '000000',
        ]);
        $bad->assertOk()->assertJson(['status' => 400, 'message' => 'invalid_code']);

        $good = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/verify', [
            'session' => $session, 'otp' => $code,
            'device_id' => 'test-device-1', 'device_name' => 'Pixel',
            'device_type' => 1, 'device_token' => 'fcm-token',
        ]);
        $good->assertOk()->assertJson(['status' => 200]);
        $this->assertSame($this->user->id, $good->json('result.0.id'));
        $this->assertNotEmpty($good->json('result.0.access_token'));
        $this->assertDatabaseHas('tbl_device_sync', ['user_id' => $this->user->id, 'device_id' => 'test-device-1']);

        $replay = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/verify', [
            'session' => $session, 'otp' => $code,
        ]);
        $replay->assertOk()->assertJson(['status' => 400, 'message' => 'already_used']);
    }

    public function test_resend_requires_cooldown_and_rotates_session(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $login = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/login', [
            'login' => 'otp@example.test', 'password' => 'secret123', 'otp_channel' => 'telegram',
        ])->assertOk();
        $first = $login->json('result.session');

        $cooldown = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/resend', ['session' => $first]);
        $cooldown->assertOk()->assertJson(['status' => 429, 'message' => 'otp_resend_cooldown']);

        DB::table('tbl_user_otp')->where('session', $first)->update([
            'created_at' => now()->subSeconds(120),
        ]);

        $resend = $this->withHeaders($this->apiHeaders())->postJson('/api/messaging/resend', ['session' => $first]);
        $resend->assertOk()->assertJson(['status' => 200, 'message' => 'otp_sent']);
        $this->assertNotSame($first, $resend->json('result.session'));
        $this->assertDatabaseCount('tbl_user_otp', 1);
    }

    public function test_service_hashes_code_and_limits_attempts(): void
    {
        $otp = app(OtpService::class)->begin($this->user, 'otp@example.test', 'telegram');
        $this->assertNotSame('123456', $otp->code_hash);
        $this->assertSame(64, strlen($otp->code_hash));

        for ($i = 0; $i < (int) config('otp.max_attempts'); $i++) {
            app(OtpService::class)->verify($otp->session, '000000');
        }
        $this->assertSame(
            'too_many_attempts',
            app(OtpService::class)->verify($otp->session, (string) $otp->getAttribute('plain_code'))['reason'],
        );
    }
}
