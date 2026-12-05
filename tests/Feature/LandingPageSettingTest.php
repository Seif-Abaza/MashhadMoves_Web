<?php

namespace Tests\Feature;

use App\Models\LandingPageSetting;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;
use Tests\Support\CreatesLandingSchema;

final class LandingPageSettingTest extends TestCase
{
    use CreatesApplication, CreatesLandingSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createLandingSchema();
    }

    public function test_config_holds_the_verbatim_index_default(): void
    {
        $this->assertSame('Mashhadd | مشهد', config('landing_page.defaults.seo_title'));
        $this->assertSame('https://apps.apple.com/', config('landing_page.defaults.store_ios_url'));
    }

    public function test_landing_setting_returns_default_when_table_is_empty(): void
    {
        $this->assertSame('Mashhadd | مشهد', landing_setting('seo_title'));
    }

    public function test_landing_setting_returns_the_db_value_after_cache_forget(): void
    {
        LandingPageSetting::create(['key' => 'seo_title', 'value' => 'Custom']);

        landing_cache_forget();

        $this->assertSame('Custom', landing_setting('seo_title'));
    }

    public function test_landing_setting_falls_back_to_explicit_default_for_unknown_key(): void
    {
        $this->assertSame('Fallback', landing_setting('totally_unknown_key', 'Fallback'));
    }

    public function test_landing_media_url_uses_default_asset_when_unset(): void
    {
        $this->assertSame(
            asset('landing_page/images/default.jpg'),
            landing_media_url('media_hero_image', 'landing_page/images/default.jpg')
        );
    }

    public function test_landing_media_url_uses_stored_file_when_set(): void
    {
        LandingPageSetting::create(['key' => 'media_hero_image', 'value' => 'a.png']);
        landing_cache_forget();

        $this->assertSame(
            Storage::disk('public')->url('landing_page/a.png'),
            landing_media_url('media_hero_image')
        );
        $this->assertNotSame(
            asset('landing_page/images/default.jpg'),
            landing_media_url('media_hero_image', 'landing_page/images/default.jpg')
        );
    }

    public function test_setting_value_with_special_characters_round_trips(): void
    {
        LandingPageSetting::create(['key' => 'footer_copyright', 'value' => "O'Brien's © · café"]);
        landing_cache_forget();

        $this->assertSame("O'Brien's © · café", landing_setting('footer_copyright'));
    }

    public function test_empty_value_falls_back_to_default(): void
    {
        LandingPageSetting::create(['key' => 'seo_title', 'value' => '']);
        landing_cache_forget();

        $this->assertSame('Mashhadd | مشهد', landing_setting('seo_title'));
    }
}
