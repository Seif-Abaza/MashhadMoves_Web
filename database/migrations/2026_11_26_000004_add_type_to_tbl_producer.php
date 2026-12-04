<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_producer') || Schema::hasColumn('tbl_producer', 'type')) {
            return;
        }

        Schema::table('tbl_producer', function (Blueprint $table): void {
            // Every producer is a cast member; 'Producer' is the safe default
            // for existing rows created before this field existed.
            $table->string('type', 255)->default('Producer')->after('full_name');
            $table->index('type', 'tbl_producer_type_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_producer') || ! Schema::hasColumn('tbl_producer', 'type')) {
            return;
        }

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->dropIndex('tbl_producer_type_index');
            $table->dropColumn('type');
        });
    }
};
