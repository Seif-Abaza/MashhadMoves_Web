<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_producer') || Schema::hasColumn('tbl_producer', 'telegram_id')) {
            return;
        }

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('telegram_id', 20)->nullable()->after('mobile_number');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_producer') || ! Schema::hasColumn('tbl_producer', 'telegram_id')) {
            return;
        }

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->dropColumn('telegram_id');
        });
    }
};
