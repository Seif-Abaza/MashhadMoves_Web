<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Video;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class MovieApprovalSchemaTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    public function test_existing_live_movies_are_backfilled_to_approved(): void
    {
        DB::table('tbl_video')->insert([
            ['id' => 1, 'name' => 'Live movie', 'status' => 1, 'producer_id' => 5],
            ['id' => 2, 'name' => 'Hidden movie', 'status' => 0, 'producer_id' => 5],
        ]);

        $migration = require database_path('migrations/2026_11_22_000000_add_approval_to_tbl_video.php');
        $migration->up();

        $this->assertSame(Video::APPROVAL_APPROVED, (int) DB::table('tbl_video')->where('id', 1)->value('approval'));
        $this->assertSame(Video::APPROVAL_PENDING, (int) DB::table('tbl_video')->where('id', 2)->value('approval'));
    }

    public function test_app_user_scope_excludes_producer_notifications(): void
    {
        $migration = require database_path('migrations/2026_11_22_000001_add_recipient_to_tbl_notification.php');
        $migration->up();

        DB::table('tbl_notification')->insert([
            ['id' => 1, 'title' => 'Global', 'message' => 'Body', 'storage_type' => 1, 'image' => '', 'producer_id' => 0, 'is_read' => 0],
            ['id' => 2, 'title' => 'Producer rejection', 'message' => 'Body', 'storage_type' => 1, 'image' => '', 'producer_id' => 5, 'is_read' => 0],
        ]);

        $this->assertSame([1], Notification::forAppUsers()->pluck('id')->all());
        $this->assertSame([2], Notification::forProducer(5)->pluck('id')->all());
    }
}
