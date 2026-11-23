<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Cast;
use App\Models\Language;
use App\Models\Type;
use App\Rules\IpfsM3u8Playlist;
use App\Rules\SubtitleFile;
use App\Rules\VpMeta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

/**
 * Task 5 contract: StoreVideoRequest and its three reusable rules.
 *
 * Task 6 adds the real producer.api.videos.store route. Until then this test
 * registers a route with the same FormRequest type-hint, so failedValidation()
 * is exercised exactly as the production controller will exercise it.
 */
class ProducerApiValidationTest extends TestCase
{
    use CreatesProducerApiSchema;

    private const GATEWAY = 'https://gw.example.test';
    private const HOST = 'gw.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        config()->set('services.ipfs.gateway_host', self::HOST);
        config()->set('videopipeline.ingest_gateway_url', self::GATEWAY);

        Type::create(['name' => 'Movies', 'type' => 1, 'status' => 1]);
        Type::create(['name' => 'Series', 'type' => 6, 'status' => 1]);
        Category::create(['name' => 'Action', 'status' => 1]);
        Language::create(['name' => 'English', 'status' => 1]);

        Route::post('/__test/producer/videos', function (\App\Http\Requests\Api\Producer\StoreVideoRequest $request) {
            return response()->json(['status' => 201, 'data' => array_keys($request->validated())], 201);
        })->name('test.producer.videos.store');

        // Runtime-registered routes are not in the router's cached name list.
        Route::getRoutes()->refreshNameLookups();
    }

    /** Deterministic CIDv1-shaped value, as in the VideoPipeline package tests. */
    private function cid(string $seed): string
    {
        $hex = substr(sha1($seed).sha1($seed.'2'), 0, 58);
        $chars = '';
        foreach (str_split($hex) as $digit) {
            $chars .= chr(ord('a') + hexdec($digit));
        }

        return 'b'.$chars;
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

    /** @param array<string, mixed> $payload */
    private function submit(array $payload)
    {
        return $this->post(route('test.producer.videos.store'), $payload);
    }

    /**
     * Assert the API error envelope: fixed status, flat array, human-readable
     * strings, and at least one message matching the expected subject.
     *
     * @param array<string, mixed> $payload
     */
    private function assertValidationFails(array $payload, string $subject, int $status = 422): void
    {
        $response = $this->submit($payload)->assertStatus($status);

        $this->assertSame($status, $response->json('status'));
        $errors = $response->json('errors');
        $this->assertIsArray($errors, 'errors must be an array.');
        $this->assertNotEmpty($errors);
        $this->assertSame(array_values($errors), $errors, 'errors must be a flat list.');
        foreach ($errors as $message) {
            $this->assertIsString($message);
        }

        $matches = array_filter($errors, fn (string $message): bool => str_contains(strtolower($message), strtolower($subject)));
        $this->assertNotEmpty($matches, sprintf('Expected an error about "%s", got: %s', $subject, implode(' | ', $errors)));
    }

    public function test_accepts_a_valid_multipart_payload(): void
    {
        $this->submit($this->validCreatePayload())
            ->assertCreated()
            ->assertJsonPath('status', 201);
    }

    public function test_rejects_unknown_or_inactive_category_language_cast(): void
    {
        $inactiveCategory = Category::create(['name' => 'Hidden', 'status' => 0]);
        $inactiveLanguage = Language::create(['name' => 'Hidden', 'status' => 0]);
        $inactiveCast = Cast::create(['name' => 'Hidden', 'type' => 'Actor', 'status' => 0]);

        $cases = [
            ['category_id', [99999], 'category'],
            ['category_id', [$inactiveCategory->id], 'category'],
            ['language_id', [99999], 'language'],
            ['language_id', [$inactiveLanguage->id], 'language'],
            ['cast_id', [99999], 'cast'],
            ['cast_id', [$inactiveCast->id], 'cast'],
        ];

        foreach ($cases as [$field, $value, $subject]) {
            $payload = $this->validCreatePayload();
            $payload[$field] = $value;
            $this->assertValidationFails($payload, $subject);
        }
    }

    public function test_rejects_type_video_type_mismatch(): void
    {
        $payload = $this->validCreatePayload();
        $payload['video_type'] = 7; // type_id still points at the type=1 row

        $this->assertValidationFails($payload, 'video type');
    }

    public function test_requires_channel_for_type_6(): void
    {
        $series = Type::where('type', 6)->firstOrFail();

        $payload = $this->validCreatePayload();
        $payload['type_id'] = $series->id;
        $payload['video_type'] = 6;
        $this->assertValidationFails($payload, 'channel');

        $channel = \App\Models\Channel::create(['name' => 'News', 'status' => 1]);
        $payload['channel_id'] = $channel->id;
        $this->submit($payload)->assertCreated();

        $inactive = \App\Models\Channel::create(['name' => 'Off air', 'status' => 0]);
        $payload['channel_id'] = $inactive->id;
        $this->assertValidationFails($payload, 'channel');
    }

    public function test_rent_requires_price_and_days(): void
    {
        $payload = $this->validCreatePayload();
        $payload['is_rent'] = 1;
        $this->assertValidationFails($payload, 'price');

        $payload['price'] = 5;
        $this->assertValidationFails($payload, 'rent day');

        $payload['rent_day'] = 3;
        $this->submit($payload)->assertCreated();
    }

    public function test_zero_price_and_rent_day_are_accepted_as_nothing(): void
    {
        $payload = $this->validCreatePayload();
        $payload['is_rent'] = 0;
        $payload['price'] = 0;
        $payload['rent_day'] = 0;
        $this->submit($payload)->assertCreated();

        $payload = $this->validCreatePayload();
        $payload['is_rent'] = 1;
        $payload['price'] = 0;
        $payload['rent_day'] = 0;
        $this->submit($payload)->assertCreated();
    }

    public function test_rejects_m3u8_with_foreign_host(): void
    {
        $payload = $this->validCreatePayload();
        $playlist = $payload['video_320']->getContent();
        $payload['video_320'] = UploadedFile::fake()->createWithContent(
            'master.m3u8',
            str_replace(self::HOST, 'evil.example', $playlist),
        );

        $this->assertValidationFails($payload, 'playlist');
    }

    public function test_rejects_m3u8_with_ext_x_key(): void
    {
        $payload = $this->validCreatePayload();
        $playlist = $payload['video_320']->getContent();
        $payload['video_320'] = UploadedFile::fake()->createWithContent(
            'master.m3u8',
            "#EXTM3U\n#EXT-X-KEY:METHOD=AES-128,URI=\"https://evil.example/key\"\n".$playlist,
        );

        $this->assertValidationFails($payload, 'playlist');
    }

    public function test_rejects_non_https_uri(): void
    {
        $payload = $this->validCreatePayload();
        $playlist = $payload['video_320']->getContent();
        $payload['video_320'] = UploadedFile::fake()->createWithContent(
            'master.m3u8',
            str_replace('https://', 'http://', $playlist),
        );

        $this->assertValidationFails($payload, 'playlist');
    }

    public function test_rejects_bad_subtitle(): void
    {
        $payload = $this->validCreatePayload();
        $payload['subtitle_1'] = UploadedFile::fake()->createWithContent('english.srt', 'not a subtitle');
        $this->assertValidationFails($payload, 'subtitle');

        $payload = $this->validCreatePayload();
        $payload['subtitle_1'] = UploadedFile::fake()->createWithContent(
            'english.vtt',
            "1\n00:00:01,000 --> 00:00:02,000\nSRT content with a VTT extension\n",
        );
        $this->assertValidationFails($payload, 'subtitle');
    }

    public function test_accepts_a_valid_vtt_subtitle(): void
    {
        $payload = $this->validCreatePayload();
        $payload['subtitle_1'] = UploadedFile::fake()->createWithContent(
            'english.vtt',
            "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nHello\n",
        );

        $this->submit($payload)->assertCreated();
    }

    public function test_rejects_an_invalid_image_mime_type(): void
    {
        $payload = $this->validCreatePayload();
        $payload['thumbnail'] = UploadedFile::fake()->createWithContent('thumbnail.png', 'not an image');

        $this->assertValidationFails($payload, 'thumbnail');
    }

    public function test_rejects_duplicate_subtitle_language(): void
    {
        $payload = $this->validCreatePayload();
        $payload['subtitle_lang_2'] = 'eNgLiSh';
        $payload['subtitle_2'] = UploadedFile::fake()->createWithContent(
            'second.srt',
            "1\n00:00:03,000 --> 00:00:04,000\nSecond track\n",
        );

        $this->assertValidationFails($payload, 'unique');
    }

    public function test_rejects_malformed_vp_meta(): void
    {
        $payload = $this->validCreatePayload();
        $payload['vp_meta'] = UploadedFile::fake()->createWithContent('vp_meta.json', '{"title":"only a title"}');

        $this->assertValidationFails($payload, 'vp meta');
    }

    public function test_oversize_uploads_return_413(): void
    {
        $cases = [
            ['video_320', UploadedFile::fake()->createWithContent(
                'master.m3u8',
                str_repeat('x', 1048576 + 1),
            ), 'playlist'],
            ['vp_meta', UploadedFile::fake()->createWithContent(
                'vp_meta.json',
                str_repeat('x', 524288 + 1),
            ), 'vp meta'],
            ['subtitle_1', UploadedFile::fake()->createWithContent(
                'english.srt',
                str_repeat('x', 2097152 + 1),
            ), 'subtitle'],
            ['thumbnail', UploadedFile::fake()->image('thumbnail.png')->size(5121), 'thumbnail'],
        ];

        foreach ($cases as [$field, $file, $subject]) {
            $payload = $this->validCreatePayload();
            $payload[$field] = $file;
            $this->assertValidationFails($payload, $subject, 413);
        }
    }

    public function test_rules_are_reusable_outside_the_form_request(): void
    {
        $validator = Validator::make([
            'video_320' => UploadedFile::fake()->createWithContent('master.m3u8', 'not a playlist'),
            'vp_meta' => '{"title":"only a title"}',
            'subtitle_1' => UploadedFile::fake()->createWithContent('en.srt', 'no cues here'),
        ], [
            'video_320' => ['required', new IpfsM3u8Playlist],
            'vp_meta' => ['required', new VpMeta],
            'subtitle_1' => ['required', new SubtitleFile],
        ]);

        $this->assertTrue($validator->fails());
        $this->assertCount(3, $validator->errors()->all(), 'Each rule reports its own readable message.');
    }
}
