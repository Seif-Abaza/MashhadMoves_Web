<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Cast;
use App\Models\Channel;
use App\Models\Language;
use App\Models\Producer;
use App\Models\Type;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

class ProducerApiLookupTest extends TestCase
{
    use CreatesProducerApiSchema;

    private string $token;

    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        // Production tbl_type has sort_order. The shared test schema now
        // includes it, but keep this defensive for older schema variants.
        if (! Schema::hasColumn('tbl_type', 'sort_order')) {
            Schema::table('tbl_type', function ($table) {
                $table->unsignedInteger('sort_order')->default(0);
            });
        }

        // Common::getImage() consults panel placeholders via Setting_Data().
        Schema::dropIfExists('tbl_general_setting');
        Schema::create('tbl_general_setting', function ($table) {
            $table->increments('id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
        });
        foreach (['normal', 'profile', 'landscape', 'portrait'] as $type) {
            DB::table('tbl_general_setting')->insert([
                'key' => 'panel_' . $type . '_no_img',
                'value' => 'missing-' . $type . '.png',
            ]);
        }

        config()->set('app.image_url', 'https://cdn.example.test/storage/app/public/');
        Storage::fake('public');
        Storage::disk('public')->put('category/hero.png', 'image');
        Storage::disk('public')->put('language/english.png', 'image');
        Storage::disk('public')->put('cast/actor.png', 'image');

        // Lookup responses are cached; every test starts from a cold cache.
        Cache::flush();

        $this->producer = Producer::create([
            'user_name' => 'studio',
            'full_name' => 'Studio Owner',
            'email' => 'prod@example.test',
            'status' => 1,
        ]);
        $this->token = $this->producer->createToken('studio', ['producer:upload'])->plainTextToken;
    }

    /**
     * GET a named lookup with the producer token.
     */
    private function lookup(string $routeName, array $query = [])
    {
        $url = route($routeName);
        if ($query) {
            $url .= '?' . http_build_query($query);
        }

        return $this->withToken($this->token)->getJson($url);
    }

    public function test_lookups_use_the_same_token_protection_as_other_producer_endpoints(): void
    {
        $this->getJson(route('producer.api.types'))->assertUnauthorized();

        $wrongAbility = $this->producer->createToken('wrong-ability', ['read'])->plainTextToken;
        $this->withToken($wrongAbility)->getJson(route('producer.api.types'))->assertForbidden();

        $this->producer->update(['status' => 0]);
        $this->withToken($this->token)->getJson(route('producer.api.types'))->assertForbidden();
    }

    public function test_lookups_return_only_active_items_in_web_order(): void
    {
        // Types: sort_order asc (as on the web create page / get_type API).
        Type::create(['name' => 'Movies', 'type' => 1, 'sort_order' => 3, 'status' => 1]);
        Type::create(['name' => 'Kids', 'type' => 7, 'sort_order' => 1, 'status' => 1]);
        Type::create(['name' => 'TVShow', 'type' => 2, 'sort_order' => 2, 'status' => 1]);
        Type::create(['name' => 'Hidden type', 'type' => 5, 'sort_order' => 0, 'status' => 0]);

        // Channels: latest() = created_at desc.
        Channel::create(['name' => 'Older channel', 'status' => 1, 'created_at' => now()->subDays(3), 'updated_at' => now()]);
        Channel::create(['name' => 'Newer channel', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Channel::create(['name' => 'Hidden channel', 'status' => 0, 'created_at' => now()->addDay(), 'updated_at' => now()]);

        // Categories and languages: sort_order asc.
        foreach (['category' => Category::class, 'language' => Language::class] as $model) {
            $model::create(['name' => 'Third', 'image' => 'hero.png', 'storage_type' => 1, 'sort_order' => 3, 'status' => 1]);
            $model::create(['name' => 'First', 'image' => 'hero.png', 'storage_type' => 1, 'sort_order' => 1, 'status' => 1]);
            $model::create(['name' => 'Second', 'image' => 'hero.png', 'storage_type' => 1, 'sort_order' => 2, 'status' => 1]);
            $model::create(['name' => 'Hidden', 'image' => 'hero.png', 'storage_type' => 1, 'sort_order' => 0, 'status' => 0]);
        }

        // Casts: insertion (DB) order, no sort_order column involved.
        Cast::create(['name' => 'First cast', 'type' => 'Actor', 'image' => 'actor.png', 'storage_type' => 1, 'status' => 1]);
        Cast::create(['name' => 'Second cast', 'type' => 'Director', 'image' => 'actor.png', 'storage_type' => 1, 'status' => 1]);
        Cast::create(['name' => 'Hidden cast', 'type' => 'Actor', 'image' => 'actor.png', 'storage_type' => 1, 'status' => 0]);

        $names = fn (string $route): array => array_column($this->lookup($route)->assertOk()->json('data'), 'name');

        $this->assertSame(['Kids', 'TVShow', 'Movies'], $names('producer.api.types'));
        $this->assertSame(['Newer channel', 'Older channel'], $names('producer.api.channels'));
        $this->assertSame(['First', 'Second', 'Third'], $names('producer.api.categories'));
        $this->assertSame(['First', 'Second', 'Third'], $names('producer.api.languages'));
        $this->assertSame(['First cast', 'Second cast'], $names('producer.api.casts'));
    }

    public function test_lookups_expose_only_documented_fields(): void
    {
        Type::create(['name' => 'Movies', 'type' => 1, 'sort_order' => 1, 'status' => 1]);
        Channel::create(['name' => 'News', 'status' => 1]);
        Category::create(['name' => 'Action', 'image' => 'hero.png', 'storage_type' => 1, 'sort_order' => 1, 'status' => 1]);
        Language::create(['name' => 'English', 'image' => 'english.png', 'storage_type' => 1, 'sort_order' => 1, 'status' => 1]);
        Cast::create(['name' => 'Alice Actor', 'type' => 'Actor', 'image' => 'actor.png', 'storage_type' => 1, 'status' => 1]);
        Cast::create(['name' => 'Bob Actor', 'type' => 'Actor', 'image' => '', 'storage_type' => 1, 'status' => 1]);

        $expectedKeys = [
            'producer.api.types' => ['id', 'name', 'type'],
            'producer.api.channels' => ['id', 'name'],
            'producer.api.categories' => ['id', 'name', 'image'],
            'producer.api.languages' => ['id', 'name', 'image'],
            'producer.api.casts' => ['id', 'name', 'type', 'image'],
        ];

        foreach ($expectedKeys as $route => $keys) {
            $response = $this->lookup($route)->assertOk();
            $this->assertSame(['status', 'data'], array_keys($response->json()), 'Envelope has no extra columns.');
            $this->assertSame(200, $response->json('status'));
            $data = $response->json('data');
            $this->assertNotEmpty($data);
            $this->assertSame($keys, array_keys($data[0]));
        }

        $categories = $this->lookup('producer.api.categories')->json('data');
        $this->assertSame('https://cdn.example.test/storage/app/public/category/hero.png', $categories[0]['image']);

        $languages = $this->lookup('producer.api.languages')->json('data');
        $this->assertSame('https://cdn.example.test/storage/app/public/language/english.png', $languages[0]['image']);

        $casts = $this->lookup('producer.api.casts')->json('data');
        $this->assertSame('https://cdn.example.test/storage/app/public/cast/actor.png', $casts[0]['image']);
        $this->assertStringStartsWith('http', $casts[1]['image'], 'Placeholder image must be a full URL.');
        $this->assertStringEndsWith('/assets/imgs/profile.png', $casts[1]['image'], 'Cast uses the profile image type.');

        // ?search= filters by name only.
        $filtered = $this->lookup('producer.api.casts', ['search' => 'Ali'])->assertOk()->json('data');
        $this->assertSame(['Alice Actor'], array_column($filtered, 'name'));

        // Default is all active casts, but the hard cap is 5000.
        $rows = [];
        for ($i = 1; $i <= 5002; $i++) {
            $rows[] = [
                'name' => 'Filler ' . $i,
                'type' => 'Actor',
                'image' => 'actor.png',
                'storage_type' => 1,
                'status' => 1,
            ];
        }
        DB::table('tbl_cast')->insert($rows);

        // The 60-second cache already holds the pre-insert response; model an
        // expiry before checking the cap again.
        Cache::flush();

        $this->assertCount(5000, $this->lookup('producer.api.casts')->json('data'));
        $this->assertCount(5000, $this->lookup('producer.api.casts', ['per_page' => 99999])->json('data'));
        $this->assertCount(2, $this->lookup('producer.api.casts', ['per_page' => 2])->json('data'));
    }
}
