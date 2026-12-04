<?php

namespace App\Services;

use App\Models\Device_Sync;
use App\Models\DeviceEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Immediate backend-controlled revocation. Revocation is effective on the next
 * request: token_version is bumped and the registry row is marked revoked.
 * Other devices of the same user stay authenticated unless global=true.
 */
final class DeviceRevocationService
{
    public function __construct(
        private readonly SecurityNotificationService $notifications,
        private readonly DeviceEventService $events,
    ) {
    }

    public function revoke(
        User $user,
        Device_Sync $device,
        string $reason = 'revoked_by_user',
        bool $global = false,
        ?Request $request = null,
    ): void {
        DB::transaction(function () use ($user, $device, $reason, $global, $request) {
            $locked = Device_Sync::where('id', $device->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'status' => 0,
                'revoked_at' => now(),
                'revocation_reason' => $reason,
                'token_version' => (int) $locked->token_version + 1,
            ])->save();

            if ($global) {
                Device_Sync::where('user_id', $user->id)
                    ->whereNull('revoked_at')
                    ->update([
                        'status' => 0,
                        'revoked_at' => now(),
                        'revocation_reason' => 'all_devices_logout',
                    ]);

                $user->forceFill([
                    'token_version' => (int) $user->token_version + 1,
                    'security_version' => (int) $user->security_version + 1,
                ])->save();
            }

            $this->events->record($user->id, DeviceEvent::REVOKED, $locked->device_id, [
                'reason' => $reason,
                'global' => $global,
                'device_sync_id' => $locked->id,
            ], $request);
        });

        $this->notifications->send(
            $user,
            $global ? 'all_devices_logout' : 'device_revoked',
            $global ? __('label.all_devices_logout') : __('label.device_revoked_title'),
            $global ? __('label.all_devices_logout_message') : __('label.device_revoked_message', ['name' => $device->device_name]),
            ['in_app', 'push'],
        );
    }
}
