<?php

namespace App\Video;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Ssm\VideoPipeline\Contracts\KeyAuthorizer;
use Ssm\VideoPipeline\Models\VideoAsset;

/**
 * Example HOST integration for the VideoPipeline package.
 *
 * This panel uses a dedicated `admin` guard, so the package cannot guess it.
 * Replace this demo policy with real entitlement checks (subscription,
 * purchase, region, concurrent streams) before production.
 */
final class AdminKeyAuthorizer implements KeyAuthorizer
{
    public function canPlay(?Authenticatable $user, VideoAsset $asset): bool
    {
        return Auth::guard('admin')->check();
    }
}
