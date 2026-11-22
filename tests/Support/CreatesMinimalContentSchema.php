<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesMinimalContentSchema
{
    protected function createMinimalContentSchema(): void
    {
        config()->set('database.connections.mysql.database', 'mysql');
        DB::purge('mysql');
        DB::statement('CREATE DATABASE IF NOT EXISTS movie_approval_test');

        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'movie_approval_test');
        DB::purge('mysql');

        Schema::dropIfExists('tbl_video');
        Schema::dropIfExists('tbl_notification');
        Schema::dropIfExists('tbl_producer');

        Schema::create('tbl_video', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedInteger('producer_id')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_notification', function ($table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->string('message')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_producer', function ($table) {
            $table->increments('id');
            $table->string('user_name')->nullable();
            $table->timestamps();
        });
    }
}
