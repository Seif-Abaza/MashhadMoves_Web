<?php

namespace App\Services;

use App\Models\Device_Sync;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Centralised, atomic enforcement of device limits. Never trusts the client. */
final class DeviceLimitService
{
    /** Device type codes: 1 mobile, 2 mobile, 3 web, 4 TV, 5 tablet, 6 TV. */
    private const MOBILE = [1, 2];
    private const TABLET = [5];
    private const TV = [4, 6];

    public function limitsFor(User $user): array
    {
        $base = config('devices.limits', []);
        $package = $this->activePackage($user);

        if ($package && config('devices.limits.subscription_override', true)) {
            $base['max_total'] = (int) ($package->no_of_device_sync ?: $base['max_total']);
        }

        return $base;
    }

    public function assertCanRegister(User $user, int $deviceType): void
    {
        $limits = $this->limitsFor($user);

        // Lock the user's device rows so concurrent registrations cannot both pass.
        $devices = Device_Sync::where('user_id', $user->id)
            ->where('status', 1)
            ->whereNull('revoked_at')
            ->lockForUpdate()
            ->get(['device_type']);

        $total = $devices->count();
        $mobile = $devices->whereIn('device_type', self::MOBILE)->count();
        $tablet = $devices->whereIn('device_type', self::TABLET)->count();
        $tv = $devices->whereIn('device_type', self::TV)->count();

        $checks = [
            'total' => [$total, (int) $limits['max_total']],
            'mobile' => [$mobile, (int) $limits['max_mobile']],
            'tablet' => [$tablet, (int) $limits['max_tablet']],
            'tv' => [$tv, (int) $limits['max_tv']],
        ];

        foreach ($checks as $actual => [$count, $limit]) {
            if ($limit > 0 && $count >= $limit) {
                throw ValidationException::withMessages([
                    'device_id' => __('api_msg.your_device_sync_limit_is_over'),
                ]);
            }
        }
    }

    public function usageFor(User $user): array
    {
        $devices = Device_Sync::where('user_id', $user->id)
            ->where('status', 1)
            ->whereNull('revoked_at')
            ->get(['device_type']);

        return [
            'total' => $devices->count(),
            'mobile' => $devices->whereIn('device_type', self::MOBILE)->count(),
            'tablet' => $devices->whereIn('device_type', self::TABLET)->count(),
            'tv' => $devices->whereIn('device_type', self::TV)->count(),
            'limits' => $this->limitsFor($user),
        ];
    }

    private function activePackage(User $user): ?object
    {
        $transaction = DB::table('tbl_transaction')
            ->where('user_id', $user->id)
            ->where('status', 1)
            ->where('transaction_status', 2)
            ->orderBy('id')
            ->first();

        if (! $transaction) {
            return null;
        }

        return DB::table('tbl_package')->where('id', $transaction->package_id)->first();
    }
}
