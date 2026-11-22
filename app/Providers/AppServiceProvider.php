<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use App\Models\Notification;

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
