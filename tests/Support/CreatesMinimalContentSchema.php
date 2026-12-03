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
        Schema::dropIfExists('tbl_admin');
        Schema::create('tbl_admin', function ($table): void {
            $table->increments('id');
            $table->string('user_name')->nullable();
            $table->string('email')->nullable();
            $table->unsignedInteger('role_id')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_home_section');
        Schema::dropIfExists('tbl_device_sync');
        Schema::dropIfExists('tbl_general_setting');
        Schema::dropIfExists('tbl_storage_setting');
        Schema::dropIfExists('tbl_social_link');
        Schema::dropIfExists('tbl_onboarding_screen');
        Schema::dropIfExists('tbl_smtp_setting');
        Schema::dropIfExists('tbl_message_attachment');
        Schema::dropIfExists('tbl_message');
        Schema::dropIfExists('tbl_conversation');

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
            $table->string('icon')->nullable();
            $table->unsignedTinyInteger('storage_type')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_channel', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_category');
        Schema::create('tbl_category', function ($table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('tbl_device_sync', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id')->default(0);
            $table->string('device_id')->nullable();
            $table->unsignedTinyInteger('kids_mode')->default(0);
            $table->timestamps();
        });

        Schema::create('tbl_general_setting', function ($table): void {
            $table->increments('id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tbl_storage_setting', function ($table): void {
            $table->increments('id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tbl_home_section', function ($table): void {
            $table->increments('id');
            $table->unsignedTinyInteger('section_type')->default(0);
            $table->unsignedTinyInteger('is_home_screen')->default(1);
            $table->unsignedInteger('video_type')->default(3);
            $table->unsignedInteger('sub_video_type')->default(0);
            $table->unsignedInteger('type_id')->default(0);
            $table->string('title')->nullable();
            $table->string('short_title')->nullable();
            $table->string('screen_layout')->nullable();
            $table->string('content_ids')->nullable();
            $table->unsignedInteger('category_id')->default(0);
            $table->unsignedInteger('language_id')->default(0);
            $table->unsignedInteger('channel_id')->default(0);
            $table->unsignedTinyInteger('order_by_upload')->default(0);
            $table->unsignedTinyInteger('order_by_view')->default(0);
            $table->unsignedTinyInteger('premium_video')->default(0);
            $table->unsignedInteger('no_of_content')->default(10);
            $table->unsignedTinyInteger('view_all')->default(0);
            $table->unsignedTinyInteger('is_title')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_onboarding_screen', function ($table): void {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_social_link', function ($table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->integer('storage_type')->nullable();
            $table->string('image')->nullable();
            $table->string('url')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_smtp_setting', function ($table): void {
            $table->increments('id');
            $table->string('protocol')->nullable();
            $table->string('host')->nullable();
            $table->unsignedTinyInteger('port')->nullable();
            $table->string('user')->nullable();
            $table->string('pass')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_email')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_conversation', function ($table): void {
            $table->increments('id');
            $table->string('subject')->nullable();
            $table->unsignedInteger('admin_id')->default(0);
            $table->unsignedInteger('producer_id')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
            $table->unique(['admin_id', 'producer_id']);
        });

        Schema::create('tbl_message', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('conversation_id')->default(0);
            $table->string('sender_type', 16)->nullable();
            $table->unsignedInteger('sender_id')->default(0);
            $table->text('body')->nullable();
            $table->unsignedTinyInteger('is_read')->default(0);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('tbl_message_attachment', function ($table): void {
            $table->increments('id');
            $table->unsignedInteger('message_id')->default(0);
            $table->string('uuid')->nullable();
            $table->string('disk', 32)->default('local');
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
            $table->index('message_id');
        });
    }
}
