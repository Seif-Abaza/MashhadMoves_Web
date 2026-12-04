<?php

/*
|--------------------------------------------------------------------------
| IPFS configuration
|--------------------------------------------------------------------------
| Protocol defaults only. Admin-editable overrides live in tbl_general_setting
| (see AppSettingController::saveIpfs). Values here are read from env so the
| deployment keeps a single source of truth for the local Kubo node.
*/

return [
    // Keys exposed by the admin form and by GET /api/ipfs/config.
    'keys' => [
        'ipfs_api_url',
        'ipfs_gateway_url',
        'ipfs_gateway_path',
        'ipfs_gateway_host',
        'ipfs_id',
        'ipfs_public_key',
        'vp_ipfs_gateway_url',
        'vp_kubo_repo',
    ],

    'defaults' => [
        'ipfs_api_url' => env('IPFS_API_URL', env('VP_KUBO_RPC', 'http://127.0.0.1:5001')),
        'ipfs_gateway_url' => env('IPFS_GATEWAY_URL', ''),
        'ipfs_gateway_path' => env('VP_KUBO_PUBLIC_PATH', '/vp-ipfs'),
        'ipfs_gateway_host' => env('IPFS_GATEWAY_HOST', ''),
        'ipfs_id' => env('IPFS_ID', ''),
        'ipfs_public_key' => env('IPFS_PUBLIC_KEY', ''),
        'vp_ipfs_gateway_url' => env('VP_IPFS_GATEWAY_URL', ''),
        'vp_kubo_repo' => env('VP_KUBO_REPO', ''),
    ],
];
