<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class ProducerApiSchemaTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        $approval = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $approval->up();

        $migration = require database_path('migrations/2026_11_22_000004_add_vp_asset_to_tbl_video.php');
        $migration->up();
    }

    public function test_video_table_has_vp_asset_id_and_config_defaults_are_set(): void
    {
        $this->assertTrue(Schema::hasColumn('tbl_video', 'vp_asset_id'));
        $this->assertSame('720', (string) config('producer_api.token_expiry_minutes'));
        $this->assertNotNull(config('services.ipfs.gateway_host'));
    }

    public function test_vp_asset_id_is_a_nullable_indexed_unsigned_bigint(): void
    {
        $column = DB::selectOne(
            'SELECT DATA_TYPE AS data_type, COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['tbl_video', 'vp_asset_id']
        );

        $this->assertNotNull($column, 'tbl_video.vp_asset_id is missing');
        $this->assertSame('bigint', $column->data_type);
        $this->assertStringContainsString('unsigned', $column->column_type);
        $this->assertSame('YES', $column->is_nullable);
        $this->assertTrue(Schema::hasIndex('tbl_video', 'tbl_video_vp_asset_id_index'));
    }

    public function test_producer_api_config_exposes_all_documented_keys(): void
    {
        $this->assertSame(5, (int) config('producer_api.rate_limits.login'));
        $this->assertSame(20, (int) config('producer_api.rate_limits.create'));
        $this->assertSame(1440, (int) config('producer_api.idempotency_ttl_minutes'));
    }

    public function test_install_dump_declares_vp_asset_id_column_and_index(): void
    {
        $sql = file_get_contents(base_path('db/dt_live.sql'));

        $this->assertStringContainsString('`vp_asset_id` bigint UNSIGNED DEFAULT NULL', $sql);
        $this->assertStringContainsString('ADD KEY `tbl_video_vp_asset_id_index` (`vp_asset_id`)', $sql);
    }

    public function test_migration_is_idempotent_and_reversible(): void
    {
        $migration = require database_path('migrations/2026_11_22_000004_add_vp_asset_to_tbl_video.php');
        $migration->up();
        $this->assertTrue(Schema::hasColumn('tbl_video', 'vp_asset_id'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('tbl_video', 'vp_asset_id'));
        $this->assertFalse(Schema::hasIndex('tbl_video', 'tbl_video_vp_asset_id_index'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('tbl_video', 'vp_asset_id'));
    }
}
