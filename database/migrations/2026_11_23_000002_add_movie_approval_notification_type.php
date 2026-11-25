<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPE = 'movie_approval';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_notification_configuration')) {
            return;
        }

        DB::table('tbl_notification_configuration')->updateOrInsert(
            ['type' => self::TYPE],
            ['send_notification' => 1, 'send_mail' => 0, 'status' => 1],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_notification_configuration')) {
            DB::table('tbl_notification_configuration')->where('type', self::TYPE)->delete();
        }
    }
};
