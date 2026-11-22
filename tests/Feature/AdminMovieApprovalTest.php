<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VideoController;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class AdminMovieApprovalTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        foreach ([
            '2026_11_22_000000_add_approval_to_tbl_video.php',
            '2026_11_22_000001_add_recipient_to_tbl_notification.php',
        ] as $migration) {
            $instance = require database_path('migrations/' . $migration);
            $instance->up();
        }
    }

    public function test_approve_publishes_and_reject_hides_and_notifies(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 1, 'name' => 'Producer movie', 'producer_id' => 5, 'status' => 0, 'approval' => 0,
        ]);

        $controller = new VideoController();

        $this->assertSame(200, $controller->approve(1)->getData(true)['status']);
        $this->assertSame(1, (int) DB::table('tbl_video')->where('id', 1)->value('status'));
        $this->assertSame(1, (int) DB::table('tbl_video')->where('id', 1)->value('approval'));

        $response = $controller->reject(1);

        $this->assertSame(200, $response->getData(true)['status']);
        $this->assertSame(2, (int) DB::table('tbl_video')->where('id', 1)->value('approval'));
        $this->assertSame(0, (int) DB::table('tbl_video')->where('id', 1)->value('status'));

        $notification = DB::table('tbl_notification')->where('producer_id', 5)->first();
        $this->assertNotNull($notification);
        $this->assertSame(0, (int) $notification->is_read);
        $this->assertStringContainsString('Producer movie', $notification->message);
        $this->assertSame(1, (int) $notification->storage_type);
        $this->assertSame('', $notification->image);
    }

    public function test_approve_and_reject_reject_invalid_transitions(): void
    {
        DB::table('tbl_video')->insert([
            'id' => 2, 'name' => 'Approved movie', 'producer_id' => 5, 'status' => 1, 'approval' => 1,
        ]);
        DB::table('tbl_video')->insert([
            'id' => 3, 'name' => 'Rejected movie', 'producer_id' => 5, 'status' => 0, 'approval' => 2,
        ]);

        $controller = new VideoController();

        $this->assertSame(400, $controller->approve(2)->getData(true)['status']);
        $this->assertSame(400, $controller->reject(3)->getData(true)['status']);
        $this->assertSame(400, $controller->approve(999)->getData(true)['status']);
    }
}
