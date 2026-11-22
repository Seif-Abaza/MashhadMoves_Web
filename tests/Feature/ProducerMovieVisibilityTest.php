<?php

namespace Tests\Feature;

use App\Http\Controllers\Producer\VideoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class ProducerMovieVisibilityTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        $migration = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $migration->up();
    }

    public function test_producer_cannot_show_a_pending_or_rejected_movie(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 1, 'name' => 'Pending movie', 'producer_id' => 5, 'status' => 0, 'approval' => 0,
        ]);

        $controller = new VideoController();

        $response = $controller->changeStatus(Request::create('/', 'GET', ['id' => 1]));
        $this->assertSame(400, $response->getData(true)['status']);
        $this->assertSame(0, (int) DB::table('tbl_video')->where('id', 1)->value('status'));

        DB::table('tbl_video')->where('id', 1)->update(['approval' => 2]);

        $response = $controller->changeStatus(Request::create('/', 'GET', ['id' => 1]));
        $this->assertSame(400, $response->getData(true)['status']);
        $this->assertSame(0, (int) DB::table('tbl_video')->where('id', 1)->value('status'));
    }

    public function test_producer_can_toggle_an_approved_movie(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 2, 'name' => 'Approved movie', 'producer_id' => 5, 'status' => 0, 'approval' => 1,
        ]);

        $response = (new VideoController())->changeStatus(Request::create('/', 'GET', ['id' => 2]));

        $this->assertSame(200, $response->getData(true)['status']);
        $this->assertSame(1, (int) DB::table('tbl_video')->where('id', 2)->value('status'));
    }
}
