<?php

namespace Tests\Feature;

use App\Http\Controllers\Producer\NotificationController;
use App\Models\Notification;
use App\Models\Producer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

class ProducerNotificationCenterTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        $migration = require database_path('migrations/2026_11_22_000001_add_recipient_to_tbl_notification.php');
        $migration->up();

        $producer = new Producer(['user_name' => 'Producer Five', 'status' => 1]);
        $producer->id = 5;
        Auth::guard('producer')->login($producer);
    }

    public function test_notifications_are_scoped_to_the_logged_in_producer(): void
    {
        DB::table('tbl_notification')->insert([
            ['id' => 1, 'title' => 'Mine', 'message' => 'Body', 'storage_type' => 1, 'image' => '', 'producer_id' => 5, 'is_read' => 0, 'status' => 1],
            ['id' => 2, 'title' => 'Other producer', 'message' => 'Body', 'storage_type' => 1, 'image' => '', 'producer_id' => 6, 'is_read' => 0, 'status' => 1],
            ['id' => 3, 'title' => 'App users', 'message' => 'Body', 'storage_type' => 1, 'image' => '', 'producer_id' => 0, 'is_read' => 0, 'status' => 1],
        ]);

        $this->assertSame([1], Notification::forProducer(5)->pluck('id')->all());
        $this->assertSame([3], Notification::forAppUsers()->pluck('id')->all());

        $controller = new NotificationController();

        // A producer cannot mark another producer's notification as read.
        $controller->read(2);
        $this->assertSame(0, (int) DB::table('tbl_notification')->where('id', 2)->value('is_read'));

        $controller->read(1);
        $this->assertSame(1, (int) DB::table('tbl_notification')->where('id', 1)->value('is_read'));

        $controller->readAll();
        $this->assertSame(1, (int) DB::table('tbl_notification')->where('id', 1)->value('is_read'));
        $this->assertSame(0, (int) DB::table('tbl_notification')->where('id', 2)->value('is_read'));
    }

    public function test_read_all_route_reaches_the_controller(): void
    {
        DB::table('tbl_notification')->insert([
            ['id' => 9, 'title' => 'Mine', 'message' => 'Body', 'storage_type' => 1,
             'image' => '', 'producer_id' => 5, 'is_read' => 0, 'status' => 1],
        ]);

        $this->post(route('producer.notification.read-all'))->assertOk();

        $this->assertSame(
            1,
            (int) DB::table('tbl_notification')->where('id', 9)->value('is_read'),
        );
    }

    public function test_notification_empty_state_uses_a_real_label(): void
    {
        $this->assertNotSame('label.data_not_found', __('label.data_not_found'));
        $blade = file_get_contents(resource_path('views/producer/notification/index.blade.php'));
        $this->assertStringContainsString("__('label.data_not_found')", $blade);
        $this->assertStringNotContainsString('label.no_data_found', $blade);
    }

    public function test_routes_and_notification_leak_fixes_are_in_place(): void
    {
        $this->assertTrue(Route::has('producer.notification.index'));
        $this->assertTrue(Route::has('producer.notification.read'));
        $this->assertTrue(Route::has('producer.notification.read-all'));

        $home = file_get_contents(app_path('Http/Controllers/Api/HomeController.php'));
        $this->assertStringContainsString('forAppUsers()', $home);

        $admin = file_get_contents(app_path('Http/Controllers/Admin/NotificationController.php'));
        $this->assertStringContainsString('forAppUsers()', $admin);

        $provider = file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('producer.layout.header', $provider);
    }
}
