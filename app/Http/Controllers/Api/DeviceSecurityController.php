<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device_Sync;
use App\Models\User;
use App\Services\DeviceIdentityService;
use App\Services\DeviceLimitService;
use App\Services\DeviceRevocationService;
use App\Services\PairingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Authenticated v2 device identity + pairing endpoints. */
final class DeviceSecurityController extends Controller
{
    public function __construct(
        private readonly DeviceIdentityService $identity,
        private readonly DeviceLimitService $limits,
        private readonly DeviceRevocationService $revocation,
        private readonly PairingService $pairing,
    ) {
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        return $user;
    }

    public function register(Request $request): JsonResponse
    {
        $result = $this->identity->register($this->user($request), $request->all(), $request);

        return response()->json([
            'status' => 200,
            'device_id' => $result['device']->device_id,
            'device_token' => $result['token'],
            'key_version' => $result['device']->key_version,
            'usage' => $this->limits->usageFor($this->user($request)),
        ]);
    }

    public function rotateKey(Request $request): JsonResponse
    {
        $validated = $request->validate(['public_key' => ['required', 'string']]);
        $device = $request->attributes->get('device');
        if (! $device instanceof Device_Sync) {
            abort(400, 'device_token_required');
        }

        $updated = $this->identity->rotateKey($this->user($request), $device, $validated['public_key'], $request);

        return response()->json([
            'status' => 200,
            'key_version' => $updated->key_version,
            'token_version' => $updated->token_version,
            'message' => __('label.key_rotated'),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $devices = Device_Sync::where('user_id', $user->id)
            ->orderBy('last_seen_at', 'desc')
            ->get()
            ->map(fn (Device_Sync $d) => [
                'id' => $d->id,
                'device_name' => $d->device_name,
                'device_type' => $d->device_type,
                'platform' => $d->platform,
                'key_version' => $d->key_version,
                'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                'revoked_at' => $d->revoked_at?->toIso8601String(),
                'status' => (int) $d->status,
                'is_current' => $d->device_id === ($request->attributes->get('device')?->device_id ?? null),
            ]);

        return response()->json([
            'status' => 200,
            'result' => $devices,
            'usage' => $this->limits->usageFor($user),
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_sync_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:191'],
        ]);
        $user = $this->user($request);
        $device = Device_Sync::where('id', $validated['device_sync_id'])
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->revocation->revoke($user, $device, $validated['reason'] ?? 'revoked_by_user', false, $request);

        return response()->json(['status' => 200, 'message' => __('label.device_revoked_title')]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->revocation->revoke(
            $user,
            $request->attributes->get('device') ?? new Device_Sync(['user_id' => $user->id]),
            'all_devices_logout',
            true,
            $request,
        );

        $user->tokens()->delete();

        return response()->json(['status' => 200, 'message' => __('label.all_devices_logout')]);
    }

    // ---------------------------------------------------------------- pairing
    public function createPairingChallenge(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 200,
            'result' => $this->pairing->createChallenge($request->all(), $request),
        ]);
    }

    public function pairingStatus(Request $request): JsonResponse
    {
        $validated = $request->validate(['challenge' => ['required', 'string']]);
        return response()->json(['status' => 200, 'result' => $this->pairing->status($validated['challenge'])]);
    }

    public function pairingDescribe(Request $request): JsonResponse
    {
        $validated = $request->validate(['challenge' => ['required', 'string']]);
        return response()->json(['status' => 200, 'result' => $this->pairing->describe($validated['challenge'])]);
    }

    public function pairingLookup(Request $request): JsonResponse
    {
        $validated = $request->validate(['pairing_code' => ['required', 'string']]);
        return response()->json(['status' => 200, 'result' => $this->pairing->lookup($validated['pairing_code'])]);
    }

    public function approveByCode(Request $request): JsonResponse
    {
        $validated = $request->validate(['pairing_code' => ['required', 'string']]);
        $result = $this->pairing->approveByCode($this->user($request), $validated['pairing_code'], $request);
        return response()->json([
            'status' => 200,
            'device_id' => $result['device']->device_id,
            'device_token' => $result['token'],
        ]);
    }

    public function approvePairing(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string'],
            'pairing_code' => ['required', 'string'],
        ]);
        $result = $this->pairing->approve(
            $this->user($request),
            $validated['challenge'],
            $validated['pairing_code'],
            $request,
        );

        return response()->json([
            'status' => 200,
            'device_id' => $result['device']->device_id,
            'device_token' => $result['token'],
        ]);
    }

    public function rejectPairing(Request $request): JsonResponse
    {
        $validated = $request->validate(['challenge' => ['required', 'string']]);
        $this->pairing->reject($this->user($request), $validated['challenge'], $request);
        return response()->json(['status' => 200]);
    }
}
