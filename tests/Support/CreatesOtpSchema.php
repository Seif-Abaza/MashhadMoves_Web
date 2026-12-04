<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesOtpSchema
{
    protected function createOtpSchema(): void
    {
        config()->set('database.connections.mysql.database', 'mysql');
        DB::purge('mysql');
        DB::statement('CREATE DATABASE IF NOT EXISTS messaging_otp_test');
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.database', 'messaging_otp_test');
        DB::purge('mysql');

        foreach (['personal_access_tokens', 'tbl_user_otp', 'tbl_device_sync', 'tbl_general_setting', 'tbl_storage_setting', 'tbl_transaction', 'tbl_user'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('tbl_transaction', function ($t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->unsignedTinyInteger('status')->default(1);
            $t->unsignedTinyInteger('transaction_status')->default(0);
            $t->timestamp('expiry_date')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_user', function ($t): void {
            $t->increments('id');
            $t->string('user_name')->nullable();
            $t->string('full_name')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('mobile_number')->nullable();
            $t->unsignedTinyInteger('storage_type')->default(1);
            $t->unsignedTinyInteger('image_type')->default(1);
            $t->string('image')->nullable();
            $t->unsignedTinyInteger('type')->default(4);
            $t->unsignedTinyInteger('status')->default(1);
            $t->unsignedTinyInteger('verification_required')->default(0);
            $t->string('reference_code')->nullable();
            $t->unsignedTinyInteger('parent_control_status')->default(0);
            $t->string('parent_control_password')->nullable();
            $t->unsignedInteger('wallet_amount')->default(0);
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('tbl_device_sync', function ($t): void {
            $t->increments('id');
            $t->unsignedInteger('user_id')->index();
            $t->string('device_name')->nullable();
            $t->string('device_id')->nullable();
            $t->unsignedTinyInteger('device_type')->default(0);
            $t->string('device_token')->nullable();
            $t->unsignedTinyInteger('kids_mode')->default(0);
            $t->unsignedTinyInteger('status')->default(1);
            $t->timestamps();
        });

        Schema::create('personal_access_tokens', function ($t): void {
            $t->bigIncrements('id');
            $t->morphs('tokenable');
            $t->string('name');
            $t->string('token', 64)->unique();
            $t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_storage_setting', function ($t): void {
            $t->increments('id');
            $t->string('key')->unique();
            $t->text('value');
            $t->unsignedTinyInteger('status')->default(1);
            $t->timestamps();
        });
        DB::table('tbl_storage_setting')->insert([
            'key' => 'storage_type', 'value' => '1', 'status' => 1,
        ]);

        Schema::create('tbl_general_setting', function ($t): void {
            $t->increments('id');
            $t->text('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('tbl_user_otp', function ($t): void {
            $t->increments('id');
            $t->unsignedBigInteger('user_id')->index();
            $t->string('identifier', 191)->index();
            $t->string('code_hash', 64);
            $t->string('channel', 16)->index();
            $t->string('session', 64)->unique();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('expires_at')->index();
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
        });

        foreach ([
            'telegram_enabled' => '1', 'telegram_bot_token' => 'test-token',
            'telegram_api_url' => 'https://api.telegram.org/bot',
            'whatsapp_enabled' => '1', 'whatsapp_token' => 'test-wa-token',
            'whatsapp_phone_number_id' => '12345',
            'whatsapp_api_url' => 'https://graph.facebook.com/v21.0',
            'default_otp_channel' => 'telegram',
        ] as $key => $value) {
            DB::table('tbl_general_setting')->insert(['key' => $key, 'value' => $value]);
        }
    }
}
