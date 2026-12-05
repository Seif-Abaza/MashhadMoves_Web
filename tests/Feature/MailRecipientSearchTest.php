<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailRecipientSearchTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_admin', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
        });
        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
        });

        $this->admin = Admin::create(['user_name' => 'admin-one', 'full_name' => 'Admin One', 'email' => 'admin@example.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'producer-one', 'full_name' => 'Producer One', 'email' => 'producer@example.com', 'status' => 1]);
    }

    public function test_admin_search_returns_admins_and_producers(): void
    {
        $results = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/mail/recipients?q=one')
            ->assertOk()
            ->json('recipients');

        $types = collect($results)->pluck('type')->unique()->values()->all();
        sort($types);
        $this->assertSame(['admin', 'producer'], $types);
    }

    public function test_producer_search_also_returns_admins_option_a(): void
    {
        $results = $this->actingAs($this->producer, 'producer')
            ->getJson('/producer/mail/recipients?q=admin')
            ->assertOk()
            ->json('recipients');

        $this->assertNotEmpty($results);
        $this->assertSame('admin', $results[0]['type']);
    }

    public function test_search_is_case_insensitive_and_capped_at_twenty(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Producer::create(['user_name' => 'bulk-'.$i, 'full_name' => 'Bulk Producer '.$i, 'email' => "bulk{$i}@example.com", 'status' => 1]);
        }

        $results = $this->actingAs($this->admin, 'admin')
            ->getJson('/admin/mail/recipients?q=BULK')
            ->assertOk()
            ->json('recipients');

        $this->assertCount(20, $results);
        $this->assertSame('producer', $results[0]['type']);
    }
}
