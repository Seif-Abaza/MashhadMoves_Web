<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\DB;
use App\Services\OtpGatewayService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\CreatesApplication;
use Tests\Support\CreatesOtpSchema;

final class ClientAuthTest extends TestCase
{
    use CreatesApplication, CreatesOtpSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createOtpSchema();
    }

    private function apiHeaders(): array
    {
        return ['Api-Token' => env('API_TOKEN')];
    }

    public function test_email_channel_sends_otp_mail(): void
    {
        Mail::fake();

        $result = app(OtpGatewayService::class)->send('email', 'new@example.test', '123456');

        $this->assertTrue($result['ok']);
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) {
            return $mail->hasTo('new@example.test') && $mail->code === '123456';
        });
    }

    public function test_signup_with_email_flags_account_and_dispatches_email_otp(): void
    {
        Mail::fake();

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'New Client',
            'identifier' => 'newclient@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'device_id' => 'signup-device-1',
        ]);

        $response->assertOk()->assertJson(['status' => 200, 'flow' => 'otp']);
        $this->assertSame('email', $response->json('result.channel'));
        $this->assertNotEmpty($response->json('result.session'));
        $this->assertDatabaseHas('tbl_user', [
            'email' => 'newclient@example.test',
            'verification_required' => 1,
            'status' => 1,
        ]);
        Mail::assertSent(OtpMail::class);
    }

    public function test_signup_with_phone_dispatches_telegram_otp(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true], 200)]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Phone Client',
            'identifier' => '+15551234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'otp_channel' => 'telegram',
        ]);

        $response->assertOk()->assertJsonPath('result.channel', 'telegram');
        $this->assertDatabaseHas('tbl_user', [
            'mobile_number' => '+15551234567',
            'verification_required' => 1,
        ]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage'));
    }

    public function test_duplicate_identifier_is_rejected_without_creating_a_user(): void
    {
        Mail::fake();
        User::create([
            'user_name' => 'existing', 'full_name' => 'Existing',
            'email' => 'taken@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Another',
            'identifier' => 'taken@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertOk()->assertJson(['status' => 400]);
        $this->assertDatabaseCount('tbl_user', 1);
        Mail::assertNothingSent();
    }

    public function test_verified_account_logs_in_directly_without_otp(): void
    {
        Mail::fake();
        Http::fake();
        User::create([
            'user_name' => 'olduser', 'full_name' => 'Old User',
            'email' => 'old@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
            'verification_required' => 0,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'old@example.test',
            'password' => 'secret123',
            'device_id' => 'direct-device',
        ]);

        $response->assertOk()->assertJson(['status' => 200, 'flow' => 'direct']);
        $this->assertNotEmpty($response->json('result.0.access_token'));
        $this->assertDatabaseCount('tbl_user_otp', 0);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_unverified_account_login_returns_otp_session(): void
    {
        Mail::fake();
        User::create([
            'user_name' => 'newuser', 'full_name' => 'New User',
            'email' => 'pending@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
            'verification_required' => 1,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'pending@example.test',
            'password' => 'secret123',
        ]);

        $response->assertOk()->assertJson(['status' => 200, 'flow' => 'otp']);
        $this->assertSame('email', $response->json('result.channel'));
        Mail::assertSent(OtpMail::class);
    }

    public function test_wrong_password_never_dispatches_an_otp(): void
    {
        Mail::fake();
        Http::fake();
        User::create([
            'user_name' => 'pwuser', 'full_name' => 'PW User',
            'email' => 'pw@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'pw@example.test', 'password' => 'wrong-password',
        ]);

        $response->assertOk()->assertJson(['status' => 400]);
        $this->assertDatabaseCount('tbl_user_otp', 0);
        Mail::assertNothingSent();
    }

    public function test_verify_clears_flag_issues_token_and_rejects_replay(): void
    {
        Mail::fake();
        $signup = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Verify Client',
            'identifier' => 'verify@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertOk();
        $session = $signup->json('result.session');

        $capturedCode = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$capturedCode) {
            $capturedCode = $mail->code;
            return true;
        });
        $code = (string) $capturedCode;
        $this->assertNotSame('', $code);

        $verified = $this->withHeaders($this->apiHeaders())->postJson('/api/client/verify', [
            'session' => $session, 'otp' => $code, 'device_id' => 'verify-device',
        ]);
        $verified->assertOk()->assertJson(['status' => 200]);
        $this->assertNotEmpty($verified->json('result.0.access_token'));
        $this->assertDatabaseHas('tbl_user', [
            'email' => 'verify@example.test', 'verification_required' => 0,
        ]);

        $replay = $this->withHeaders($this->apiHeaders())->postJson('/api/client/verify', [
            'session' => $session, 'otp' => $code,
        ]);
        $replay->assertOk()->assertJson(['status' => 400, 'message' => 'already_used']);
    }

    public function test_config_reports_all_channels(): void
    {
        $response = $this->withHeaders($this->apiHeaders())->getJson('/api/client/config');
        $response->assertOk()->assertJson([
            'status' => 200,
            'telegram_enabled' => true,
            'email_enabled' => true,
        ]);
        $response->assertJsonMissingPath('whatsapp_enabled');
    }


    public function test_signup_fails_cleanly_when_email_delivery_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new \Exception('SMTP unavailable'));

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Broken Mail',
            'identifier' => 'brokenmail@example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertOk()->assertJson(['status' => 400, 'message' => 'email_delivery_failed']);
        $this->assertDatabaseMissing('tbl_user', ['email' => 'brokenmail@example.test']);
        $this->assertDatabaseCount('tbl_user_otp', 0);
    }

    public function test_mixed_case_email_signup_can_log_in_with_original_spelling(): void
    {
        Mail::fake();
        $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Mixed Case',
            'identifier' => 'Mixed@Example.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertOk();
        $this->assertDatabaseHas('tbl_user', ['email' => 'mixed@example.test']);

        DB::table('tbl_user')->where('email', 'mixed@example.test')
            ->update(['verification_required' => 0]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'Mixed@Example.test', 'password' => 'secret123',
        ]);
        $response->assertOk()->assertJson(['status' => 200, 'flow' => 'direct']);
    }

    public function test_user_payload_never_contains_sensitive_columns(): void
    {
        Mail::fake();
        User::create([
            'user_name' => 'safeuser', 'full_name' => 'Safe User',
            'email' => 'safe@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
            'remember_token' => 'remember-secret',
            'parent_control_password' => 'parent-secret',
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'safe@example.test', 'password' => 'secret123',
        ])->assertOk();

        $user = $response->json('result.0');
        $this->assertArrayNotHasKey('password', $user);
        $this->assertArrayNotHasKey('remember_token', $user);
        $this->assertArrayNotHasKey('parent_control_password', $user);
    }

    public function test_expired_otp_is_rejected_with_expired_reason(): void
    {
        Mail::fake();
        $signup = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Expired User', 'identifier' => 'expired@example.test',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertOk();
        $session = $signup->json('result.session');
        DB::table('tbl_user_otp')->where('session', $session)
            ->update(['expires_at' => now()->subMinute()]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/verify', [
            'session' => $session, 'otp' => '123456',
        ]);
        $response->assertOk()->assertJson(['status' => 400, 'message' => 'expired']);
    }

    public function test_attempt_limit_is_enforced_through_client_verify(): void
    {
        Mail::fake();
        $signup = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Attempt User', 'identifier' => 'attempts@example.test',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertOk();
        $session = $signup->json('result.session');

        for ($i = 0; $i < (int) config('otp.max_attempts'); $i++) {
            $this->withHeaders($this->apiHeaders())->postJson('/api/client/verify', [
                'session' => $session, 'otp' => '000000',
            ]);
        }
        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/verify', [
            'session' => $session, 'otp' => '123456',
        ]);
        $response->assertOk()->assertJson(['status' => 400, 'message' => 'too_many_attempts']);
    }

    public function test_email_channel_is_rejected_for_phone_identifier(): void
    {
        Http::fake();
        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
            'full_name' => 'Phone Email', 'identifier' => '+15550009999',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
            'otp_channel' => 'email',
        ]);
        $response->assertOk()->assertJson(['status' => 400, 'message' => 'invalid_otp_channel']);
        Http::assertNothingSent();
    }

    public function test_wrong_password_never_returns_a_token(): void
    {
        Mail::fake();
        User::create([
            'user_name' => 'pw2', 'full_name' => 'PW Two',
            'email' => 'pw2@example.test', 'password' => Hash::make('secret123'),
            'mobile_number' => '', 'status' => 1, 'type' => 4,
        ]);

        $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/login', [
            'login' => 'pw2@example.test', 'password' => 'bad-password',
        ])->assertOk();
        $this->assertArrayNotHasKey('access_token', $response->json('result.0') ?? []);
    }


    public function test_email_channel_is_not_advertised_without_smtp_host(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp.host', '');
        config()->set('mail.from.address', 'hello@example.com');

        $this->assertFalse(app(OtpGatewayService::class)->emailEnabled());
    }


    public function test_rapid_signups_are_not_blocked_by_route_level_throttle(): void
    {
        Mail::fake();

        for ($i = 1; $i <= 6; $i++) {
            $response = $this->withHeaders($this->apiHeaders())->postJson('/api/client/signup', [
                'full_name' => 'Throttle User '.$i,
                'identifier' => 'throttle'.$i.'@example.test',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ]);
            $response->assertStatus(200, "attempt {$i} was rate limited by middleware");
        }
    }

}
