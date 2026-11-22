<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'tbl_notification_is_read_index';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_notification')
            || ! Schema::hasColumn('tbl_notification', 'is_read')
            || Schema::hasIndex('tbl_notification', self::INDEX)) {
            return;
        }

        Schema::table('tbl_notification', function (Blueprint $table) {
            $table->index('is_read', self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_notification') && Schema::hasIndex('tbl_notification', self::INDEX)) {
            Schema::table('tbl_notification', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }
};
