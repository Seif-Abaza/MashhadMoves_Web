<?php

namespace App\Services;

use App\Models\Device_Sync;
use App\Models\DeviceEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Validator;

/**
 * Establishes and maintains device identity.
 *
 * Trust model: the server never trusts a hardware identifier by itself. It
 * binds a client-generated installation UUID to a public key (ideally
 * generated in the Android Keystore / iOS Secure Enclave) and to a
 * server-issued device token. The server stores only the key fingerprint;
 * possession of the private key is proven by signed requests (see
 * DeviceTokenGuard) not by submitting the UUID alone.
 */
final class DeviceIdentityService
{
    public function __construct(
        private readonly DeviceLimitService $limits,
        private readonly DeviceEventService $events,
    ) {
    }

    /** @return array{device: Device_Sync, token: string} */
    public function register(User $user, array $input, ?Request $request = null): array
    {
        $validator = Validator::make($input, [
            'device_id' => ['required', 'string', 'min:8', 'max:191'],
            'public_key' => ['nullable', 'string'],
            'platform' => ['nullable', 'string', 'max:32'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'device_name' => ['nullable', 'string', 'max:191'],
            'device_type' => ['nullable', 'integer', 'in:1,2,3,4,5,6'],
            'device_token' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $data = $validator->validated();
        $fingerprint = $this->fingerprint($data['public_key'] ?? null, (bool) config('devices.identity.require_public_key'));

        return DB::transaction(function () use ($user, $data, $fingerprint, $request) {
            $existing = Device_Sync::where('user_id', $user->id)
                ->where('device_id', $data['device_id'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->revoked_at !== null) {
                    abort(403, 'device_revoked');
                }
                $existing->forceFill([
                    'public_key' => $data['public_key'] ?? $existing->public_key,
                    'public_key_fingerprint' => $fingerprint ?? $existing->public_key_fingerprint,
                    'platform' => $data['platform'] ?? $existing->platform,
                    'app_version' => $data['app_version'] ?? $existing->app_version,
                    'last_seen_at' => now(),
                    'status' => 1,
                ])->save();

                $token = $this->issueToken($existing, $user);
                $this->events->record($user->id, DeviceEvent::LINKED, $existing->device_id, [
                    'device_sync_id' => $existing->id,
                    're_registered' => true,
                ], $request);

                return ['device' => $existing->refresh(), 'token' => $token];
            }

            // Atomic limit enforcement inside the transaction (row locks below).
            $this->limits->assertCanRegister($user, (int) ($data['device_type'] ?? 0));

            $device = Device_Sync::create([
                'user_id' => $user->id,
                'device_name' => $data['device_name'] ?? 'Unknown device',
                'device_id' => $data['device_id'],
                'device_type' => (int) ($data['device_type'] ?? 0),
                'device_token' => $data['device_token'] ?? '',
                'public_key' => $data['public_key'] ?? null,
                'public_key_fingerprint' => $fingerprint,
                'key_version' => 1,
                'platform' => $data['platform'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'token_version' => 1,
                'last_seen_at' => now(),
                'kids_mode' => 0,
                'status' => 1,
            ]);

            $token = $this->issueToken($device, $user);
            $this->events->record($user->id, DeviceEvent::LINKED, $device->device_id, [
                'device_sync_id' => $device->id,
                'device_type' => $device->device_type,
                'platform' => $device->platform,
            ], $request);

            return ['device' => $device, 'token' => $token];
        });
    }

    /** Rotate the device keypair; invalidates previously issued device tokens. */
    public function rotateKey(User $user, Device_Sync $device, string $newPublicKey, ?Request $request = null): Device_Sync
    {
        $fingerprint = $this->fingerprint($newPublicKey, true);

        return DB::transaction(function () use ($user, $device, $newPublicKey, $fingerprint, $request) {
            $locked = Device_Sync::where('id', $device->id)->lockForUpdate()->firstOrFail();
            $version = (int) $locked->key_version + 1;

            $locked->forceFill([
                'public_key' => $newPublicKey,
                'public_key_fingerprint' => $fingerprint,
                'key_version' => $version,
                'token_version' => (int) $locked->token_version + 1,
            ])->save();

            $user->forceFill(['token_version' => (int) $user->token_version + 1])->save();

            $this->events->record($user->id, DeviceEvent::KEY_ROTATED, $locked->device_id, [
                'key_version' => $version,
            ], $request);

            return $locked->refresh();
        });
    }

    public function verifyPublicKey(Device_Sync $device, string $publicKey): bool
    {
        $expected = $device->public_key_fingerprint;
        if (! is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, hash('sha256', base64_decode($publicKey, true) ?: ''));
    }

    private function fingerprint(?string $publicKey, bool $required): ?string
    {
        if (! is_string($publicKey) || $publicKey === '') {
            if ($required) {
                throw ValidationException::withMessages([
                    'public_key' => __('validation.required', ['attribute' => 'public_key']),
                ]);
            }
            return null;
        }

        $decoded = base64_decode($publicKey, true);
        if ($decoded === false || strlen($decoded) < (int) config('devices.identity.min_public_key_bytes', 32)) {
            throw ValidationException::withMessages([
                'public_key' => __('validation.min.string', ['attribute' => 'public_key', 'min' => 32]),
            ]);
        }

        return hash('sha256', $decoded);
    }

    private function issueToken(Device_Sync $device, User $user): string
    {
        // HMAC-signed, self-describing device token. Revocation works by
        // bumping token_version in the registry, not by waiting for expiry.
        $payload = implode('|', [
            $device->user_id,
            $device->device_id,
            (int) $device->token_version,
            $device->id,
            (int) $user->token_version,
        ]);

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=')
            .'.'.hash_hmac('sha256', $payload, (string) config('app.key'));
    }
}
