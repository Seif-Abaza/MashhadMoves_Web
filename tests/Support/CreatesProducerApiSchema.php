<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema shared by the producer upload API feature tests.
 *
 * Builds on the minimal content schema and adds the reference tables, the
 * Sanctum token table and the VideoPipeline asset column the API needs.
 */
trait CreatesProducerApiSchema
{
    use CreatesMinimalContentSchema;

    protected function createProducerApiSchema(): void
    {
        $this->createMinimalContentSchema();

        // The minimal schema keeps tbl_producer deliberately small; the API
        // login needs the production credential columns (see db/dt_live.sql).
        Schema::table('tbl_producer', function (Blueprint $table) {
            $table->string('full_name')->nullable()->after('user_name');
            $table->string('email')->nullable()->after('full_name');
            $table->string('password')->nullable()->after('email');
            $table->string('mobile_number')->nullable()->after('password');
            $table->unsignedInteger('storage_type')->default(1)->after('mobile_number');
            $table->string('image')->nullable()->after('storage_type');
            $table->unsignedInteger('wallet')->default(0)->after('image');
        });

        foreach (['tbl_category', 'tbl_language', 'tbl_cast', 'personal_access_tokens'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('tbl_category', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedInteger('storage_type')->default(1);
            $table->string('image')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_language', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedInteger('storage_type')->default(1);
            $table->string('image')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('tbl_cast', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->unsignedInteger('storage_type')->default(1);
            $table->string('image')->nullable();
            $table->string('type')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        // Standard Sanctum 3 token table, mirrored from
        // database/migrations/2026_11_22_000005_create_personal_access_tokens_table.php
        // and db/dt_live.sql. Fresh installs get it from `php artisan migrate`
        // or by importing the dump; the isolated test schema builds it here.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        // Reuse the Task 1 migrations so the test schema matches production.
        $approval = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $approval->up();

        $vpAsset = require database_path('migrations/2026_11_22_000004_add_vp_asset_to_tbl_video.php');
        $vpAsset->up();
    }
}
