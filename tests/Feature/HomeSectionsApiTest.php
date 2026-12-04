<?php

namespace Tests\Feature;

use App\Models\Home_Section;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class HomeSectionsApiTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
        \Illuminate\Support\Facades\DB::table('tbl_general_setting')->insert([
            'key' => 'parent_control_status', 'value' => '0',
        ]);
    }

    public function test_home_sections_returns_whitelisted_fields_in_sort_order(): void
    {
        Home_Section::create([
            'is_home_screen' => 1,
            'video_type' => 3,
            'section_type' => 1,
            'type_id' => 0,
            'title' => 'Second Section',
            'short_title' => 'Second',
            'screen_layout' => 'landscape',
            'content_ids' => '',
            'no_of_content' => 5,
            'view_all' => 1,
            'is_title' => 1,
            'sort_order' => 2,
            'status' => 1,
        ]);
        Home_Section::create([
            'is_home_screen' => 1,
            'video_type' => 3,
            'section_type' => 1,
            'type_id' => 0,
            'title' => 'First Section',
            'short_title' => '',
            'screen_layout' => 'portrait',
            'content_ids' => '',
            'no_of_content' => 3,
            'view_all' => 0,
            'is_title' => 0,
            'sort_order' => 1,
            'status' => 1,
        ]);
        Home_Section::create([
            'is_home_screen' => 1,
            'video_type' => 3,
            'section_type' => 1,
            'type_id' => 0,
            'title' => 'Inactive',
            'short_title' => '',
            'screen_layout' => 'portrait',
            'content_ids' => '',
            'sort_order' => 3,
            'status' => 0,
        ]);

        $response = $this->postJson('/api/home/sections', [
            'is_home_screen' => 1,
            'type_id' => 0,
            'page_no' => 1,
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 200);
        $result = $response->json('result');

        $this->assertCount(2, $result);
        $this->assertSame('First Section', $result[0]['title']);
        $this->assertSame('Second', $result[1]['short_title']);
        $this->assertSame('landscape', $result[1]['screen_layout']);

        // Whitelisted keys only.
        foreach (['id', 'title', 'short_title', 'screen_layout', 'video_type',
            'sub_video_type', 'type_id', 'section_type', 'no_of_content',
            'view_all', 'is_title', 'sort_order', 'items'] as $key) {
            $this->assertArrayHasKey($key, $result[0]);
        }
        foreach (['status', 'content_ids', 'category_id', 'created_at',
            'updated_at', 'storage_type'] as $key) {
            $this->assertArrayNotHasKey($key, $result[0]);
        }
    }

    public function test_home_sections_returns_not_found_when_no_active_sections(): void
    {
        $response = $this->postJson('/api/home/sections', [
            'is_home_screen' => 1,
            'type_id' => 0,
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 400);
    }
}
