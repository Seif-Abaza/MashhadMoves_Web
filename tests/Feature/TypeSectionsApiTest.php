<?php

namespace Tests\Feature;

use App\Models\Type;
use Illuminate\Foundation\Testing\TestCase;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class TypeSectionsApiTest extends TestCase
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

    public function test_type_sections_returns_only_active_types_with_whitelisted_fields(): void
    {
        Type::create([
            'name' => 'Movies', 'type' => 1, 'sort_order' => 1, 'status' => 1,
        ]);
        Type::create([
            'name' => 'Shorts', 'type' => 8, 'sort_order' => 2, 'status' => 1,
        ]);
        Type::create([
            'name' => 'Hidden', 'type' => 2, 'sort_order' => 3, 'status' => 0,
        ]);

        $response = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/type/sections');

        $response->assertOk();
        $response->assertJsonPath('status', 200);
        $result = $response->json('result');

        $this->assertCount(2, $result);
        $this->assertSame('Movies', $result[0]['name']);
        $this->assertSame(1, $result[0]['type']);
        $this->assertArrayHasKey('icon', $result[0]);
        $this->assertArrayHasKey('sort_order', $result[0]);
        $this->assertArrayNotHasKey('status', $result[0]);
        $this->assertArrayNotHasKey('storage_type', $result[0]);
        $this->assertArrayNotHasKey('created_at', $result[0]);
    }

    public function test_type_sections_returns_not_found_when_no_active_types(): void
    {
        $response = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/type/sections');

        $response->assertOk();
        $response->assertJsonPath('status', 400);
    }
}
