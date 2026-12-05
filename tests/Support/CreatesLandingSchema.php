<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesLandingSchema
{
    protected function createLandingSchema(): void
    {
        config()->set('database.connections.mysql.database', 'mysql');
        DB::purge('mysql');
        DB::statement('CREATE DATABASE IF NOT EXISTS landing_page_test');
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'landing_page_test');
        DB::purge('mysql');

        Schema::dropIfExists('landing_page_settings');
        Schema::create('landing_page_settings', function ($table): void {
            $table->increments('id');
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Cache::flush();
    }
}
