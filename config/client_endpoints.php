<?php

/*
|--------------------------------------------------------------------------
| Client connection endpoints
|--------------------------------------------------------------------------
|
| Exposed through the API so web/mobile/TV clients can discover where to
| reach the platform API and the self-hosted Kubo node. Where a value is
| left empty, the API middleware derives it from the current request host
| (so the same code works via the local domain and the LAN IP).
|
*/

return [

    // Kubo HTTP RPC used for pin management. Local-only by design.
    'ipfs_api_url' => env('IPFS_API_URL', env('VP_KUBO_RPC', 'http://127.0.0.1:5001')),

    // Public path nginx maps to the local Kubo gateway (/vp-ipfs/{cid}/...).
    'ipfs_gateway_path' => env('VP_KUBO_PUBLIC_PATH', '/vp-ipfs'),

    // Absolute URLs. Empty = derive from the incoming request host.
    'ipfs_gateway_url' => env('IPFS_GATEWAY_URL', ''),
    'api_base_url'     => env('API_BASE_URL', ''),
];
