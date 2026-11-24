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
        Schema::dropIfExists('tbl_type');
        Schema::dropIfExists('tbl_channel');

        Schema::create('tbl_video', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('type_id')->default(1);
            $table->unsignedInteger('video_type')->default(1);
            $table->unsignedInteger('channel_id')->default(0);
            $table->unsignedInteger('producer_id')->default(0);
            $table->string('name')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('landscape')->nullable();
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('storage_type')->default(1);
            $table->unsignedTinyInteger('video_storage_type')->default(1);
            $table->string('video_upload_type')->nullable();
            $table->string('video_320')->nullable();
            $table->unsignedTinyInteger('is_premium')->default(0);
            $table->unsignedTinyInteger('is_title')->default(0);
            $table->unsignedTinyInteger('is_download')->default(0);
            $table->unsignedTinyInteger('is_comment')->default(0);
            $table->unsignedTinyInteger('is_like')->default(0);
            $table->unsignedTinyInteger('is_rent')->default(0);
            $table->unsignedInteger('price')->default(0);
            $table->unsignedInteger('rent_day')->default(0);
            $table->decimal('avg_rating', 3, 2)->default(0);
            $table->unsignedInteger('total_review')->default(0);
            $table->unsignedInteger('total_view')->default(0);
            $table->unsignedInteger('total_like')->default(0);
            $table->string('release_date')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_notification', function ($table) {
            $table->increments('id');
            $table->string('type')->nullable();
            $table->string('title');
            $table->text('message');
            // Mirror the production dt_live.sql: both NOT NULL with no default.
            $table->integer('storage_type');
            $table->string('image');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_producer', function ($table) {
            $table->increments('id');
            $table->string('user_name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_type', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('type')->default(1);
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_channel', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
    }
}
