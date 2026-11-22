<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_video') || Schema::hasColumn('tbl_video', 'approval')) {
            return;
        }

        Schema::table('tbl_video', function (Blueprint $table) {
            $table->unsignedTinyInteger('approval')->default(0)->after('status');
        });

        // Existing content is already live; keep it approved and visible.
        DB::table('tbl_video')->where('status', 1)->update(['approval' => 1]);
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_video') && Schema::hasColumn('tbl_video', 'approval')) {
            Schema::table('tbl_video', function (Blueprint $table) {
                $table->dropColumn('approval');
            });
        }
    }
};
