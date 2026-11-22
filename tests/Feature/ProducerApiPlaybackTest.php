<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\VideoController as AdminVideoController;
use App\Http\Controllers\Producer\VideoController as ProducerVideoController;
use App\Models\Category;
use App\Models\Common;
use App\Models\Language;
use App\Models\Producer;
use App\Models\Type;
use App\Models\Video;
use App\Services\ProducerVideoCreator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Ssm\VideoPipeline\Ingest\ExternalAssetIngestor;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

/**
 * Task 7 contract: best-effort VideoPipeline ingest and dual playback.
 *
 * The ingest services are deliberately replaced with small recording doubles:
 * ExternalAssetIngestor and PlaylistValidator are final classes, so a container
 * binding of a simple collaborator is the reliable way to observe the bytes
 * handed to ingest and the approve() call on the returned asset.
 */
class ProducerApiPlaybackTest extends TestCase
{
    use CreatesProducerApiSchema;

    private const GATEWAY = 'https://gw.example.test';
    private const HOST = 'gw.example.test';
    private const ASSET_ID = 4242;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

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
            $table->unsignedTinyInteger('approval')->default(Video::APPROVAL_PENDING);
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

        config()->set('services.ipfs.gateway_host', self::HOST);
        config()->set('videopipeline.ingest_gateway_url', self::GATEWAY);

        Type::create(['name' => 'Movies', 'type' => 1, 'status' => 1]);
        Category::create(['name' => 'Action', 'status' => 1]);
        Language::create(['name' => 'English', 'status' => 1]);

        Storage::fake('public');
        Storage::fake('s3');
        Http::fake();
    }

    private function producer(): Producer
    {
        return Producer::create([
            'user_name' => 'studio',
            'full_name' => 'Studio Owner',
            'email' => 'prod@example.test',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);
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

    /** @return array{playlist: string, meta: string} */
    private function manifest(): array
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

        $meta = json_encode([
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
        ], JSON_THROW_ON_ERROR);

        return ['playlist' => $playlist, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    private function validCreatePayload(): array
    {
        $manifest = $this->manifest();

        return [
            'name' => 'Producer movie',
            'type_id' => Type::where('type', 1)->value('id'),
            'video_type' => 1,
            'category_id' => [Category::where('name', 'Action')->value('id')],
            'language_id' => [Language::where('name', 'English')->value('id')],
            'cast_id' => [],
            'video_upload_type' => 'server_video',
            'video_320' => UploadedFile::fake()->createWithContent('master.m3u8', $manifest['playlist']),
            'vp_meta' => UploadedFile::fake()->createWithContent('vp_meta.json', $manifest['meta']),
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

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function videoRow(array $overrides = []): array
    {
        return array_merge([
            'type_id' => 1, 'video_type' => 1, 'channel_id' => 0, 'producer_id' => 1,
            'category_id' => '1', 'language_id' => '1', 'cast_id' => '', 'name' => 'Movie',
            'storage_type' => 2, 'thumbnail' => '', 'landscape' => '', 'description' => '',
            'video_storage_type' => 2, 'video_upload_type' => 'server_video',
            'video_320' => 'master.m3u8', 'video_480' => '', 'video_720' => '', 'video_1080' => '',
            'video_extension' => 'm3u8', 'video_duration' => 0,
            'trailer_storage_type' => 2, 'trailer_type' => '', 'trailer_url' => '',
            'subtitle_storage_type' => 2, 'subtitle_type' => '',
            'subtitle_lang_1' => '', 'subtitle_1' => '', 'subtitle_lang_2' => '', 'subtitle_2' => '',
            'subtitle_lang_3' => '', 'subtitle_3' => '', 'release_date' => '',
            'is_premium' => 0, 'is_title' => 0, 'is_download' => 0, 'is_comment' => 0,
            'is_like' => 0, 'is_rent' => 0, 'price' => 0, 'rent_day' => 0,
            'avg_rating' => 0, 'total_review' => 0, 'total_view' => 0, 'total_like' => 0,
            'status' => 1, 'approval' => Video::APPROVAL_PENDING,
        ], $overrides);
    }

    private function ajaxIndex(string $controller): array
    {
        if ($controller === ProducerVideoController::class) {
            $this->actingAs($this->producer(), 'producer');
            $response = (new ProducerVideoController())->index(Request::create('/', 'GET', [
                'draw' => 1, 'start' => 0, 'length' => 10,
            ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']), 1);
        } else {
            $response = (new AdminVideoController())->index(Request::create('/', 'GET', [
                'draw' => 1, 'start' => 0, 'length' => 10,
            ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']), 1);
        }

        $json = json_decode($response->getContent(), true);
        $this->assertIsArray($json, 'Response: '.$response->getContent());
        $this->assertArrayHasKey('data', $json, 'Response: '.$response->getContent());

        $rows = [];
        foreach ($json['data'] as $row) {
            $rows[$row['name_col'] ?? ''] = $row;
        }

        return $rows;
    }

    public function test_ingests_playlist_and_links_asset(): void
    {
        $manifest = $this->manifest();
        $asset = new RecordingVpAsset(self::ASSET_ID);
        $ingestor = new RecordingExternalIngestor(['asset' => $asset, 'created' => true]);
        $this->app->instance(ExternalAssetIngestor::class, $ingestor);

        $producer = $this->producer();
        $response = $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();

        $this->assertSame(self::ASSET_ID, (int) Video::query()->firstOrFail()->vp_asset_id);
        $this->assertTrue($asset->approved, 'approve() must be called on the ingested asset.');
        $this->assertSame($manifest['playlist'], $ingestor->playlist, 'Bytes must be captured before the file is moved.');
        $this->assertSame($manifest['meta'], $ingestor->meta);
        // New videos stay Pending, so the envelope hides the linked asset.
        $response->assertJsonMissingPath('data.vp_asset_id');
    }

    public function test_ingest_failure_keeps_content_row(): void
    {
        $ingestor = new RecordingExternalIngestor([], new RuntimeException('VP is unavailable'));
        $this->app->instance(ExternalAssetIngestor::class, $ingestor);
        Log::spy();

        $producer = $this->producer();
        $response = $this->postCreate($this->tokenFor($producer), $this->validCreatePayload())->assertCreated();

        $video = Video::query()->firstOrFail();
        $this->assertNull($video->vp_asset_id);
        $response->assertJsonMissingPath('data.vp_asset_id');
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_vp_player_only_for_approved_videos(): void
    {
        foreach ([
            ['name' => 'Approved linked', 'approval' => Video::APPROVAL_APPROVED, 'vp_asset_id' => self::ASSET_ID, 'file' => 'master.m3u8'],
            ['name' => 'Pending linked', 'approval' => Video::APPROVAL_PENDING, 'vp_asset_id' => 9999, 'file' => 'master.m3u8'],
            ['name' => 'Approved unlinked', 'approval' => Video::APPROVAL_APPROVED, 'vp_asset_id' => null, 'file' => 'master.m3u8'],
            ['name' => 'Approved mp4', 'approval' => Video::APPROVAL_APPROVED, 'vp_asset_id' => null, 'file' => 'movie.mp4'],
        ] as $row) {
            $file = $row['file'];
            DB::table('tbl_video')->insert($this->videoRow([
                'name' => $row['name'], 'approval' => $row['approval'],
                'vp_asset_id' => $row['vp_asset_id'], 'video_320' => $file,
                'video_extension' => pathinfo($file, PATHINFO_EXTENSION),
            ]));
        }

        foreach ([AdminVideoController::class, ProducerVideoController::class] as $controller) {
            $rows = $this->ajaxIndex($controller);

            $linked = $rows['<div style="text-align:left;">Approved linked</div>'] ?? null;
            $this->assertNotNull($linked, $controller.' must expose the row.');
            $this->assertStringContainsString('data-vp-asset="'.self::ASSET_ID.'"', $linked['action']);

            foreach (['Pending linked', 'Approved unlinked', 'Approved mp4'] as $label) {
                $other = $rows['<div style="text-align:left;">'.$label.'</div>'] ?? null;
                $this->assertNotNull($other, $controller.' must expose the row.');
                $this->assertStringNotContainsString('data-vp-asset=', $other['action']);
            }

            $mp4 = $rows['<div style="text-align:left;">Approved mp4</div>']['action'];
            $this->assertStringContainsString('data-video=', $mp4, 'Non-HLS rows keep the direct-source play button.');
        }

        foreach (['admin/video/index.blade.php', 'producer/video/index.blade.php'] as $view) {
            $blade = (string) file_get_contents(resource_path('views/'.$view));
            $this->assertStringContainsString('vendor/vp/hls.min.js', $blade, $view.' must vendor hls.js.');
            $this->assertStringContainsString('VpPlayer.mount', $blade, $view.' must mount the VP player.');
            $this->assertStringContainsString('new Hls(', $blade, $view.' must support direct HLS playback.');
            $this->assertStringContainsString('type="video/mp4"', $blade, $view.' keeps the plain source fallback.');
            $this->assertStringContainsString("vp.manifest", $blade, $view.' must use the manifest route.');

            $guard = strpos($blade, 'if (window.VpPlayer)');
            $mount = strpos($blade, 'VpPlayer.mount');
            $this->assertNotFalse($guard, $view.' must guard the VP player with window.VpPlayer.');
            $this->assertNotFalse($mount);
            $this->assertGreaterThan($guard, $mount, $view.' must mount only inside the guard.');
            $this->assertStringContainsString(
                'Fall through to hls.js',
                $blade,
                $view.' must fall through to hls.js when the VP script is unavailable.',
            );
        }
    }

    public function test_api_payload_exposes_vp_asset_id_when_approved(): void
    {
        $approvedId = Video::query()->insertGetId($this->videoRow([
            'name' => 'Approved linked', 'approval' => Video::APPROVAL_APPROVED,
            'vp_asset_id' => self::ASSET_ID,
        ]));
        $pendingId = Video::query()->insertGetId($this->videoRow([
            'name' => 'Pending linked', 'approval' => Video::APPROVAL_PENDING,
            'vp_asset_id' => 9999,
        ]));

        $common = Mockery::mock(Common::class)->makePartial();
        $common->shouldReceive('getImage')->andReturn('image.jpg');
        $common->shouldReceive('getVideo')->andReturn('master.m3u8');
        $videos = $common->add_url_to_array(1, Video::query()->findMany([$approvedId, $pendingId]));

        $this->assertSame(self::ASSET_ID, (int) $videos[0]['vp_asset_id']);
        $this->assertArrayNotHasKey('vp_asset_id', $videos[1]->getAttributes(), 'Pending movies must not expose vp_asset_id.');

        // The create envelope applies the same approval gate.
        $this->app->instance(ExternalAssetIngestor::class, new RecordingExternalIngestor([
            'asset' => new RecordingVpAsset(self::ASSET_ID), 'created' => true,
        ]));
        $this->app->instance(ProducerVideoCreator::class, new class extends ProducerVideoCreator {
            public function create(array $payload): Video
            {
                $video = parent::create($payload);
                $video->approval = Video::APPROVAL_APPROVED;
                $video->save();

                return $video;
            }
        });

        $response = $this->postCreate($this->tokenFor($this->producer()), $this->validCreatePayload())->assertCreated();
        $this->assertSame(self::ASSET_ID, $response->json('data.vp_asset_id'));
        $this->assertSame('approved', $response->json('data.approval'));
        $this->assertSame(['id', 'approval', 'vp_asset_id'], array_keys($response->json('data')));
    }
}

/** Minimal stand-in for the final ExternalAssetIngestor. */
final class RecordingExternalIngestor
{
    public ?string $playlist = null;
    public ?string $meta = null;

    /** @param array<string, mixed> $result */
    public function __construct(private readonly array $result, private readonly ?\Throwable $failure = null)
    {
    }

    /** @return array<string, mixed> */
    public function ingest(string $playlist, string $metaJson): array
    {
        $this->playlist = $playlist;
        $this->meta = $metaJson;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->result;
    }
}

/** Minimal stand-in for VideoAsset that records approve() calls. */
final class RecordingVpAsset
{
    public bool $approved = false;

    public function __construct(public readonly int $id)
    {
    }

    public function approve(?int $reviewerId = null, ?string $notes = null): void
    {
        $this->approved = true;
    }
}
