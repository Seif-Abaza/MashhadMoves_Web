<?php

namespace App\Services;

use App\Models\DeviceEvent;
use Illuminate\Http\Request;

/** Central audit trail for every device identity / pairing transition. */
final class DeviceEventService
{
    public function record(
        int $userId,
        string $eventType,
        ?string $deviceId = null,
        array $context = [],
        ?Request $request = null,
    ): DeviceEvent {
        return DeviceEvent::create([
            'user_id' => $userId,
            'device_id' => $deviceId,
            'event_type' => $eventType,
            'ip' => $request?->ip(),
            'context' => $context === [] ? null : $context,
        ]);
    }
}
