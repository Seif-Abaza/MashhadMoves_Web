<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_general_setting')) {
            return;
        }

        $defaults = [
            'telegram_bot_token'     => '',
            'telegram_api_url'       => 'https://api.telegram.org/bot',
            'telegram_enabled'       => 0,
            'whatsapp_api_url'       => 'https://graph.facebook.com/v21.0',
            'whatsapp_token'         => '',
            'whatsapp_phone_number_id'=> '',
            'whatsapp_enabled'       => 0,
            'default_otp_channel'    => 'whatsapp',
        ];

        foreach ($defaults as $key => $value) {
            DB::table('tbl_general_setting')->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $value],
            );
        }

        if (! Schema::hasTable('tbl_user_otp')) {
            Schema::create('tbl_user_otp', function ($table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->index();
                $table->string('identifier', 191)->index();
                $table->string('code_hash', 64);
                $table->string('channel', 16)->index();
                $table->string('session', 64)->unique();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('expires_at')->index();
                $table->timestamp('consumed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_user_otp');
        if (Schema::hasTable('tbl_general_setting')) {
            DB::table('tbl_general_setting')->whereIn('key', [
                'telegram_bot_token', 'telegram_api_url', 'telegram_enabled',
                'whatsapp_api_url', 'whatsapp_token', 'whatsapp_phone_number_id',
                'whatsapp_enabled', 'default_otp_channel',
            ])->delete();
        }
    }
};
