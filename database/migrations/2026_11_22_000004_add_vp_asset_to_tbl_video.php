<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'tbl_video_vp_asset_id_index';

    public function up(): void
    {
        if (! Schema::hasTable('tbl_video') || Schema::hasColumn('tbl_video', 'vp_asset_id')) {
            return;
        }

        Schema::table('tbl_video', function (Blueprint $table) {
            $table->unsignedBigInteger('vp_asset_id')->nullable()->after('approval');
            $table->index('vp_asset_id', self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_video') || ! Schema::hasColumn('tbl_video', 'vp_asset_id')) {
            return;
        }

        if (Schema::hasIndex('tbl_video', self::INDEX)) {
            Schema::table('tbl_video', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }

        Schema::table('tbl_video', function (Blueprint $table) {
            $table->dropColumn('vp_asset_id');
        });
    }
};
