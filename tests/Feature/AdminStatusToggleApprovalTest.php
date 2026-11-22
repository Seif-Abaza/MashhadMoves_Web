<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ProducerController;
use App\Http\Controllers\Admin\VideoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class AdminStatusToggleApprovalTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        $migration = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $migration->up();
    }

    public function test_admin_cannot_publish_unapproved_movie_via_video_status_toggle(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 1, 'name' => 'Pending', 'type_id' => 1, 'producer_id' => 5,
            'status' => 0, 'approval' => 0,
        ]);

        $response = (new VideoController())->changeStatus(Request::create('/', 'GET', ['id' => 1]));

        $this->assertSame(400, $response->getData(true)['status']);
        $this->assertSame(0, (int) DB::table('tbl_video')->where('id', 1)->value('status'));
    }

    public function test_admin_cannot_publish_unapproved_movie_via_producer_content_toggle(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 2, 'name' => 'Rejected', 'type_id' => 1, 'producer_id' => 5,
            'status' => 0, 'approval' => 2,
        ]);

        $response = (new ProducerController())->changeStatus(Request::create('/', 'GET', [
            'content_type' => 1, 'id' => 2,
        ]));

        $this->assertSame(400, $response->getData(true)['status']);
        $this->assertSame(0, (int) DB::table('tbl_video')->where('id', 2)->value('status'));
    }
}
