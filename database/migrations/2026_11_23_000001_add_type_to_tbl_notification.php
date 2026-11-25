<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_notification') || Schema::hasColumn('tbl_notification', 'type')) {
            return;
        }

        Schema::table('tbl_notification', function (Blueprint $table): void {
            // '' = generic/admin notification; 'movie_approval' = approval workflow event.
            $table->string('type', 64)->default('')->after('message');
            $table->index('type');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_notification') || ! Schema::hasColumn('tbl_notification', 'type')) {
            return;
        }

        Schema::table('tbl_notification', function (Blueprint $table): void {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
