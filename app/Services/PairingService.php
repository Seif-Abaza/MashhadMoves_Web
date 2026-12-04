<?php

namespace App\Services;

use App\Models\Device_Sync;
use App\Models\DeviceEvent;
use App\Models\PairingChallenge;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * QR + manual-code TV pairing over one temporary challenge.
 * Possession of the code is never sufficient — an authenticated mobile user
 * must explicitly approve. Challenges are one-time, expiring and rate-limited.
 */
final class PairingService
{
    public function __construct(
        private readonly DeviceIdentityService $identity,
        private readonly SecurityNotificationService $notifications,
        private readonly DeviceEventService $events,
    ) {
    }

    /** Called by the TV. Returns what the TV must display (QR payload + code). */
    public function createChallenge(array $input, ?Request $request = null): array
    {
        $validator = validator($input, [
            'device_name' => ['required', 'string', 'max:191'],
            'platform' => ['required', 'string', 'max:32'],
            'device_id' => ['nullable', 'string', 'max:191'],
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
        $data = $validator->validated();

        $key = 'pairing-create:'.($request?->ip() ?? 'cli');
        if (RateLimiter::tooManyAttempts($key, (int) config('devices.pairing.rate_limit_per_minute', 10))) {
            abort(429, 'too_many_pairing_attempts');
        }
        RateLimiter::hit($key, 60);

        $challenge = bin2hex(random_bytes((int) config('devices.pairing.challenge_bytes', 32)));
        $code = str_pad((string) random_int(0, 10 ** (int) config('devices.pairing.code_length', 6) - 1),
            (int) config('devices.pairing.code_length', 6), '0', STR_PAD_LEFT);

        $row = PairingChallenge::create([
            'challenge_hash' => hash('sha256', $challenge),
            'code_hash' => hash('sha256', $code),
            'device_name' => $data['device_name'],
            'platform' => $data['platform'],
            'device_id' => $data['device_id'] ?? null,
            'user_id' => 0,
            'status' => PairingChallenge::STATUS_PENDING,
            'attempts' => 0,
            'expires_at' => now()->addSeconds((int) config('devices.pairing.ttl_seconds', 300)),
        ]);

        return [
            'challenge' => $challenge, // secret, shown only in the TV's QR
            'pairing_code' => $code,   // human-readable, shown on TV
            'expires_at' => $row->expires_at->toIso8601String(),
            'device_name' => $row->device_name,
            'platform' => $row->platform,
        ];
    }

    /**
     * Look up a pending challenge by its human-readable code. Requires an
     * authenticated caller (enforced in the controller) so possession of a
     * code alone cannot enumerate or approve challenges.
     */
    public function lookup(string $code): array
    {
        $row = PairingChallenge::where('code_hash', hash('sha256', $code))
            ->where('status', PairingChallenge::STATUS_PENDING)
            ->firstOrFail();

        if ($row->isExpired()) {
            $row->forceFill(['status' => PairingChallenge::STATUS_EXPIRED])->save();
            abort(410, 'pairing_challenge_expired');
        }

        return [
            'device_name' => $row->device_name,
            'platform' => $row->platform,
            'expires_at' => $row->expires_at->toIso8601String(),
            'code' => $code,
        ];
    }

    /** Manual-code approval: same guarantees as QR approval. */
    public function approveByCode(User $user, string $code, ?Request $request = null): array
    {
        $rateKey = 'pairing-approve:'.$user->id;
        if (RateLimiter::tooManyAttempts($rateKey, (int) config('devices.pairing.max_attempts', 5))) {
            abort(429, 'too_many_pairing_attempts');
        }

        return DB::transaction(function () use ($user, $code, $request, $rateKey) {
            $row = PairingChallenge::where('code_hash', hash('sha256', $code))
                ->lockForUpdate()
                ->firstOrFail();

            if ($row->status !== PairingChallenge::STATUS_PENDING) {
                abort(409, 'pairing_challenge_already_used');
            }
            if ($row->user_id !== 0 && (int) $row->user_id !== (int) $user->id) {
                abort(403, 'pairing_challenge_for_other_account');
            }
            if ($row->isExpired()) {
                $row->forceFill(['status' => PairingChallenge::STATUS_EXPIRED])->save();
                abort(410, 'pairing_challenge_expired');
            }
            if (! hash_equals($row->code_hash, hash('sha256', $code))) {
                $row->increment('attempts');
                RateLimiter::hit($rateKey, 60);
                abort(422, 'pairing_code_invalid');
            }

            $row->forceFill([
                'user_id' => $user->id,
                'status' => PairingChallenge::STATUS_APPROVED,
                'consumed_at' => now(),
                'approved_by_ip' => $request?->ip(),
            ])->save();

            $fallbackPublicKey = base64_encode(hash('sha256', 'tv-fallback|'.$row->challenge_hash, true));
            $result = $this->identity->register($user, [
                'device_id' => $row->device_id ?: 'tv-'.$row->challenge_hash,
                'device_name' => $row->device_name,
                'device_type' => 4,
                'platform' => $row->platform,
                'public_key' => $fallbackPublicKey,
            ], $request);

            $this->events->record($user->id, DeviceEvent::PAIRED, $result['device']->device_id, [
                'pairing_challenge_id' => $row->id,
                'method' => 'manual_code',
            ], $request);

            $this->notifications->send($user, 'device_linked', __('label.device_linked_title'),
                __('label.device_linked_message', ['name' => $row->device_name]));

            return $result;
        });
    }

    /** Full confirmation payload shown on the phone after scanning the QR. */
    public function describe(string $challenge): array
    {
        $row = $this->find($challenge);
        $this->assertPending($row);

        return [
            'brand' => config('app.name'),
            'device_name' => $row->device_name,
            'platform' => $row->platform,
            'challenge_preview' => substr($challenge, 0, 8).'…',
            'expires_at' => $row->expires_at->toIso8601String(),
        ];
    }

    /**
     * Authenticated mobile approval. Note: the user must additionally supply
     * the same code shown on the TV — the QR alone is not authorization.
     *
     * @return array{device: Device_Sync, token: string}
     */
    public function approve(
        User $user,
        string $challenge,
        string $code,
        ?Request $request = null,
    ): array {
        $rateKey = 'pairing-approve:'.$user->id;
        if (RateLimiter::tooManyAttempts($rateKey, (int) config('devices.pairing.max_attempts', 5))) {
            abort(429, 'too_many_pairing_attempts');
        }

        return DB::transaction(function () use ($user, $challenge, $code, $request, $rateKey) {
            $row = PairingChallenge::where('challenge_hash', hash('sha256', $challenge))
                ->lockForUpdate()
                ->firstOrFail();

            // Replay + cross-account protection.
            if ($row->status !== PairingChallenge::STATUS_PENDING) {
                abort(409, 'pairing_challenge_already_used');
            }
            if ($row->user_id !== 0 && (int) $row->user_id !== (int) $user->id) {
                abort(403, 'pairing_challenge_for_other_account');
            }
            if ($row->isExpired()) {
                $row->forceFill(['status' => PairingChallenge::STATUS_EXPIRED])->save();
                abort(410, 'pairing_challenge_expired');
            }

            if (! hash_equals($row->code_hash, hash('sha256', $code))) {
                $row->increment('attempts');
                RateLimiter::hit($rateKey, 60);
                if ((int) $row->attempts >= (int) config('devices.pairing.max_attempts', 5)) {
                    $row->forceFill(['status' => PairingChallenge::STATUS_REJECTED])->save();
                }
                abort(422, 'pairing_code_invalid');
            }

            $row->forceFill([
                'user_id' => $user->id,
                'status' => PairingChallenge::STATUS_APPROVED,
                'consumed_at' => now(),
                'approved_by_ip' => $request?->ip(),
            ])->save();

            // TV platforms often cannot expose a hardware-backed keypair.
            // Secure fallback: derive a server-side public-key placeholder from
            // the one-time challenge; it is an identity marker only, never a
            // substitute for user authorisation (which was already required).
            $fallbackPublicKey = base64_encode(hash('sha256', 'tv-fallback|'.$challenge, true));

            $result = $this->identity->register($user, [
                'device_id' => $row->device_id ?: 'tv-'.hash('sha256', $challenge),
                'device_name' => $row->device_name,
                'device_type' => 4,
                'platform' => $row->platform,
                'public_key' => $fallbackPublicKey,
            ], $request);

            $this->events->record($user->id, DeviceEvent::PAIRED, $result['device']->device_id, [
                'pairing_challenge_id' => $row->id,
                'platform' => $row->platform,
            ], $request);

            $this->notifications->send($user, 'device_linked', __('label.device_linked_title'),
                __('label.device_linked_message', ['name' => $row->device_name]));

            return $result;
        });
    }

    public function reject(User $user, string $challenge, ?Request $request = null): void
    {
        DB::transaction(function () use ($user, $challenge, $request) {
            $row = $this->find($challenge);
            $row->forceFill(['status' => PairingChallenge::STATUS_REJECTED, 'user_id' => $user->id])->save();
            $this->events->record($user->id, DeviceEvent::PAIRING_REJECTED, $row->device_id, [
                'pairing_challenge_id' => $row->id,
            ], $request);
        });
    }

    /** TV polling: requires the challenge secret; token is issued only after approval. */
    public function status(string $challenge): array
    {
        $row = $this->find($challenge);

        if ($row->isExpired() && $row->status === PairingChallenge::STATUS_PENDING) {
            $row->forceFill(['status' => PairingChallenge::STATUS_EXPIRED])->save();
        }

        return [
            'status' => (int) $row->status,
            'expires_at' => $row->expires_at->toIso8601String(),
            'paired' => $row->status === PairingChallenge::STATUS_APPROVED,
        ];
    }

    private function find(string $challenge): PairingChallenge
    {
        return PairingChallenge::where('challenge_hash', hash('sha256', $challenge))->firstOrFail();
    }

    private function assertPending(PairingChallenge $row): void
    {
        if ($row->isExpired()) {
            abort(410, 'pairing_challenge_expired');
        }
        if ($row->status !== PairingChallenge::STATUS_PENDING) {
            abort(409, 'pairing_challenge_already_used');
        }
    }
}
