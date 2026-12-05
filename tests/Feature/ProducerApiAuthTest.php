<?php

namespace Tests\Feature;

use App\Models\Producer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

class ProducerApiAuthTest extends TestCase
{
    use CreatesProducerApiSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        // Login throttling is keyed by email + IP; start every test clean.
        $ip = $this->app['request']->ip();
        foreach (['prod@example.test', 'user@example.test', 'nobody@example.test'] as $email) {
            RateLimiter::clear(md5('producer-login' . $email . '|' . $ip));
        }

        // A real non-producer account, used by the generic-failure test.
        Schema::dropIfExists('tbl_user');
        Schema::create('tbl_user', function ($table) {
            $table->increments('id');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
    }

    private function producer(array $attributes = []): Producer
    {
        return Producer::create(array_merge([
            'user_name' => 'studio',
            'full_name' => 'Studio Owner',
            'email' => 'prod@example.test',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ], $attributes));
    }

    private function credentials(string $email = 'prod@example.test', string $password = 'secret123'): array
    {
        return ['email' => $email, 'password' => $password];
    }

    public function test_login_succeeds_for_producer(): void
    {
        $producer = $this->producer();

        $response = $this->postJson(route('producer.api.login'), $this->credentials());

        $response->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonStructure(['status', 'message', 'token', 'producer' => ['id', 'name', 'email']]);

        $this->assertSame($producer->id, (int) $response->json('producer.id'));
        $this->assertSame('Studio Owner', $response->json('producer.name'));
        $this->assertSame('prod@example.test', $response->json('producer.email'));
        $this->assertSame(720, (int) $response->json('expires_in'));

        $record = PersonalAccessToken::findToken($response->json('token'));
        $this->assertNotNull($record, 'The returned token must be a stored Sanctum token.');
        $this->assertSame($producer->id, (int) $record->tokenable_id);
        $this->assertSame($producer->getMorphClass(), $record->tokenable_type);
        $this->assertSame(['producer:upload'], $record->abilities);
        $this->assertNotNull($record->expires_at);
        $this->assertTrue($record->expires_at->isFuture());
    }

    public function test_login_fails_for_wrong_password(): void
    {
        $this->producer();

        $unknown = $this->postJson(route('producer.api.login'), $this->credentials('nobody@example.test'));
        $wrong = $this->postJson(route('producer.api.login'), $this->credentials('prod@example.test', 'not-the-password'));

        $unknown->assertUnauthorized()->assertJsonPath('message', __('label.error_login'));
        $wrong->assertUnauthorized();
        $this->assertSame($unknown->status(), $wrong->status());
        $this->assertSame($unknown->json('message'), $wrong->json('message'));
        $this->assertSame($unknown->json(), $wrong->json(), 'Every login failure must be byte-identical.');
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_login_rejects_non_producer_with_same_message(): void
    {
        $this->producer();

        DB::table('tbl_user')->insert([
            'email' => 'user@example.test',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $unknown = $this->postJson(route('producer.api.login'), $this->credentials('nobody@example.test'));
        $nonProducer = $this->postJson(route('producer.api.login'), $this->credentials('user@example.test'));

        $unknown->assertUnauthorized();
        $nonProducer->assertUnauthorized();
        $this->assertSame($unknown->status(), $nonProducer->status());
        $this->assertSame($unknown->json('message'), $nonProducer->json('message'));
        $this->assertSame($unknown->json(), $nonProducer->json());
    }

    public function test_login_rejects_inactive_producer(): void
    {
        $this->producer(['status' => 0]);

        $unknown = $this->postJson(route('producer.api.login'), $this->credentials('nobody@example.test'));
        $inactive = $this->postJson(route('producer.api.login'), $this->credentials());

        $unknown->assertUnauthorized();
        $inactive->assertUnauthorized();
        $this->assertSame($unknown->status(), $inactive->status());
        $this->assertSame($unknown->json('message'), $inactive->json('message'));
        $this->assertSame($unknown->json(), $inactive->json());
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_array_credentials_return_the_generic_failure_not_a_500(): void
    {
        $this->producer();

        $baseline = $this->postJson(route('producer.api.login'), $this->credentials('nobody@example.test'))
            ->assertUnauthorized();

        foreach ([
            ['email' => ['nested' => 'value'], 'password' => 'secret123'],
            ['email' => 'prod@example.test', 'password' => ['nested' => 'value']],
        ] as $payload) {
            $response = $this->postJson(route('producer.api.login'), $payload);
            $response->assertUnauthorized();
            $this->assertSame($baseline->status(), $response->status());
            $this->assertSame($baseline->json(), $response->json());
        }
    }

    public function test_all_failure_classes_return_identical_status_and_body(): void
    {
        $this->producer();
        $this->producer([
            'user_name' => 'inactive', 'email' => 'inactive@example.test', 'status' => 0,
        ]);
        DB::table('tbl_user')->insert([
            'email' => 'user@example.test',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $baseline = null;
        foreach ([
            ['email' => 'nobody@example.test', 'password' => 'secret123'],   // unknown account
            ['email' => 'prod@example.test', 'password' => 'wrong-secret'],  // wrong password
            ['email' => 'user@example.test', 'password' => 'secret123'],     // non-producer account
            ['email' => 'inactive@example.test', 'password' => 'secret123'], // inactive producer
        ] as $credentials) {
            $response = $this->postJson(route('producer.api.login'), $credentials);
            $response->assertUnauthorized()->assertJsonPath('message', __('label.error_login'));
            $baseline ??= $response->json();
            $this->assertSame($baseline, $response->json());
        }

        // Timing is equalised in code: every failure path runs exactly one
        // Hash::check (real or fixed dummy), so bodies AND work are identical.
    }

    public function test_unknown_email_still_runs_a_password_hash_check(): void
    {
        Hash::spy();

        $this->postJson(route('producer.api.login'), $this->credentials('nobody@example.test'))
            ->assertUnauthorized();

        Hash::shouldHaveReceived('check')->once();
    }

    public function test_login_is_throttled(): void
    {
        $this->producer();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('producer.api.login'), $this->credentials('prod@example.test', 'bad-password'))
                ->assertUnauthorized();
        }

        $this->postJson(route('producer.api.login'), $this->credentials('prod@example.test', 'bad-password'))
            ->assertStatus(429);
    }

    public function test_endpoints_require_token_and_ability(): void
    {
        $producer = $this->producer();

        $this->postJson(route('producer.api.logout'))->assertUnauthorized();

        $token = $producer->createToken('wrong-ability', ['read'])->plainTextToken;
        $this->withToken($token)
            ->postJson(route('producer.api.logout'))
            ->assertForbidden();

        $this->assertNotNull(PersonalAccessToken::findToken($token), 'A wrong ability must not revoke the token.');
    }

    public function test_logout_revokes_token(): void
    {
        $this->producer();

        $token = $this->postJson(route('producer.api.login'), $this->credentials())->json('token');
        $this->assertNotNull($token);

        $this->withToken($token)->postJson(route('producer.api.logout'))->assertOk();
        $this->assertNull(PersonalAccessToken::findToken($token));

        // In-process requests reuse the app container; drop the cached guard
        // so this is a genuinely new request, as it would be over HTTP.
        Auth::forgetGuards();

        $this->withToken($token)->postJson(route('producer.api.logout'))->assertUnauthorized();
    }

    public function test_inactive_producer_with_valid_token_is_blocked_by_middleware(): void
    {
        $producer = $this->producer();
        $token = $this->postJson(route('producer.api.login'), $this->credentials())->json('token');

        $producer->update(['status' => 0]);

        $this->withToken($token)->postJson(route('producer.api.logout'))->assertForbidden();
        $this->assertNotNull(PersonalAccessToken::findToken($token));
    }
}
