<?php

namespace App\Http\Middleware;

use App\Models\Device_Sync;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * Verifies a signed device token against the server-side registry.
 * Revocation takes effect on the very next request: a revoked row or a
 * token-version bump fails this guard regardless of token expiry.
 */
class DeviceTokenGuard
{
    public function handle(Request $request, Closure $next)
    {
        $header = $request->header('X-Device-Token');
        if (! is_string($header) || ! str_contains($header, '.')) {
            return response()->json(['status' => 401, 'errors' => 'device_token_missing'], 401);
        }

        [$encoded, $signature] = explode('.', $header, 2);
        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($decoded === false) {
            return response()->json(['status' => 401, 'errors' => 'device_token_invalid'], 401);
        }

        // The issuer signs the raw payload, not its base64url encoding.
        $expected = hash_hmac('sha256', $decoded, (string) config('app.key'));
        if (! hash_equals($expected, $signature)) {
            return response()->json(['status' => 401, 'errors' => 'device_token_invalid'], 401);
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 5) {
            return response()->json(['status' => 401, 'errors' => 'device_token_invalid'], 401);
        }

        [$userId, $deviceId, $deviceVersion, $syncId, $userVersion] = $parts;

        $device = Device_Sync::find((int) $syncId);
        if (! $device
            || (int) $device->user_id !== (int) $userId
            || $device->device_id !== $deviceId
            || (int) $device->token_version !== (int) $deviceVersion
            || $device->revoked_at !== null
            || (int) $device->status !== 1) {
            return response()->json(['status' => 403, 'errors' => 'device_revoked'], 403);
        }

        $user = User::find((int) $userId);
        if (! $user || (int) $user->token_version !== (int) $userVersion || (int) $user->status !== 1) {
            return response()->json(['status' => 403, 'errors' => 'session_revoked'], 403);
        }

        $device->last_seen_at = now();
        $device->saveQuietly();

        $request->attributes->set('device', $device);
        $request->attributes->set('device_user', $user);

        return $next($request);
    }
}
