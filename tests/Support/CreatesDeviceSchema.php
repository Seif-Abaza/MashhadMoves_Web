<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesDeviceSchema
{
    protected function createDeviceSchema(): void
    {
        config()->set('database.connections.mysql.database', 'mysql');
        DB::purge('mysql');
        DB::statement('CREATE DATABASE IF NOT EXISTS device_security_test');
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'device_security_test');
        DB::purge('mysql');

        foreach (['tbl_notification_delivery', 'tbl_user_notification', 'tbl_pairing_challenge',
                  'tbl_device_event', 'tbl_device_watching', 'personal_access_tokens',
                  'tbl_device_sync', 'tbl_transaction', 'tbl_package', 'tbl_notification',
                  'tbl_user'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('tbl_user', function ($t): void {
            $t->increments('id');
            $t->string('user_name')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->unsignedTinyInteger('status')->default(1);
            $t->unsignedTinyInteger('verification_required')->default(0);
            $t->unsignedInteger('token_version')->default(1);
            $t->unsignedInteger('security_version')->default(1);
            $t->timestamp('password_changed_at')->nullable();
            $t->timestamp('email_changed_at')->nullable();
            $t->timestamp('phone_changed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_device_sync', function ($t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->string('device_name');
            $t->string('device_id')->index();
            $t->unsignedTinyInteger('device_type')->default(0);
            $t->string('device_token')->nullable();
            $t->text('public_key')->nullable();
            $t->string('public_key_fingerprint', 64)->nullable();
            $t->unsignedSmallInteger('key_version')->default(1);
            $t->string('platform')->nullable();
            $t->string('app_version')->nullable();
            $t->unsignedInteger('token_version')->default(1);
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revocation_reason')->nullable();
            $t->unsignedTinyInteger('kids_mode')->default(0);
            $t->unsignedTinyInteger('status')->default(1);
            $t->timestamps();
        });

        Schema::create('tbl_pairing_challenge', function ($t): void {
            $t->increments('id');
            $t->string('challenge_hash', 64)->unique();
            $t->string('code_hash', 64)->index();
            $t->string('device_name');
            $t->string('platform');
            $t->string('device_id')->nullable();
            $t->unsignedBigInteger('user_id')->default(0)->index();
            $t->unsignedTinyInteger('status')->default(0)->index();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('expires_at')->index();
            $t->timestamp('consumed_at')->nullable();
            $t->string('approved_by_ip')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_device_event', function ($t): void {
            $t->increments('id');
            $t->unsignedBigInteger('user_id')->index();
            $t->string('device_id')->nullable()->index();
            $t->string('event_type', 48)->index();
            $t->string('ip')->nullable();
            $t->json('context')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_notification', function ($t): void {
            $t->increments('id');
            $t->string('type')->nullable();
            $t->string('title');
            $t->text('message');
            $t->unsignedTinyInteger('storage_type')->default(1);
            $t->string('image')->default('');
            $t->unsignedTinyInteger('status')->default(1);
            $t->unsignedTinyInteger('producer_id')->default(0);
            $t->unsignedTinyInteger('is_read')->default(0);
            $t->timestamps();
        });

        Schema::create('tbl_user_notification', function ($t): void {
            $t->increments('id');
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('notification_id')->index();
            $t->unsignedTinyInteger('is_read')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'notification_id']);
        });

        Schema::create('tbl_notification_delivery', function ($t): void {
            $t->increments('id');
            $t->unsignedBigInteger('notification_id')->index();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('channel', 16);
            $t->unsignedTinyInteger('status')->default(0);
            $t->text('response')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_package', function ($t): void {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->unsignedInteger('no_of_device_sync')->default(5);
            $t->timestamps();
        });

        Schema::create('tbl_transaction', function ($t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->unsignedInteger('package_id')->nullable();
            $t->unsignedTinyInteger('status')->default(1);
            $t->unsignedTinyInteger('transaction_status')->default(2);
            $t->timestamps();
        });

        Schema::create('personal_access_tokens', function ($t): void {
            $t->increments('id');
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });
    }
}
