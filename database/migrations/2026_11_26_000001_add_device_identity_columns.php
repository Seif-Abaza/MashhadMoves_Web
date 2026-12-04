<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_device_sync')) {
            return;
        }

        Schema::table('tbl_device_sync', function (Blueprint $table): void {
            foreach ([
                'public_key' => fn () => $table->text('public_key')->nullable()->after('device_token'),
                'public_key_fingerprint' => fn () => $table->string('public_key_fingerprint', 64)->nullable()->after('public_key'),
                'key_version' => fn () => $table->unsignedSmallInteger('key_version')->default(1)->after('public_key_fingerprint'),
                'platform' => fn () => $table->string('platform', 32)->nullable()->after('key_version'),
                'app_version' => fn () => $table->string('app_version', 32)->nullable()->after('platform'),
                'token_version' => fn () => $table->unsignedInteger('token_version')->default(1)->after('app_version'),
                'last_seen_at' => fn () => $table->timestamp('last_seen_at')->nullable()->after('token_version'),
                'revoked_at' => fn () => $table->timestamp('revoked_at')->nullable()->after('last_seen_at'),
                'revocation_reason' => fn () => $table->string('revocation_reason', 191)->nullable()->after('revoked_at'),
            ] as $column => $add) {
                if (! Schema::hasColumn('tbl_device_sync', $column)) {
                    $add();
                }
            }

            if (! $this->hasIndex('tbl_device_sync', 'tbl_device_sync_user_fingerprint_index')) {
                $table->index(['user_id', 'public_key_fingerprint'], 'tbl_device_sync_user_fingerprint_index');
            }
            if (! $this->hasIndex('tbl_device_sync', 'tbl_device_sync_user_last_seen_index')) {
                $table->index(['user_id', 'last_seen_at'], 'tbl_device_sync_user_last_seen_index');
            }
            if (! $this->hasIndex('tbl_device_sync', 'tbl_device_sync_revoked_at_index')) {
                $table->index('revoked_at', 'tbl_device_sync_revoked_at_index');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_device_sync')) {
            return;
        }
        Schema::table('tbl_device_sync', function (Blueprint $table): void {
            foreach (['public_key', 'public_key_fingerprint', 'key_version', 'platform',
                      'app_version', 'token_version', 'last_seen_at', 'revoked_at',
                      'revocation_reason'] as $column) {
                if (Schema::hasColumn('tbl_device_sync', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function hasIndex(string $table, string $index): bool
    {
        foreach (DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$index]) as $row) {
            return true;
        }
        return false;
    }
};
