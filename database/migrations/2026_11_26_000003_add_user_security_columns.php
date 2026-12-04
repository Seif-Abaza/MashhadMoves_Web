<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_user')) {
            return;
        }

        Schema::table('tbl_user', function (Blueprint $table): void {
            foreach ([
                'token_version' => fn () => $table->unsignedInteger('token_version')->default(1)->after('status'),
                'security_version' => fn () => $table->unsignedInteger('security_version')->default(1)->after('token_version'),
                'password_changed_at' => fn () => $table->timestamp('password_changed_at')->nullable()->after('security_version'),
                'email_changed_at' => fn () => $table->timestamp('email_changed_at')->nullable()->after('password_changed_at'),
                'phone_changed_at' => fn () => $table->timestamp('phone_changed_at')->nullable()->after('email_changed_at'),
            ] as $column => $add) {
                if (! Schema::hasColumn('tbl_user', $column)) {
                    $add();
                }
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_user')) {
            return;
        }
        Schema::table('tbl_user', function (Blueprint $table): void {
            foreach (['phone_changed_at', 'email_changed_at', 'password_changed_at',
                      'security_version', 'token_version'] as $column) {
                if (Schema::hasColumn('tbl_user', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
