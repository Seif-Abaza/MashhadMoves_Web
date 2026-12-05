<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\LandingPageSetting;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\CreatesApplication;
use Tests\Support\CreatesLandingSchema;

final class LandingPageAdminTest extends TestCase
{
    use CreatesApplication, CreatesLandingSchema;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createLandingSchema();
        Storage::fake('public');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);

        $this->admin = Admin::create([
            'user_name' => 'admin',
            'email' => 'admin@admin.com',
            'role_id' => 0,
            'status' => 1,
        ]);
    }

    private function postUpdate(array $payload)
    {
        return $this->actingAs($this->admin, 'admin')
            ->post(route('admin.appsetting.landing'), $payload, ['Accept' => 'application/json']);
    }

    public function test_update_saves_a_text_setting(): void
    {
        $this->postUpdate(['seo_title' => 'Hi'])->assertOk()->assertJson(['status' => 200]);

        $this->assertSame('Hi', landing_setting('seo_title'));
    }

    public function test_update_stores_an_image_and_deletes_the_replaced_file(): void
    {
        $this->postUpdate(['media_hero_image' => UploadedFile::fake()->image('hero.jpg')])->assertOk();
        $first = landing_setting('media_hero_image');
        Storage::disk('public')->assertExists('landing_page/'.$first);

        $this->postUpdate(['media_hero_image' => UploadedFile::fake()->image('hero2.jpg')])->assertOk();
        $second = landing_setting('media_hero_image');
        Storage::disk('public')->assertExists('landing_page/'.$second);
        Storage::disk('public')->assertMissing('landing_page/'.$first);
    }

    public function test_update_rejects_an_invalid_mime(): void
    {
        $this->postUpdate(['media_hero_image' => UploadedFile::fake()->create('x.txt', 10, 'text/plain')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('media_hero_image');
    }

    public function test_remove_media_clears_setting_and_deletes_file(): void
    {
        $this->postUpdate(['media_hero_image' => UploadedFile::fake()->image('hero.jpg')])->assertOk();
        $stored = landing_setting('media_hero_image');
        Storage::disk('public')->assertExists('landing_page/'.$stored);

        $this->postUpdate(['remove_media_hero_image' => 1])->assertOk();

        $this->assertNull(landing_setting('media_hero_image'));
        Storage::disk('public')->assertMissing('landing_page/'.$stored);
    }

    public function test_update_invalidates_the_settings_cache(): void
    {
        landing_setting('seo_title');
        $this->assertTrue(Cache::has('landing_page_settings'));

        $this->postUpdate(['seo_title' => 'New'])->assertOk();

        $this->assertFalse(Cache::has('landing_page_settings'));
    }

    public function test_clearing_a_text_field_falls_back_to_default(): void
    {
        LandingPageSetting::create(['key' => 'seo_title', 'value' => 'Custom']);
        landing_cache_forget();
        $this->assertSame('Custom', landing_setting('seo_title'));

        $this->postUpdate(['seo_title' => ''])->assertOk();

        $this->assertSame('Mashhadd | مشهد', landing_setting('seo_title'));
    }

    public function test_update_rejects_javascript_url_in_store_link(): void
    {
        $this->postUpdate(['store_ios_url' => 'javascript:alert(1)'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('store_ios_url');
    }
}
