<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;

final class BroadcastConfigTest extends TestCase
{
    use CreatesApplication;

    public function test_reverb_is_the_configured_broadcast_driver(): void
    {
        $config = file_get_contents(config_path('broadcasting.php'));
        $env = file_get_contents(base_path('.env'));

        $this->assertStringContainsString("env('BROADCAST_DRIVER', 'reverb')", $config);
        $this->assertStringContainsString('BROADCAST_DRIVER=reverb', $env);
        $this->assertNotNull(config('broadcasting.connections.reverb'));
    }

    public function test_broadcast_authorization_route_is_registered(): void
    {
        $route = \Illuminate\Support\Facades\Route::getRoutes()->match(
            \Illuminate\Http\Request::create('/broadcasting/auth', 'POST')
        );

        $this->assertSame('broadcasting/auth', $route->uri());
        $this->assertContains('POST', $route->methods());
    }

    public function test_env_example_documents_reverb_and_echo_keys(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('REVERB_APP_ID=', $env);
        $this->assertStringContainsString('MIX_REVERB_APP_KEY=', $env);
        $this->assertStringContainsString('MIX_REVERB_HOST=', $env);
        $this->assertStringContainsString('MIX_REVERB_PORT=', $env);
        $this->assertStringContainsString('MIX_REVERB_SCHEME=', $env);
    }
}
