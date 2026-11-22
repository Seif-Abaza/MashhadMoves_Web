<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VideoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class AdminContentLibraryColumnTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        $migration = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $migration->up();
    }

    public function test_approval_column_is_rendered_before_status(): void
    {
        DB::table('tbl_type')->insert(['id' => 1, 'type' => 1, 'name' => 'Movies', 'status' => 1]);
        DB::table('tbl_video')->insert([
            'id' => 1, 'name' => 'Pending movie', 'type_id' => 1, 'producer_id' => 5,
            'status' => 0, 'approval' => 0, 'video_upload_type' => 'youtube',
        ]);

        $response = (new VideoController())->index(Request::create('/', 'GET', [
            'draw' => 1, 'start' => 0, 'length' => 10,
        ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']), 1);

        $json = json_decode($response->getContent(), true);
        $this->assertIsArray($json, 'Response: ' . $response->getContent());
        $this->assertArrayHasKey('data', $json, 'Response: ' . $response->getContent());
        $this->assertStringContainsString('Pending', $json['data'][0]['approval']);

        // Column order in the page is defined by the Blade header and DataTables config.
        $blade = file_get_contents(resource_path('views/admin/video/index.blade.php'));
        $this->assertLessThan(
            strpos($blade, "__('label.status')"),
            strpos($blade, "__('label.approval')")
        );
        $this->assertLessThan(
            strpos($blade, "data: 'status'"),
            strpos($blade, "data: 'approval'")
        );
    }
}
