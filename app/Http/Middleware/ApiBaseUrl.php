<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ApiBaseUrl
{
    public function handle(Request $request, Closure $next)
    {
        // API clients may reach the app through its LAN IP rather than APP_URL.
        // Build URLs from the host that actually served the request.
        $host = $request->getSchemeAndHttpHost();

        config([
            'app.image_url' => $host . '/storage/app/public/',
            'client_endpoints.api_base_url' => config('client_endpoints.api_base_url')
                ?: $host . '/public/api',
            'client_endpoints.ipfs_gateway_url' => config('client_endpoints.ipfs_gateway_url')
                ?: $host . rtrim(config('client_endpoints.ipfs_gateway_path', '/vp-ipfs'), '/'),
        ]);

        return $next($request);
    }
}
