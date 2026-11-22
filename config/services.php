<?php

// The studio playlist validator needs a host, but operators often set only
// the package's VP ingest URL. Default the app-level host to that URL's host
// so a single config setting is enough; an explicit IPFS_GATEWAY_HOST wins.
$ipfsHost = env('IPFS_GATEWAY_HOST');
if (! is_string($ipfsHost) || $ipfsHost === '') {
    $vpIngestUrl = env('VP_IPFS_GATEWAY_URL');
    $parsedHost = is_string($vpIngestUrl) && $vpIngestUrl !== ''
        ? parse_url($vpIngestUrl, PHP_URL_HOST)
        : null;
    $ipfsHost = is_string($parsedHost) && $parsedHost !== '' ? $parsedHost : '';
}

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' =>  env('GOOGLE_CLIENT_ID'),
        'client_secret' =>  env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT'),
    ],

    // Host (no scheme or path) that studio m3u8 URIs must resolve to.
    // Falls back to the host of VP_IPFS_GATEWAY_URL when IPFS_GATEWAY_HOST
    // is unset, so the app and package validators cannot disagree.
    'ipfs' => [
        'gateway_host' => $ipfsHost,
    ],

];
