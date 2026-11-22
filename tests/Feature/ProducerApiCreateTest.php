<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\Producer\VideoController;
use App\Http\Requests\Api\Producer\StoreVideoRequest;
use App\Models\Category;
use App\Models\Common;
use App\Models\Language;
use App\Models\Producer;
use App\Models\Type;
use App\Models\Video;
use App\Rules\IpfsM3u8Playlist;
use App\Services\ProducerVideoCreator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

/**
 * Task 6 contract for POST /api/producer/videos.
 *
 * The fixtures deliberately use S3-style storage (2) for most cases: that keeps
 * every save/delete on a fake disk. One focused case uses local storage (1), as
 * in production, to pin the generated filename for raw UploadedFiles.
 */
class ProducerApiCreateTest extends TestCase
{
    use CreatesProducerApiSchema;

    private const GATEWAY = 'https://gw.example.test';
    private const HOST = 'gw.example.test';

    /** @var list<string> Real files written by local-storage saves; removed in tearDown. */
    private array $realFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        // Full production-shaped tbl_video: the shared creator writes ~40 columns.
        Schema::dropIfExists('tbl_video');
        Schema::create('tbl_video', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('type_id');
            $table->integer('video_type');
            $table->integer('channel_id')->default(0);
            $table->integer('producer_id')->default(0);
            $table->text('category_id');
            $table->text('language_id');
            $table->text('cast_id');
            $table->string('name');
            $table->integer('storage_type');
            $table->string('thumbnail');
            $table->string('landscape');
            $table->text('description');
            $table->integer('video_storage_type');
            $table->string('video_upload_type');
            $table->string('video_320');
            $table->string('video_480');
            $table->string('video_720');
            $table->string('video_1080');
            $table->string('video_extension');
            $table->integer('video_duration')->default(0);
            $table->integer('trailer_storage_type');
            $table->string('trailer_type');
            $table->string('trailer_url');
            $table->integer('subtitle_storage_type');
            $table->string('subtitle_type');
            $table->string('subtitle_lang_1');
            $table->string('subtitle_1');
            $table->string('subtitle_lang_2');
            $table->string('subtitle_2');
            $table->string('subtitle_lang_3');
            $table->string('subtitle_3');
            $table->string('release_date');
            $table->integer('is_premium')->default(0);
            $table->integer('is_title')->default(0);
            $table->integer('is_download')->default(0);
            $table->integer('is_comment')->default(0);
            $table->integer('is_like')->default(0);
            $table->integer('is_rent');
            $table->integer('price')->default(0);
            $table->integer('rent_day')->default(0);
            $table->float('avg_rating')->default(0);
            $table->integer('total_review')->default(0);
            $table->integer('total_view')->default(0);
            $table->integer('total_like')->default(0);
            $table->integer('status')->default(1);
            $table->unsignedTinyInteger('approval')->default(0);
            $table->unsignedBigInteger('vp_asset_id')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_storage_setting');
        Schema::create('tbl_storage_setting', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        DB::table('tbl_storage_setting')->insert([
            ['key' => 'storage_type', 'value' => '2', 'status' => 1],
            ['key' => 's3_endpoint', 'value' => 's3.example.test', 'status' => 1],
            ['key' => 's3_bucket_name', 'value' => 'studio', 'status' => 1],
        ]);

        Schema::dropIfExists('tbl_notification_configuration');
        Schema::create('tbl_notification_configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->nullable();
            $table->integer('status')->default(0);
            $table->integer('send_notification')->default(0);
            $table->integer('send_mail')->default(0);
            $table->timestamps();
        });

        config()->set('services.ipfs.gateway_host', self::HOST);
        config()->set('videopipeline.ingest_gateway_url', self::GATEWAY);

        Type::create(['name' => 'Movies', 'type' => 1, 'status' => 1]);
        Category::create(['name' => 'Action', 'status' => 1]);
        Language::create(['name' => 'English', 'status' => 1]);

        Storage::fake('public');
        Storage::fake('s3');
        // The production Common::sendNotification() uses raw curl, which the
        // Http facade cannot observe; the recording double below does.
        Http::fake();

        $this->assertTrue(Route::has('producer.api.videos.store'), 'The create route must be registered.');
    }

    protected function tearDown(): void
    {
        // Local Common::saveImage() writes under the real path (it does not use
        // the Storage facade); remove the files this test generated.
        foreach ($this->realFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->realFiles = [];

        parent::tearDown();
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

    /** @return array<string, mixed> */
    private function validCreatePayload(): array
    {
        $master = $this->cid('master');
        $rendition = $this->cid('720p');
        $url = self::GATEWAY.'/ipfs/'.$rendition;

        $playlist = implode("\n", [
            '#EXTM3U',
            '#EXT-X-VERSION:7',
            '#EXT-X-STREAM-INF:BANDWIDTH=2928000,RESOLUTION=1280x720',
            $url,
            '',
        ]);

        $meta = [
            'title' => 'Producer movie',
            'duration' => 90.0,
            'has_audio' => true,
            'gateway' => self::GATEWAY,
            'master_cid' => $master,
            'renditions' => [[
                'name' => '720p',
                'width' => 1280,
                'res_h' => 720,
                'kbps' => 2800,
                'bandwidth' => 2928000,
                'url' => $url,
            ]],
            'cid_map' => [
                'master.m3u8' => $master,
                'v720/index.m3u8' => $rendition,
                'v720/init.mp4' => $this->cid('init'),
            ],
        ];

        return [
            'name' => 'Producer movie',
            'type_id' => Type::where('type', 1)->value('id'),
            'video_type' => 1,
            'category_id' => [Category::where('name', 'Action')->value('id')],
            'language_id' => [Language::where('name', 'English')->value('id')],
            'cast_id' => [],
            'video_upload_type' => 'server_video',
            'video_320' => UploadedFile::fake()->createWithContent('master.m3u8', $playlist),
            'vp_meta' => UploadedFile::fake()->createWithContent('vp_meta.json', json_encode($meta, JSON_THROW_ON_ERROR)),
            'video_duration' => '00:01:30',
            'trailer_type' => 'server_video',
            'subtitle_type' => 'server_video',
            'subtitle_lang_1' => 'English',
            'subtitle_1' => UploadedFile::fake()->createWithContent('english.srt', "1\n00:00:01,000 --> 00:00:02,000\nHello\n"),
            'thumbnail' => UploadedFile::fake()->image('thumbnail.png'),
            'landscape' => UploadedFile::fake()->image('landscape.jpg'),
            'description' => 'A short description',
            'release_date' => '2026-01-15',
            'is_premium' => 0,
            'is_title' => 0,
            'is_download' => 0,
            'is_comment' => 1,
            'is_like' => 1,
            'is_rent' => 0,
        ];
    }

    private function cid(string $seed): string
    {
        $hex = substr(sha1($seed).sha1($seed.'2'), 0, 58);
        $chars = '';
        foreach (str_split($hex) as $digit) {
            $chars .= chr(ord('a') + hexdec($digit));
        }

        return 'b'.$chars;
    }

    private function tokenFor(Producer $producer): string
    {
        return $producer->createToken('studio', ['producer:upload'])->plainTextToken;
    }

    /** @param array<string, mixed> $headers */
    private function postCreate(string $token, array $payload, array $headers = [])
    {
        return $this->withToken($token)->withHeaders($headers)->postJson(route('producer.api.videos.store'), $payload);
    }

    private function useLocalStorage(): void
    {
        DB::table('tbl_storage_setting')->where('key', 'storage_type')->update(['value' => '1']);
    }

    private function enableNotifications(): void
    {
        DB::table('tbl_notification_configuration')->insert([
            'type' => 'add_movies', 'status' => 1, 'send_notification' => 1, 'send_mail' => 0,
        ]);
    }

    /** Bind a creator whose Common is the supplied test double. */
    private function useCommon(RecordingCommon $common): void
    {
        $this->app->instance(ProducerVideoCreator::class, new ProducerVideoCreator($common));
    }

    public function test_creates_pending_content_owned_by_token_producer(): void
    {
        $producer = $this->producer();
        $token = $this->tokenFor($producer);

        $response = $this->postCreate($token, $this->validCreatePayload())->assertCreated();

        $response->assertJsonPath('status', 201)
            ->assertJsonPath('success', __('label.success_add_video'))
            ->assertJsonPath('data.id', 1)
            ->assertJsonPath('data.approval', 'pending')
            ->assertJsonMissingPath('data.vp_asset_id');
        $this->assertSame(['status', 'success', 'data'], array_keys($response->json()));
        $this->assertSame(['id', 'approval'], array_keys($response->json('data')));

        $video = Video::query()->firstOrFail();
        $this->assertSame(0, (int) $video->status);
        $this->assertSame(Video::APPROVAL_PENDING, (int) $video->approval);
        $this->assertSame($producer->id, (int) $video->producer_id);
        $this->assertSame('m3u8', $video->video_extension);
        $this->assertSame(90000, (int) $video->video_duration);
        $this->assertSame(0, (int) $video->is_download);
        $this->assertSame(0, (int) $video->total_view);
        $this->assertSame(0, (int) $video->total_like);
        $this->assertSame(0, (int) $video->total_review);
        $this->assertSame(0.0, (float) $video->avg_rating);
        $this->assertMatchesRegularExpression('/^vid_.*\.m3u8$/', $video->video_320);
        $this->assertSame((string) Category::where('name', 'Action')->value('id'), $video->category_id);
        $this->assertSame((string) Language::where('name', 'English')->value('id'), $video->language_id);
        $this->assertTrue(Storage::disk('s3')->exists('content/'.$video->video_320));
        $this->assertTrue(Storage::disk('s3')->exists('content/'.$video->thumbnail));
    }

    public function test_ignores_producer_id_from_request(): void
    {
        $producer = $this->producer();
        $other = $this->producer([
            'user_name' => 'other', 'email' => 'other@example.test', 'status' => 1,
        ]);
        $token = $this->tokenFor($producer);

        $payload = $this->validCreatePayload();
        $payload['producer_id'] = $other->id;

        $this->postCreate($token, $payload)->assertCreated();

        $this->assertSame(1, Video::count());
        $this->assertSame($producer->id, (int) Video::query()->firstOrFail()->producer_id);
        $this->assertSame(0, Video::where('producer_id', $other->id)->count());
    }

    public function test_no_partial_row_or_files_on_failure(): void
    {
        $producer = $this->producer();
        $token = $this->tokenFor($producer);

        $common = new RecordingCommon;
        // thumbnail and landscape are saved first; fail while saving the video.
        $common->throwOnSaveCall = 3;
        $this->useCommon($common);

        $this->postCreate($token, $this->validCreatePayload())->assertStatus(500);

        $this->assertSame(0, Video::count(), 'The row must roll back.');
        $this->assertSame([], Storage::disk('s3')->files('content'), 'Written files must be removed.');
        $this->assertSame(3, $common->saveImageCalls);
    }

    public function test_idempotency_key_prevents_duplicate(): void
    {
        $producer = $this->producer();
        $token = $this->tokenFor($producer);
        $headers = ['Idempotency-Key' => 'studio-upload-001'];

        $first = $this->postCreate($token, $this->validCreatePayload(), $headers)->assertCreated();
        $second = $this->postCreate($token, $this->validCreatePayload(), $headers)->assertCreated();

        $this->assertSame($first->json(), $second->json(), 'A replay must return the original response verbatim.');
        $this->assertSame(1, Video::count());
        $this->assertSame(
            $first->json('data.id'),
            Video::query()->firstOrFail()->id,
        );

        // A different key in the same producer's namespace is a new create.
        $this->postCreate($token, $this->validCreatePayload(), ['Idempotency-Key' => 'studio-upload-002'])
            ->assertCreated();
        $this->assertSame(2, Video::count());

        $this->assertNotNull(cache()->get('producer-create:'.$producer->id.':studio-upload-001'));

        // Failed validation is never cached, even when a key is supplied.
        $invalid = $this->validCreatePayload();
        $invalid['video_duration'] = 'not-a-duration';
        $this->postCreate($token, $invalid, ['Idempotency-Key' => 'failed-key'])
            ->assertStatus(422);
        $this->assertNull(cache()->get('producer-create:'.$producer->id.':failed-key'));
        $this->postCreate($token, $this->validCreatePayload(), ['Idempotency-Key' => 'failed-key'])
            ->assertCreated();
        $this->assertSame(3, Video::count());
    }

    public function test_contending_request_does_not_start_a_duplicate_create(): void
    {
        config()->set('producer_api.idempotency_lock_wait_seconds', 1);
        $producer = $this->producer();
        $token = $this->tokenFor($producer);
        $headers = ['Idempotency-Key' => 'contended-key'];

        $lock = Cache::lock('producer-create-lock:'.$producer->id.':contended-key', 10);
        $this->assertTrue($lock->get(), 'The test must own the idempotency claim.');

        try {
            $response = $this->postCreate($token, $this->validCreatePayload(), $headers);
            $response->assertStatus(409);
            $this->assertSame(0, Video::count(), 'A contended key must never reach the creator.');
        } finally {
            $lock->release();
        }

        // Once the claim is free, the retry runs and caches its response.
        $this->postCreate($token, $this->validCreatePayload(), $headers)->assertCreated();
        $this->assertSame(1, Video::count());
    }

    public function test_rate_limit_applies(): void
    {
        $producer = $this->producer();
        $token = $this->tokenFor($producer);
        RateLimiter::clear('producer-video-create:'.$producer->id);

        $this->assertSame(20, (int) config('producer_api.rate_limits.create'));

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postCreate($token, $this->validCreatePayload())->assertCreated();
        }
        $this->assertSame(20, Video::count());

        $blocked = $this->postCreate($token, $this->validCreatePayload())->assertStatus(429);
        $blocked->assertJsonPath('message', 'Too Many Attempts.');
        $this->assertSame(20, Video::count(), 'A throttled request must not create content.');
    }

    public function test_notification_dispatched_like_web_flow(): void
    {
        $this->enableNotifications();
        $producer = $this->producer();
        $common = new RecordingCommon;
        $this->useCommon($common);

        $response = $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();

        $video = Video::query()->firstOrFail();
        $this->assertCount(1, $common->notifications, 'The web flow dispatches exactly one push.');
        $notification = $common->notifications[0];
        $this->assertSame([
            'id' => $video->id,
            'name' => $video->name,
            'image' => 'https://img.example.test/'.$video->thumbnail,
            'type_id' => $video->type_id,
            'video_type' => $video->video_type,
            'sub_video_type' => 0,
            'description' => $video->description,
        ], $notification);
        $this->assertSame($video->id, (int) $response->json('data.id'));

        // Gating is unchanged: with notifications off, nothing is dispatched.
        DB::table('tbl_notification_configuration')->delete();
        $common->notifications = [];
        $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();
        $this->assertSame([], $common->notifications);
    }

    public function test_notification_failure_still_returns_201_and_keeps_the_row(): void
    {
        $this->enableNotifications();
        $producer = $this->producer();
        $common = new RecordingCommon;
        $common->throwOnNotify = true;
        $this->useCommon($common);

        $response = $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();

        $this->assertSame(201, $response->json('status'));
        $this->assertSame(__('label.success_add_video'), $response->json('success'));
        $this->assertSame(1, Video::count(), 'A OneSignal failure must not roll back content.');
        $this->assertCount(1, $common->notifications);
    }

    public function test_notification_failure_returns_exact_created_row_id_even_with_concurrent_create(): void
    {
        $this->enableNotifications();
        $producer = $this->producer();
        $other = $this->producer([
            'user_name' => 'other', 'email' => 'other@example.test', 'status' => 1,
        ]);
        $common = new RecordingCommon;
        $common->throwOnNotify = true;
        // A different producer commits a row between our commit and the failed
        // notification. The response must still carry OUR id, never MAX(id).
        $common->onNotify = static function () use ($other): void {
            $latest = DB::table('tbl_video')->orderByDesc('id')->first();
            if ($latest === null) {
                throw new RuntimeException('No committed row to copy.');
            }
            $row = (array) $latest;
            unset($row['id'], $row['created_at'], $row['updated_at']);
            $row['producer_id'] = $other->id;
            $row['name'] = 'Concurrent row';
            DB::table('tbl_video')->insert($row);
        };
        $this->useCommon($common);

        $response = $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();

        $own = Video::where('producer_id', $producer->id)->firstOrFail();
        $concurrent = Video::where('producer_id', $other->id)->firstOrFail();
        $this->assertGreaterThan($own->id, $concurrent->id, 'Fixture must simulate a later concurrent row.');
        $this->assertSame(
            $own->id,
            (int) $response->json('data.id'),
            'A post-commit notification failure must return the exact committed row.',
        );
        $this->assertSame(2, Video::count());
    }

    public function test_array_subtitle_language_returns_422_not_500(): void
    {
        $token = $this->tokenFor($this->producer());
        $payload = $this->validCreatePayload();
        $payload['subtitle_lang_1'] = ['English'];

        $response = $this->postCreate($token, $payload);

        $response->assertStatus(422);
        $this->assertSame(422, $response->json('status'));
        $this->assertNotEmpty($response->json('errors'));
    }

    public function test_response_approval_label_is_derived_from_the_row(): void
    {
        $this->app->instance(ProducerVideoCreator::class, new class extends ProducerVideoCreator {
            public function create(array $payload): Video
            {
                $video = parent::create($payload);
                $video->approval = Video::APPROVAL_REJECTED;
                $video->save();

                return $video;
            }
        });

        $response = $this->postCreate($this->tokenFor($this->producer()), $this->validCreatePayload())
            ->assertCreated();

        $this->assertSame(Video::APPROVAL_REJECTED, (int) Video::query()->firstOrFail()->approval);
        $this->assertSame('rejected', $response->json('data.approval'));
    }

    public function test_oversize_upload_returns_413(): void
    {
        $token = $this->tokenFor($this->producer());

        $cases = [
            ['video_320', UploadedFile::fake()->createWithContent(
                'master.m3u8',
                str_repeat('x', IpfsM3u8Playlist::MAX_BYTES + 1),
            )],
            ['subtitle_1', UploadedFile::fake()->createWithContent(
                'english.srt',
                str_repeat('x', 2097152 + 1),
            )],
            ['thumbnail', UploadedFile::fake()->image('thumbnail.png')->size(5121)],
            ['vp_meta', UploadedFile::fake()->createWithContent(
                'vp_meta.json',
                str_repeat('x', 524288 + 1),
            )],
        ];

        foreach ($cases as [$field, $file]) {
            $payload = $this->validCreatePayload();
            $payload[$field] = $file;

            $response = $this->postCreate($token, $payload)->assertStatus(413);
            $this->assertSame(413, $response->json('status'));
            $errors = $response->json('errors');
            $this->assertIsArray($errors);
            $this->assertNotEmpty($errors);
            $this->assertSame(array_values($errors), $errors, 'errors must be a flat list.');
            foreach ($errors as $message) {
                $this->assertIsString($message);
            }
        }

        $this->assertSame(0, Video::count());
    }

    public function test_local_upload_uses_generated_filename(): void
    {
        $this->useLocalStorage();
        $token = $this->tokenFor($this->producer());
        $common = new RecordingCommon;
        $this->useCommon($common);

        $this->postCreate($token, $this->validCreatePayload())->assertCreated();

        $video = Video::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^vid_.*\.m3u8$/', $video->video_320);
        $this->assertSame('m3u8', $video->video_extension);

        foreach ($common->saved as $file) {
            if ($file['storage_type'] === 1) {
                $this->realFiles[] = base_path('storage/app/public/content/'.$file['name']);
                $this->assertFileExists(end($this->realFiles));
            }
        }
    }

    public function test_vp_meta_reaches_the_service_as_a_string(): void
    {
        $producer = $this->producer();
        $creator = new RecordingCreator;
        $this->app->instance(ProducerVideoCreator::class, $creator);

        $payload = $this->validCreatePayload();
        $metaJson = IpfsM3u8Playlist::textContents($payload['vp_meta']);
        $payload['vp_meta'] = $metaJson; // raw JSON string instead of a file
        $payload['producer_id'] = 99999;

        $this->postCreate($this->tokenFor($producer), $payload)->assertCreated();

        $this->assertSame($metaJson, $creator->payload['vp_meta']);
        $this->assertInstanceOf(UploadedFile::class, $creator->payload['video_320']);
        $this->assertArrayNotHasKey('producer_id', $creator->payload);
        $this->assertSame($producer->id, (int) Video::query()->firstOrFail()->producer_id);
    }

    public function test_route_uses_the_documented_middleware_and_controller(): void
    {
        $route = Route::getRoutes()->getByName('producer.api.videos.store');
        $this->assertNotNull($route);
        $uses = $route->getAction()['uses'];
        $this->assertSame(
            VideoController::class,
            is_array($uses) ? $uses[0] : strstr((string) $uses, '@', true),
        );
        $this->assertContains('throttle:producer-video-create', $route->gatherMiddleware());
        $this->assertContains('producer.active', $route->gatherMiddleware());
        $this->assertContains('auth:sanctum', $route->gatherMiddleware());

        $reflection = new \ReflectionMethod(VideoController::class, 'store');
        $types = array_map(fn ($parameter) => $parameter->getType()->getName(), $reflection->getParameters());
        $this->assertContains(StoreVideoRequest::class, $types, 'Validation must be type-hinted on store().');
    }
}

/** Captures the normalized payload handed to the shared creation service. */
class RecordingCreator extends ProducerVideoCreator
{
    /** @var array<string, mixed> */
    public array $payload = [];

    public function create(array $payload): Video
    {
        $this->payload = $payload;

        return parent::create($payload);
    }
}

/**
 * Recording test double for Common. It exercises the real save paths (so
 * rollback is observable) while capturing the notification payload that the
 * production implementation would send via raw curl to OneSignal.
 */
class RecordingCommon extends Common
{
    /** @var list<array<string, mixed>> */
    public array $notifications = [];
    /** @var list<array{name: string, storage_type: int}> */
    public array $saved = [];
    public int $saveImageCalls = 0;
    public ?int $throwOnSaveCall = null;
    public bool $throwOnNotify = false;
    public ?\Closure $onNotify = null;

    public function saveImage($org_name, $folder, $prefix = "", $storage_type = 1)
    {
        $this->saveImageCalls++;
        if ($this->saveImageCalls === $this->throwOnSaveCall) {
            throw new RuntimeException('simulated disk failure');
        }

        $name = parent::saveImage($org_name, $folder, $prefix, $storage_type);
        if (is_string($name)) {
            $this->saved[] = ['name' => $name, 'storage_type' => (int) $storage_type];
        }

        return $name;
    }

    public function getImage($folder = "", $name = "", $type = "", $storage_type = 1)
    {
        return 'https://img.example.test/'.$name;
    }

    public function sendNotification($array)
    {
        $this->notifications[] = $array;
        if ($this->onNotify !== null) {
            ($this->onNotify)();
        }
        if ($this->throwOnNotify) {
            throw new RuntimeException('OneSignal is down');
        }
    }
}
