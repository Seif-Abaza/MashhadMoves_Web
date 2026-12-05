<?php

namespace Tests\Feature;

use App\Jobs\SendProducerMailTelegramAlert;
use App\Models\Mail;
use App\Models\MailThread;
use App\Models\Producer;
use App\Services\Telegram\Contracts\TelegramDriver;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramChannel;
use App\Services\Telegram\TelegramManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class TelegramChannelTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('telegram_id')->nullable();
        });

        DB::table('tbl_producer')->insert([
            'id' => 1,
            'user_name' => 'owner',
            'full_name' => 'Owner Name',
            'email' => 'owner@example.com',
            'telegram_id' => '1743894073',
            'status' => 1,
        ]);
    }

    public function test_send_forwards_chat_id_text_and_disables_retry_by_default(): void
    {
        $calls = [];
        $driver = new class ($calls) implements TelegramDriver
        {
            private array $calls;

            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }

            public function sendMessage(string $chatId, string $text, bool $retry = true): bool
            {
                $this->calls[] = ['chat_id' => $chatId, 'text' => $text, 'retry' => $retry];

                return true;
            }
        };

        $manager = new TelegramManager(app());
        $manager->extend('spy', fn () => $driver);
        config()->set('telegram.default', 'spy');
        $this->app->instance(TelegramManager::class, $manager);

        $this->assertTrue(app(TelegramChannel::class)->send('123', 'hello'));
        $this->assertSame([
            ['chat_id' => '123', 'text' => 'hello', 'retry' => false],
        ], $calls);
    }

    public function test_failed_telegram_send_does_not_rethrow(): void
    {
        Log::spy();

        $driver = new class implements TelegramDriver
        {
            public function sendMessage(string $chatId, string $text, bool $retry = true): bool
            {
                throw new TelegramException('boom');
            }
        };

        $manager = new TelegramManager(app());
        $manager->extend('broken', fn () => $driver);
        config()->set('telegram.default', 'broken');
        $this->app->instance(TelegramManager::class, $manager);

        $this->assertFalse(app(TelegramChannel::class)->send('123', 'hello'));
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_channel_uses_decrypted_token_from_settings(): void
    {
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'telegram_bot_token'],
            ['value' => Crypt::encryptString('super-secret-token')]
        );
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_token_encrypted'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(
            ['key' => 'telegram_api_url'],
            ['value' => 'https://api.telegram.org/bot']
        );
        config()->set('telegram.default', 'api');

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        app(TelegramChannel::class)->send('123', 'hello');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'super-secret-token/sendMessage'));
    }

    public function test_producer_alert_text_hides_chat_id_and_token(): void
    {
        $calls = [];
        $driver = new class ($calls) implements TelegramDriver
        {
            private array $calls;

            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }

            public function sendMessage(string $chatId, string $text, bool $retry = true): bool
            {
                $this->calls[] = ['chat_id' => $chatId, 'text' => $text];

                return true;
            }
        };

        $manager = new TelegramManager(app());
        $manager->extend('spy', fn () => $driver);
        config()->set('telegram.default', 'spy');
        $this->app->instance(TelegramManager::class, $manager);

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_bot_token'], ['value' => 'raw-token']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_token_encrypted'], ['value' => '0']);

        $thread = MailThread::create([
            'subject' => 'Delivery review',
            'created_by_type' => 'admin',
            'created_by_id' => 1,
            'last_message_at' => now(),
            'message_count' => 1,
        ]);

        $mail = Mail::create([
            'thread_id' => $thread->id,
            'sender_type' => 'admin',
            'sender_id' => 1,
            'subject' => 'Delivery review',
            'body_html' => '<p>Please review the delivery.</p>',
            'body_text' => 'Please review the delivery.',
            'priority' => 'normal',
            'status' => 'sent',
        ]);

        (new SendProducerMailTelegramAlert($mail, Producer::findOrFail(1)))->handle();

        $this->assertCount(1, $calls);
        $this->assertSame('1743894073', $calls[0]['chat_id']);
        $this->assertStringNotContainsString('raw-token', $calls[0]['text']);
        $this->assertStringNotContainsString('1743894073', $calls[0]['text']);
        $this->assertStringContainsString('Please review the delivery.', $calls[0]['text']);
        $this->assertStringContainsString('Attachments: No', $calls[0]['text']);
    }
}
