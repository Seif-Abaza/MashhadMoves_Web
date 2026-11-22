<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VideoController;
use App\Models\Admin;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class MovieApprovalSchemaRegressionTest extends TestCase
{
    use CreatesMinimalContentSchema;

    private function ajaxIndexRequest(): Request
    {
        return Request::create('/admin/video/1', 'GET', [
            'draw' => 1, 'start' => 0, 'length' => 10,
        ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    /**
     * Regression for the reported error on /admin/video/1:
     * "SQLSTATE[42S22] Unknown column 'approval' in 'SELECT'".
     * The controller selects `approval`; without the migration the page 500s.
     */
    public function test_video_index_requires_the_approval_migration_and_works_once_applied(): void
    {
        $this->createMinimalContentSchema();

        DB::table('tbl_type')->insert(['id' => 1, 'type' => 1, 'name' => 'Movies', 'status' => 1]);

        $this->assertFalse(Schema::hasColumn('tbl_video', 'approval'));

        $before = json_decode(
            (new VideoController())->index($this->ajaxIndexRequest(), 1)->getContent(),
            true
        );
        $this->assertStringContainsString('Unknown column', $before['error']);
        $this->assertStringContainsString('approval', $before['error']);

        $migration = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('tbl_video', 'approval'));

        $response = (new VideoController())->index($this->ajaxIndexRequest(), 1);
        $json = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('data', $json, 'Response: ' . $response->getContent());
        $this->assertArrayNotHasKey('errors', $json);
    }

    /**
     * Fresh installs import db/dt_live.sql instead of running feature migrations,
     * so the base schema must carry the new columns too.
     */
    public function test_install_dump_declares_movie_approval_columns(): void
    {
        $sql = file_get_contents(base_path('db/dt_live.sql'));

        $this->assertStringContainsString("`approval` tinyint UNSIGNED NOT NULL DEFAULT '0'", $sql);
        $this->assertStringContainsString("`producer_id` int UNSIGNED NOT NULL DEFAULT '0'", $sql);
        $this->assertStringContainsString("`is_read` tinyint UNSIGNED NOT NULL DEFAULT '0'", $sql);
        $this->assertStringContainsString('KEY `is_read` (`is_read`)', $sql);
    }

    /**
     * Guards against the deployment half of the bug: code shipped while the
     * migrations were still pending in the configured application database.
     */
    public function test_application_database_has_all_movie_approval_columns(): void
    {
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        $this->assertTrue(
            Schema::hasColumn('tbl_video', 'approval'),
            "tbl_video.approval is missing in {$database} — run php artisan migrate"
        );
        $this->assertTrue(
            Schema::hasColumn('tbl_notification', 'producer_id'),
            "tbl_notification.producer_id is missing in {$database} — run php artisan migrate"
        );
        $this->assertTrue(
            Schema::hasColumn('tbl_notification', 'is_read'),
            "tbl_notification.is_read is missing in {$database} — run php artisan migrate"
        );
        $this->assertTrue(
            Schema::hasIndex('tbl_notification', 'tbl_notification_is_read_index'),
            "tbl_notification.is_read index is missing in {$database} — run php artisan migrate"
        );
    }

    /**
     * Hits the exact reported URL with a full-access admin session.
     */
    public function test_admin_video_page_loads_for_authenticated_admin(): void
    {
        $admin = Admin::where('role_id', 0)->where('status', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('No full-access admin account exists in the application database.');
        }

        $this->actingAs($admin, 'admin')
            ->get(route('admin.video.index', ['type_id' => 1]))
            ->assertOk();
    }
}
