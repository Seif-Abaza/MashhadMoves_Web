<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Database\Eloquent\Relations\Relation;
use App\Http\Middleware\EnsureProducerActive;
use App\Models\Notification;
use App\Models\Producer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // VideoPipeline demo/integration hook: the panel authenticates through
        // its own `admin` guard, so the host supplies the key policy.
        if (env('VP_DEMO_ALLOW_KEYS', false)) {
            $this->app->bind(
                \Ssm\VideoPipeline\Contracts\KeyAuthorizer::class,
                \App\Video\AdminKeyAuthorizer::class,
            );
        }
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Paginator::useBootstrap();

        // Mail participants are stored as short type strings ('admin',
        // 'producer', 'user'); map them so MorphTo relations resolve.
        Relation::morphMap([
            'admin' => \App\Models\Admin::class,
            'producer' => \App\Models\Producer::class,
            'user' => \App\Models\User::class,
        ]);

        // Producer upload API middleware + named throttles. Registered here so
        // the shared Kernel (which carries unrelated local changes) stays put.
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('producer.active', EnsureProducerActive::class);
        // Sanctum 3 does not register these aliases itself in this app.
        $router->aliasMiddleware('abilities', CheckAbilities::class);
        $router->aliasMiddleware('ability', CheckForAnyAbility::class);

        RateLimiter::for('producer-login', function (Request $request) {
            $email = $request->input('email');
            // Non-string input must not emit "Array to string conversion"
            // (which Laravel promotes to a 500 before auth can answer 401).
            $identity = (is_string($email) ? strtolower($email) : '').'|'.$request->ip();

            return Limit::perMinute((int) config('producer_api.rate_limits.login', 5))
                ->by($identity);
        });

        RateLimiter::for('producer-video-create', function (Request $request) {
            $producer = Auth::guard('sanctum')->user();
            $identity = $producer instanceof Producer ? $producer->getAuthIdentifier() : $request->ip();

            return Limit::perHour((int) config('producer_api.rate_limits.create', 20))
                ->by($identity);
        });

        // Unread producer notification count for the producer panel's bell and sidebar.
        View::composer(['producer.layout.header', 'producer.layout.sidebar'], function ($view) {
            $unread = 0;
            if (Auth::guard('producer')->check()) {
                $unread = Notification::forProducer(Auth::guard('producer')->id())
                    ->where('is_read', 0)
                    ->count();
            }
            $view->with('producerUnreadNotifications', $unread);
        });

        // Set dynamic AWS S3 config from DB/cache
        $storage = Cache::rememberForever('s3_storage_settings', function () {
            return Storage_Setting();
        });

        if ($storage) {
            // AWS S3
            Config::set('filesystems.disks.s3', [
                'driver' => 's3',
                'key'    => $storage['s3_access_key'],
                'secret' => $storage['s3_secret_key'],
                'region' => $storage['s3_region'],
                'bucket' => $storage['s3_bucket_name'],
                'use_path_style_endpoint' => false,
            ]);

            // Wasabi
            Config::set('filesystems.disks.wasabi', [
                'driver' => 's3',
                'key' => $storage['wasabi_access_key'],
                'secret' => $storage['wasabi_secret_key'],
                'region' => $storage['wasabi_region'],
                'bucket' => $storage['wasabi_bucket_name'],
                'endpoint' => $storage['wasabi_endpoint'],
            ]);
        }
    }
}
