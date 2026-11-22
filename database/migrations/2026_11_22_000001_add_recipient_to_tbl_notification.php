<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_notification')) {
            return;
        }

        if (! Schema::hasColumn('tbl_notification', 'producer_id')) {
            Schema::table('tbl_notification', function (Blueprint $table) {
                $table->unsignedInteger('producer_id')->default(0)->after('status');
                $table->index('producer_id');
            });
        }

        if (! Schema::hasColumn('tbl_notification', 'is_read')) {
            Schema::table('tbl_notification', function (Blueprint $table) {
                $table->unsignedTinyInteger('is_read')->default(0)->after('producer_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_notification')) {
            return;
        }

        if (Schema::hasColumn('tbl_notification', 'is_read')) {
            Schema::table('tbl_notification', function (Blueprint $table) {
                $table->dropColumn('is_read');
            });
        }

        if (Schema::hasColumn('tbl_notification', 'producer_id')) {
            Schema::table('tbl_notification', function (Blueprint $table) {
                $table->dropIndex(['producer_id']);
                $table->dropColumn('producer_id');
            });
        }
    }
};
