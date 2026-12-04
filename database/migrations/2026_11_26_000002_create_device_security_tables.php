<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_pairing_challenge')) {
            Schema::create('tbl_pairing_challenge', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('challenge_hash', 64)->unique();
                $table->string('code_hash', 64)->index();
                $table->string('device_name', 191);
                $table->string('platform', 32);
                $table->string('device_id', 191)->nullable();
                $table->unsignedBigInteger('user_id')->default(0)->index();
                $table->unsignedTinyInteger('status')->default(0)->index(); // 0 pending, 1 approved, 2 rejected, 3 expired, 4 consumed
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('expires_at')->index();
                $table->timestamp('consumed_at')->nullable();
                $table->string('approved_by_ip', 64)->nullable();
                $table->timestamps();
                $table->index(['status', 'expires_at']);
            });
        }

        if (! Schema::hasTable('tbl_device_event')) {
            Schema::create('tbl_device_event', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->index();
                $table->string('device_id', 191)->nullable()->index();
                $table->string('event_type', 48)->index();
                $table->string('ip', 64)->nullable();
                $table->json('context')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
                $table->index(['event_type', 'created_at']);
            });
        }

        if (! Schema::hasTable('tbl_user_notification')) {
            Schema::create('tbl_user_notification', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('notification_id')->index();
                $table->unsignedTinyInteger('is_read')->default(0)->index();
                $table->timestamps();
                $table->unique(['user_id', 'notification_id'], 'tbl_user_notification_unique');
            });
        }

        if (! Schema::hasTable('tbl_notification_delivery')) {
            Schema::create('tbl_notification_delivery', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('notification_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('channel', 16)->index(); // push | mail | in_app
                $table->unsignedTinyInteger('status')->default(0); // 0 pending 1 sent 2 failed
                $table->text('response')->nullable();
                $table->timestamps();
                $table->index(['channel', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_notification_delivery');
        Schema::dropIfExists('tbl_user_notification');
        Schema::dropIfExists('tbl_device_event');
        Schema::dropIfExists('tbl_pairing_challenge');
    }
};
