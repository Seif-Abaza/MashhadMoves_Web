<?php

namespace Tests\Feature;

use App\Models\LandingPageSetting;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;
use Tests\Support\CreatesLandingSchema;

final class LandingPageViewTest extends TestCase
{
    use CreatesApplication, CreatesLandingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createLandingSchema();
    }

    public function test_root_renders_the_landing_page(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Mashhadd', $html);
    }

    public function test_login_routes_remain_intact(): void
    {
        $this->assertStringContainsString('admin/login', route('admin.login'));
        $this->assertStringContainsString('producer/login', route('producer.login'));
    }

    public function test_landing_nav_points_to_admin_and_producer_login(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('admin/login', $html);
        $this->assertStringContainsString('producer/login', $html);
    }

    public function test_landing_reflects_an_overridden_setting(): void
    {
        LandingPageSetting::create(['key' => 'hero_title', 'value' => 'MY BRAND']);
        landing_cache_forget();

        $this->get('/')->assertOk()->assertSee('MY BRAND');
    }

    public function test_blade_uses_asset_helper_for_style_css(): void
    {
        $blade = (string) file_get_contents(resource_path('views/landing_page/landing.blade.php'));

        $this->assertStringContainsString("asset('landing_page/style.css')", $blade);
        $this->assertStringNotContainsString('href="assets/style.css"', $blade);
    }
}
