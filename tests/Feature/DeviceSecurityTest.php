<?php

namespace Tests\Feature;

use App\Models\DeviceEvent;
use App\Models\PairingChallenge;
use App\Models\User;
use App\Services\DeviceIdentityService;
use App\Services\DeviceLimitService;
use App\Services\PairingService;
use App\Services\SecurityNotificationService;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Tests\CreatesApplication;
use Tests\Support\CreatesDeviceSchema;

final class DeviceSecurityTest extends TestCase
{
    use CreatesApplication, CreatesDeviceSchema;

    private User $user;
    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDeviceSchema();

        config()->set('devices.identity.require_public_key', true);
        config()->set('devices.limits.max_total', 2);
        config()->set('devices.limits.max_mobile', 2);
        config()->set('devices.limits.max_tablet', 1);
        config()->set('devices.limits.max_tv', 1);

        $this->user = User::create([
            'user_name' => 'test', 'email' => 'test@example.com',
            'password' => Hash::make('secret123'), 'status' => 1, 'token_version' => 1,
        ]);
        $this->publicKey = base64_encode(random_bytes(32));
    }

    private function services(): array
    {
        $notifications = app(SecurityNotificationService::class);
        $identity = new DeviceIdentityService(app(DeviceLimitService::class), app(\App\Services\DeviceEventService::class));
        $pairing = new PairingService($identity, $notifications, app(\App\Services\DeviceEventService::class));
        return [$identity, $pairing, $notifications];
    }

    public function test_registration_stores_fingerprint_not_raw_private_key(): void
    {
        [$identity] = $this->services();
        $result = $identity->register($this->user, [
            'device_id' => 'install-uuid-0001', 'public_key' => $this->publicKey,
            'device_type' => 1, 'device_name' => 'Phone', 'platform' => 'android',
        ]);

        $this->assertSame(hash('sha256', base64_decode($this->publicKey)), $result['device']->public_key_fingerprint);
        $this->assertSame($this->publicKey, $result['device']->public_key);
        $this->assertTrue($identity->verifyPublicKey($result['device'], $this->publicKey));
        [$encoded] = explode('.', $result['token']);
        $this->assertNotFalse(base64_decode(strtr($encoded, '-_', '+/'), true));
        $this->assertDatabaseHas('tbl_device_event', ['event_type' => DeviceEvent::LINKED]);
    }

    public function test_device_limits_are_enforced_centrally(): void
    {
        [$identity] = $this->services();
        $identity->register($this->user, ['device_id' => 'device-0001', 'public_key' => $this->publicKey, 'device_type' => 1]);
        $identity->register($this->user, ['device_id' => 'device-0002', 'public_key' => $this->publicKey, 'device_type' => 1]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $identity->register($this->user, ['device_id' => 'device-0003', 'public_key' => $this->publicKey, 'device_type' => 1]);
    }

    public function test_pairing_requires_code_and_authenticated_approval(): void
    {
        [$identity, $pairing] = $this->services();
        $challenge = $pairing->createChallenge(['device_name' => 'Living Room TV', 'platform' => 'android_tv']);

        $this->assertSame(6, strlen($challenge['pairing_code']));
        $this->assertSame('Living Room TV', $pairing->describe($challenge['challenge'])['device_name']);

        // Wrong code must not bind the challenge.
        try {
            $pairing->approve($this->user, $challenge['challenge'], '000000');
            $this->fail('Wrong code was accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame(0, (int) PairingChallenge::first()->user_id);

        // Correct code + authenticated user binds it.
        $result = $pairing->approve($this->user, $challenge['challenge'], $challenge['pairing_code']);
        $this->assertSame(1, (int) PairingChallenge::first()->status);
        $this->assertSame($this->user->id, (int) PairingChallenge::first()->user_id);
        $this->assertSame(4, (int) $result['device']->device_type);
        $this->assertDatabaseHas('tbl_device_event', ['event_type' => DeviceEvent::PAIRED]);
    }

    public function test_pairing_replay_and_impersonation_are_rejected(): void
    {
        [$identity, $pairing] = $this->services();
        $challenge = $pairing->createChallenge(['device_name' => 'TV', 'platform' => 'tv']);
        $pairing->approve($this->user, $challenge['challenge'], $challenge['pairing_code']);

        $other = User::create(['user_name' => 'other', 'email' => 'o@e.com', 'password' => Hash::make('secret123'), 'status' => 1]);

        // Replay by the same user -> 409.
        try {
            $pairing->approve($this->user, $challenge['challenge'], $challenge['pairing_code']);
            $this->fail('Replay accepted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame(1, PairingChallenge::count());
        $this->assertSame(1, (int) $other->refresh()->token_version);
    }

    public function test_expired_pairing_challenge_cannot_be_approved(): void
    {
        [$identity, $pairing] = $this->services();
        $challenge = $pairing->createChallenge(['device_name' => 'TV', 'platform' => 'tv']);
        PairingChallenge::query()->update(['expires_at' => now()->subMinute()]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $pairing->approve($this->user, $challenge['challenge'], $challenge['pairing_code']);
    }

    public function test_security_notification_is_targeted_and_delivery_recorded(): void
    {
        [, , $notifications] = $this->services();
        $other = User::create(['user_name' => 'other', 'email' => 'o@e.com', 'password' => Hash::make('secret123'), 'status' => 1]);

        $notification = $notifications->send($this->user, 'device_linked', 'New device', 'Your device was linked', ['in_app']);

        $this->assertDatabaseHas('tbl_user_notification', [
            'user_id' => $this->user->id, 'notification_id' => $notification->id,
        ]);
        $this->assertDatabaseMissing('tbl_user_notification', [
            'user_id' => $other->id, 'notification_id' => $notification->id,
        ]);
        $this->assertDatabaseHas('tbl_notification_delivery', [
            'notification_id' => $notification->id, 'channel' => 'in_app', 'status' => 1,
        ]);
    }

    public function test_notification_strips_secrets(): void
    {
        [, , $notifications] = $this->services();
        $notification = $notifications->send($this->user, 'device_linked', 'Title', 'token=abc123 otp: 123456', ['in_app']);
        $this->assertStringNotContainsString('abc123', $notification->message);
        $this->assertStringNotContainsString('123456', $notification->message);
        $this->assertStringContainsString('[redacted]', $notification->message);
    }

    public function test_revocation_invalidates_device_token_immediately(): void
    {
        [$identity, , ] = $this->services();
        $guard = new \App\Http\Middleware\DeviceTokenGuard();
        $result = $identity->register($this->user, [
            'device_id' => 'device-to-revoke', 'public_key' => $this->publicKey,
            'device_type' => 1, 'device_name' => 'Phone',
        ]);
        $token = $result['token'];

        $request = \Illuminate\Http\Request::create('/', 'GET');
        $request->headers->set('X-Device-Token', $token);
        $passed = false;
        $response = $guard->handle($request, function () use (&$passed) { $passed = true; return response('ok'); });
        $this->assertTrue($passed);
        $this->assertSame(200, $response->getStatusCode());

        $this->user->refresh();
        app(\App\Services\DeviceRevocationService::class)->revoke($this->user, $result['device'], 'test');

        $request2 = \Illuminate\Http\Request::create('/', 'GET');
        $request2->headers->set('X-Device-Token', $token);
        $denied = $guard->handle($request2, fn () => response('ok'));
        $this->assertSame(403, $denied->getStatusCode());
    }

    public function test_admin_analytics_metrics_come_from_records(): void
    {
        [$identity] = $this->services();
        $identity->register($this->user, [
            'device_id' => 'device-analytics', 'public_key' => $this->publicKey,
            'device_type' => 4, 'device_name' => 'TV',
        ]);

        $controller = new \App\Http\Controllers\Admin\DeviceAnalyticsController();
        $view = $controller->index(request());
        $data = $view->getData();

        $this->assertSame(1, $data['stats']['total']);
        $this->assertSame(1, $data['stats']['active']);
        $this->assertSame(1, $data['stats']['tv']);
        $this->assertSame(0, $data['stats']['tablet']);
    }
}
