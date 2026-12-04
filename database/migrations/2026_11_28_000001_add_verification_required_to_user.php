<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New accounts created through the client sign-up flow must verify their
     * email or phone. Every pre-existing account is considered verified.
     */
    public function up(): void
    {
        if (! Schema::hasTable('tbl_user')) {
            return;
        }

        Schema::table('tbl_user', function ($table): void {
            if (! Schema::hasColumn('tbl_user', 'verification_required')) {
                $table->unsignedTinyInteger('verification_required')->default(0);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('tbl_user') && Schema::hasColumn('tbl_user', 'verification_required')) {
            Schema::table('tbl_user', function ($table): void {
                $table->dropColumn('verification_required');
            });
        }
    }
};
