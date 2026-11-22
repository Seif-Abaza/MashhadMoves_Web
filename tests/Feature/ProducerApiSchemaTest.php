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

    public function test_sanctum_token_migration_exists_and_is_idempotent(): void
    {
        $path = database_path('migrations/2026_11_22_000005_create_personal_access_tokens_table.php');
        $this->assertFileExists($path, 'Fresh installs need the production Sanctum token schema.');

        Schema::dropIfExists('personal_access_tokens');
        $migration = require $path;
        $migration->up();
        $migration->up(); // guarded by Schema::hasTable: re-running is a no-op

        foreach ([
            'id', 'tokenable_type', 'tokenable_id', 'name', 'token', 'abilities',
            'last_used_at', 'expires_at', 'created_at', 'updated_at',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('personal_access_tokens', $column),
                "personal_access_tokens.{$column} is missing",
            );
        }
        $this->assertTrue(Schema::hasIndex(
            'personal_access_tokens',
            'personal_access_tokens_tokenable_type_tokenable_id_index',
        ));
        $this->assertTrue(Schema::hasIndex('personal_access_tokens', 'personal_access_tokens_token_unique'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('personal_access_tokens'));
    }

    public function test_install_dump_declares_the_sanctum_token_table(): void
    {
        $sql = file_get_contents(base_path('db/dt_live.sql'));

        $this->assertStringContainsString('CREATE TABLE `personal_access_tokens`', $sql);
        $this->assertStringContainsString('ADD UNIQUE `personal_access_tokens_token_unique` (`token`)', $sql);
        $this->assertStringContainsString(
            'ADD KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`, `tokenable_id`)',
            $sql,
        );
    }

    public function test_gateway_host_defaults_to_the_vp_ingest_host_when_env_is_unset(): void
    {
        $savedIpfsEnv = $_ENV['IPFS_GATEWAY_HOST'] ?? null;
        $savedIpfsServer = $_SERVER['IPFS_GATEWAY_HOST'] ?? null;
        $savedVpEnv = $_ENV['VP_IPFS_GATEWAY_URL'] ?? null;
        $savedVpServer = $_SERVER['VP_IPFS_GATEWAY_URL'] ?? null;

        try {
            unset($_ENV['IPFS_GATEWAY_HOST'], $_SERVER['IPFS_GATEWAY_HOST']);
            $_ENV['VP_IPFS_GATEWAY_URL'] = $_SERVER['VP_IPFS_GATEWAY_URL'] = 'https://vp-only.example.test';

            $config = require config_path('services.php');
            $this->assertSame('vp-only.example.test', $config['ipfs']['gateway_host']);

            // An explicit host still wins over the fallback.
            $_ENV['IPFS_GATEWAY_HOST'] = $_SERVER['IPFS_GATEWAY_HOST'] = 'explicit.example.test';
            $config = require config_path('services.php');
            $this->assertSame('explicit.example.test', $config['ipfs']['gateway_host']);
        } finally {
            if ($savedIpfsEnv === null) {
                unset($_ENV['IPFS_GATEWAY_HOST']);
            } else {
                $_ENV['IPFS_GATEWAY_HOST'] = $savedIpfsEnv;
            }
            if ($savedIpfsServer === null) {
                unset($_SERVER['IPFS_GATEWAY_HOST']);
            } else {
                $_SERVER['IPFS_GATEWAY_HOST'] = $savedIpfsServer;
            }
            if ($savedVpEnv === null) {
                unset($_ENV['VP_IPFS_GATEWAY_URL']);
            } else {
                $_ENV['VP_IPFS_GATEWAY_URL'] = $savedVpEnv;
            }
            if ($savedVpServer === null) {
                unset($_SERVER['VP_IPFS_GATEWAY_URL']);
            } else {
                $_SERVER['VP_IPFS_GATEWAY_URL'] = $savedVpServer;
            }
        }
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
