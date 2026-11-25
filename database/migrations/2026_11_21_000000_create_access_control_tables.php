<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A package-only test database has no host tables; skip those alters.
        if (Schema::hasTable('tbl_admin')) {
            if (! Schema::hasColumn('tbl_admin', 'role_id')) {
                Schema::table('tbl_admin', function (Blueprint $table) {
                    $table->unsignedInteger('role_id')->default(0)->after('id');
                    $table->index('role_id');
                });
            }
            if (! Schema::hasColumn('tbl_admin', 'last_login_at')) {
                Schema::table('tbl_admin', function (Blueprint $table) {
                    $table->timestamp('last_login_at')->nullable()->after('status');
                });
            }
        }

        if (! Schema::hasTable('tbl_admin_role')) {
            Schema::create('tbl_admin_role', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name')->unique();
                $table->string('description');
                $table->unsignedTinyInteger('is_system_role')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->index('is_system_role');
                $table->index('status');
            });
        }

        if (! Schema::hasTable('tbl_admin_role_permission')) {
            Schema::create('tbl_admin_role_permission', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('role_id');
                $table->string('module_key');
                $table->unsignedTinyInteger('can_view')->default(0);
                $table->unsignedTinyInteger('can_create')->default(0);
                $table->unsignedTinyInteger('can_edit')->default(0);
                $table->unsignedTinyInteger('can_delete')->default(0);
                $table->unsignedTinyInteger('can_status')->default(0);
                $table->unsignedTinyInteger('can_sort')->default(0);
                $table->unsignedTinyInteger('can_approve')->default(0);
                $table->unsignedTinyInteger('can_export')->default(0);
                $table->timestamps();
                $table->unique(['role_id', 'module_key']);
                $table->index('module_key');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_admin_role_permission');
        Schema::dropIfExists('tbl_admin_role');
        if (Schema::hasTable('tbl_admin')) {
            Schema::table('tbl_admin', function (Blueprint $table) {
                $table->dropColumn(['role_id', 'last_login_at']);
            });
        }
    }
};
