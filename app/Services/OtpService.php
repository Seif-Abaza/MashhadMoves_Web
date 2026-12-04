<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserOtp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Server-side OTP lifecycle: issue, verify, consume and resend gating. */
final class OtpService
{
    public function begin(User $user, string $identifier, string $channel): UserOtp
    {
        return DB::transaction(function () use ($user, $identifier, $channel) {
            UserOtp::where('user_id', $user->id)->whereNull('consumed_at')->delete();

            $length = (int) config('otp.length', 6);
            $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

            $otp = UserOtp::create([
                'user_id' => $user->id,
                'identifier' => $identifier,
                'code_hash' => hash('sha256', $code),
                'channel' => $channel,
                'session' => bin2hex(random_bytes(32)),
                'attempts' => 0,
                'expires_at' => now()->addSeconds((int) config('otp.ttl_seconds', 300)),
            ]);

            // Transient, in-memory only: needed by the gateway in this request
            // and never persisted or returned to the client.
            $otp->setAttribute('plain_code', $code);

            return $otp;
        });
    }

    public function verify(string $session, string $code): array
    {
        $otp = UserOtp::where('session', $session)->first();
        if (! $otp) {
            return ['ok' => false, 'reason' => 'invalid_session'];
        }
        if ($otp->consumed_at !== null) {
            return ['ok' => false, 'reason' => 'already_used'];
        }
        if ($otp->isExpired()) {
            return ['ok' => false, 'reason' => 'expired'];
        }
        if ((int) $otp->attempts >= (int) config('otp.max_attempts', 5)) {
            return ['ok' => false, 'reason' => 'too_many_attempts'];
        }

        if (! hash_equals($otp->code_hash, hash('sha256', $code))) {
            $otp->increment('attempts');
            return ['ok' => false, 'reason' => 'invalid_code'];
        }

        $otp->forceFill(['consumed_at' => now()])->save();

        return ['ok' => true, 'otp' => $otp];
    }

    public function canResend(string $session): bool
    {
        $otp = UserOtp::where('session', $session)->first();
        if (! $otp) {
            return false;
        }
        return $otp->created_at->diffInSeconds(now()) >= (int) config('otp.resend_cooldown_seconds', 60);
    }

    public function throttleKey(string $identifier): string
    {
        return 'otp-send:'.hash('sha256', $identifier);
    }

    public function tooManyAttempts(string $identifier): bool
    {
        return RateLimiter::tooManyAttempts($this->throttleKey($identifier), (int) config('otp.rate_limit', 5));
    }

    public function hit(string $identifier): void
    {
        RateLimiter::hit($this->throttleKey($identifier), 60);
    }
}
