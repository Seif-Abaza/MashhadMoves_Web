<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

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
