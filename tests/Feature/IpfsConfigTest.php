<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class IpfsConfigTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();
    }

    private function apiHeaders(): array
    {
        return ['Api-Token' => env('API_TOKEN')];
    }

    public function test_ipfs_config_endpoint_exposes_every_env_backed_value(): void
    {
        $response = $this->withHeaders($this->apiHeaders())
            ->getJson('/api/ipfs/config');

        $response->assertOk();
        $response->assertJsonPath('status', 200);

        foreach (config('ipfs.keys') as $key) {
            $response->assertJsonStructure([$key]);
        }

        $response->assertJsonPath(
            'ipfs_api_url',
            config('ipfs.defaults.ipfs_api_url')
        );
        $response->assertJsonPath(
            'ipfs_gateway_path',
            config('ipfs.defaults.ipfs_gateway_path')
        );
        $response->assertJsonPath(
            'vp_kubo_repo',
            config('ipfs.defaults.vp_kubo_repo')
        );
    }

    public function test_admin_value_overrides_env_default(): void
    {
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'ipfs_gateway_url'],
            ['value' => 'https://custom.example/ipfs-gateway']
        );

        $response = $this->withHeaders($this->apiHeaders())
            ->getJson('/api/ipfs/config');

        $response->assertOk();
        $response->assertJsonPath(
            'ipfs_gateway_url',
            'https://custom.example/ipfs-gateway'
        );
    }

    public function test_general_setting_also_exposes_all_ipfs_keys(): void
    {
        $response = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/general_setting', []);

        $response->assertOk();
        $response->assertJsonPath('status', 200);

        $keys = array_column($response->json('result'), 'key');
        foreach (config('ipfs.keys') as $key) {
            $this->assertContains($key, $keys);
        }
    }

    public function test_admin_app_setting_has_ipfs_tab_after_storage(): void
    {
        $blade = file_get_contents(resource_path('views/admin/app_setting/index.blade.php'));

        $this->assertStringContainsString('href="#ipfs"', $blade);
        $this->assertStringContainsString('id="ipfs"', $blade);
        $this->assertStringContainsString('onclick="saveIpfs()"', $blade);
        $this->assertLessThan(
            strpos($blade, 'href="#ipfs"'),
            strpos($blade, 'href="#awss3"')
        );
        $this->assertLessThan(
            strpos($blade, 'id="ipfs"'),
            strpos($blade, 'id="awss3"')
        );
    }

    public function test_ipfs_save_route_is_registered(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('admin.appsetting.ipfs')
        );
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('api.ipfs.config')
        );
    }

    public function test_save_ipfs_persists_only_submitted_keys(): void
    {
        $controller = new \App\Http\Controllers\Admin\AppSettingController();
        $service = app(\App\Services\IpfsConfigService::class);

        $response = $controller->saveIpfs(
            \Illuminate\Http\Request::create('/', 'POST', [
                'ipfs_gateway_url' => 'https://saved.example/vp-ipfs',
                'ipfs_id' => 'peer-123',
            ]),
            $service
        );

        $this->assertSame(200, json_decode($response->getContent(), true)['status']);
        $this->assertSame(
            'https://saved.example/vp-ipfs',
            DB::table('tbl_general_setting')->where('key', 'ipfs_gateway_url')->value('value')
        );
        $this->assertSame(
            'peer-123',
            DB::table('tbl_general_setting')->where('key', 'ipfs_id')->value('value')
        );
        $this->assertNull(
            DB::table('tbl_general_setting')->where('key', 'ipfs_public_key')->value('value')
        );
    }

    public function test_save_ipfs_rejects_non_url_values(): void
    {
        $controller = new \App\Http\Controllers\Admin\AppSettingController();
        $service = app(\App\Services\IpfsConfigService::class);

        $response = $controller->saveIpfs(
            \Illuminate\Http\Request::create('/', 'POST', [
                'ipfs_gateway_url' => 'javascript:alert(1)',
            ]),
            $service
        );

        $this->assertSame(400, json_decode($response->getContent(), true)['status']);
    }

    public function test_app_setting_page_renders_the_ipfs_tab(): void
    {
        $admin = \App\Models\Admin::where('role_id', 0)->where('status', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('No full-access admin account exists in the application database.');
        }

        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'app_logo'], ['value' => '']
        );
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'app_logo_storage_type'], ['value' => '1']
        );
        DB::table('tbl_storage_setting')->updateOrInsert(
            ['key' => 'storage_type'], ['value' => '1']
        );

        $this->actingAs($admin, 'admin');

        $response = $this->get(route('admin.appsetting'));
        $html = $response->getContent();
        $this->assertStringContainsString('href="#ipfs"', $html);
        $this->assertStringContainsString('id="ipfs"', $html);
        $this->assertStringContainsString('name="ipfs_gateway_url"', $html);
        $this->assertStringContainsString('onclick="saveIpfs()"', $html);
    }
}
