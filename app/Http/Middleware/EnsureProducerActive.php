<?php

namespace App\Http\Middleware;

use App\Models\Producer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureProducerActive
{
    /**
     * Reject tokens that belong to a disabled producer account.
     */
    public function handle(Request $request, Closure $next)
    {
        $producer = Auth::guard('sanctum')->user();

        if (! $producer instanceof Producer || (int) $producer->status !== 1) {
            return response()->json([
                'status' => 403,
                'message' => __('api_msg.producer_inactive'),
            ], 403);
        }

        return $next($request);
    }
}
