<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

final class LandingPageAdminViewTest extends TestCase
{
    use CreatesApplication;

    public function test_app_setting_blade_has_the_landing_tab(): void
    {
        $blade = (string) file_get_contents(resource_path('views/admin/app_setting/index.blade.php'));

        $this->assertStringContainsString('id="landing-tab"', $blade);
        $this->assertStringContainsString('id="landing"', $blade);
        $this->assertStringContainsString('landing_setting', $blade);
        $this->assertStringContainsString('landing_media', $blade);
        $this->assertStringContainsString('admin.appsetting.landing', $blade);
    }

    public function test_landing_labels_exist_in_both_locales(): void
    {
        $english = require resource_path('lang/en/label.php');
        $arabic = require resource_path('lang/ar/label.php');

        foreach (['landing_page_settings', 'landing_general_seo', 'landing_hero', 'landing_media', 'landing_reset_default', 'landing_remove'] as $key) {
            $this->assertArrayHasKey($key, $english, "Missing EN label.{$key}");
            $this->assertArrayHasKey($key, $arabic, "Missing AR label.{$key}");
        }
    }
}
