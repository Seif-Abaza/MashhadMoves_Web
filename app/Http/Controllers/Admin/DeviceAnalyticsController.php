<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeviceEvent;
use App\Models\Device_Sync;
use App\Models\PairingChallenge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Device analytics backed exclusively by real registry/audit records. */
final class DeviceAnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        $query = Device_Sync::query()->with('user');

        if ($request->filled('device_type')) {
            $query->where('device_type', (int) $request->query('device_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (int) $request->query('status'));
        }
        if ($request->filled('platform')) {
            $query->where('platform', $request->query('platform'));
        }
        if ($request->filled('q')) {
            $search = '%'.$request->query('q').'%';
            $query->where(fn ($q) => $q->where('device_name', 'LIKE', $search)
                ->orWhere('device_id', 'LIKE', $search));
        }

        $devices = $query->orderBy('last_seen_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        $now = now();
        $inactiveDays = (int) config('devices.identity.inactive_after_days', 30);
        $activeHours = (int) config('devices.identity.active_within_hours', 24);

        $stats = [
            'total' => Device_Sync::count(),
            'active' => Device_Sync::where('status', 1)->whereNull('revoked_at')->count(),
            'mobile' => Device_Sync::whereIn('device_type', [1, 2])->count(),
            'tablet' => Device_Sync::where('device_type', 5)->count(),
            'tv' => Device_Sync::whereIn('device_type', [4, 6])->count(),
            'active_24h' => Device_Sync::where('last_seen_at', '>=', $now->copy()->subHours($activeHours))->count(),
            'inactive_30d' => Device_Sync::where(function ($q) use ($now, $inactiveDays) {
                $q->where('last_seen_at', '<=', $now->copy()->subDays($inactiveDays))
                    ->orWhereNull('last_seen_at');
            })->count(),
            'revoked' => Device_Sync::whereNotNull('revoked_at')->count(),
        ];

        $byPlatform = Device_Sync::select('platform', DB::raw('COUNT(*) as total'))
            ->whereNotNull('platform')
            ->groupBy('platform')
            ->orderByDesc('total')
            ->get();

        $recentPairing = PairingChallenge::orderBy('id', 'desc')->limit(10)->get([
            'id', 'device_name', 'platform', 'status', 'user_id', 'created_at', 'consumed_at',
        ]);

        $recentRevocations = DeviceEvent::where('event_type', DeviceEvent::REVOKED)
            ->orderBy('id', 'desc')->limit(10)->get(['id', 'user_id', 'device_id', 'context', 'created_at']);

        $trend = Device_Sync::select(DB::raw('DATE(created_at) as day'), DB::raw('COUNT(*) as total'))
            ->where('created_at', '>=', $now->copy()->subDays(13)->startOfDay())
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return view('admin.device_analytics.index', compact(
            'devices', 'stats', 'byPlatform', 'recentPairing', 'recentRevocations', 'trend'
        ));
    }
}
