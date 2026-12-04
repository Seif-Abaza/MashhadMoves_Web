<?php

namespace Tests\Feature;

use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesMinimalContentSchema;
use Tests\TestCase;

final class ProducerTelegramIdTest extends TestCase
{
    use CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('type')->nullable();
            $table->string('email')->nullable();
            $table->string('mobile_number')->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('storage_type')->default(1);
            $table->string('telegram_id')->nullable();
        });

        Schema::dropIfExists('tbl_cast');
        Schema::create('tbl_cast', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('storage_type')->default(1);
            $table->text('personal_info')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_user');
        Schema::create('tbl_user', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('email')->nullable();
            $table->string('mobile_number')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_user_crew_film');
        Schema::create('tbl_user_crew_film', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id')->default(0);
            $table->unsignedInteger('video_id')->default(0);
            $table->unsignedInteger('video_type')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_tv_show');
        Schema::create('tbl_tv_show', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('producer_id')->default(0);
            $table->text('cast_id')->nullable();
            $table->unsignedInteger('video_type')->default(0);
            $table->timestamps();
        });

        DB::table('tbl_producer')->insert([
            [
                'id' => 1,
                'user_name' => 'owner',
                'full_name' => 'Owner',
                'type' => 'Producer',
                'email' => 'owner@example.com',
                'mobile_number' => '1000000001',
                'status' => 1,
            ],
            [
                'id' => 2,
                'user_name' => 'other',
                'full_name' => 'Other',
                'type' => 'Producer',
                'email' => 'other@example.com',
                'mobile_number' => '1000000002',
                'status' => 1,
            ],
        ]);

        Auth::guard('producer')->login(Producer::findOrFail(1));
    }

    public function test_producer_can_save_a_numeric_telegram_id(): void
    {
        $response = $this->post(route('producer.profile.store'), [
            'id' => 1,
            'user_name' => 'owner',
            'full_name' => 'Owner',
            'type' => 'Producer',
            'email' => 'owner@example.com',
            'mobile_number' => '1000000001',
            'telegram_id' => '1743894073',
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('1743894073', DB::table('tbl_producer')->where('id', 1)->value('telegram_id'));
    }

    public function test_username_is_rejected_with_the_existing_ajax_error_shape(): void
    {
        $response = $this->post(route('producer.profile.store'), [
            'id' => 1,
            'user_name' => 'owner',
            'full_name' => 'Owner',
            'type' => 'Producer',
            'email' => 'owner@example.com',
            'mobile_number' => '1000000001',
            'telegram_id' => '@owner',
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('status', 400)
            ->assertJsonStructure(['status', 'errors']);

        $this->assertIsArray($response->json('errors'));
        $this->assertNotSame('@owner', DB::table('tbl_producer')->where('id', 1)->value('telegram_id'));
    }

    public function test_legacy_producer_without_type_can_save_telegram_id(): void
    {
        DB::table('tbl_producer')->where('id', 1)->update(['type' => null]);

        $response = $this->post(route('producer.profile.store'), [
            'id' => 1,
            'user_name' => 'owner',
            'full_name' => 'Owner',
            'email' => 'owner@example.com',
            'mobile_number' => '1000000001',
            'telegram_id' => '1743894073',
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('1743894073', DB::table('tbl_producer')->where('id', 1)->value('telegram_id'));
    }

    public function test_profile_save_ignores_client_supplied_foreign_id(): void
    {
        Auth::guard('producer')->login(Producer::findOrFail(2));

        $response = $this->post(route('producer.profile.store'), [
            'id' => 1,
            'user_name' => 'other',
            'full_name' => 'Other',
            'type' => 'Producer',
            'email' => 'other@example.com',
            'mobile_number' => '1000000002',
            'telegram_id' => '5555555555',
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('owner', DB::table('tbl_producer')->where('id', 1)->value('user_name'));
        $this->assertNull(DB::table('tbl_producer')->where('id', 1)->value('telegram_id'));
        $this->assertSame('5555555555', DB::table('tbl_producer')->where('id', 2)->value('telegram_id'));
    }
}
