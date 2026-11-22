<?php

namespace Tests\Feature;

use App\Services\ProducerVideoCreator;
use App\Http\Controllers\Producer\VideoController;
use App\Models\Producer;
use App\Models\Video;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

/**
 * Guards the producer web create form against the shared-service extraction.
 *
 * tests/Fixtures/web_store_expected.json was captured from the pre-refactor
 * Producer\VideoController::store() against this schema; it is the oracle for
 * both the web path and the shared creator the API will use.
 */
class ProducerWebStoreRegressionTest extends TestCase
{
    use CreatesProducerApiSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        // Full production-shaped tbl_video so every column store() writes exists.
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

        // Storage_Type() reads key/value rows from tbl_storage_setting.
        Schema::dropIfExists('tbl_storage_setting');
        Schema::create('tbl_storage_setting', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });
        DB::table('tbl_storage_setting')->insert([
            'key' => 'storage_type', 'value' => '1', 'status' => 1,
        ]);

        // An empty config table means no OneSignal notification is dispatched.
        Schema::dropIfExists('tbl_notification_configuration');
        Schema::create('tbl_notification_configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->nullable();
            $table->integer('status')->default(0);
            $table->integer('send_notification')->default(0);
            $table->integer('send_mail')->default(0);
            $table->timestamps();
        });

        $producer = Producer::create([
            'user_name' => 'fixture-producer', 'email' => 'fixture@example.test', 'status' => 1,
        ]);
        Auth::guard('producer')->login($producer);
    }

    /**
     * The exact payload whose persisted result was captured in the fixture.
     * Local storage (storage_type = 1): video/subtitle values are already-saved
     * filename strings, exactly as plupload posts them to the web form.
     */
    private function payload(): array
    {
        return [
            'type_id' => 1,
            'video_type' => 1,
            'channel_id' => 0,
            'category_id' => [2, 3],
            'language_id' => [4],
            'cast_id' => [5, 6],
            'name' => 'Fixture Movie',
            'description' => 'A description long enough to exercise the description column and notification text.',
            'video_upload_type' => 'server_video',
            'video_320' => 'vid_local_320.mp4',
            'video_480' => 'vid_local_480.mp4',
            'video_720' => 'vid_local_720.mp4',
            'video_1080' => 'vid_local_1080.mp4',
            'video_duration' => '01:02:03',
            'trailer_type' => 'server_video',
            'trailer' => 'vid_local_trailer.mp4',
            'subtitle_type' => 'server_video',
            'subtitle_lang_1' => 'English',
            'subtitle_1' => 'vid_local_sub1.srt',
            'subtitle_lang_2' => 'Francais',
            'subtitle_2' => 'vid_local_sub2.srt',
            'subtitle_lang_3' => '',
            'subtitle_3' => '',
            'release_date' => '2026-11-22',
            'is_premium' => 1,
            'is_title' => 1,
            'is_download' => 1,
            'is_comment' => 1,
            'is_like' => 1,
            'is_rent' => 1,
            'price' => '199',
            'rent_day' => '7',
        ];
    }

    private function request(): Request
    {
        return Request::create('/producer/video/save', 'POST', $this->payload());
    }

    private function expectedAttributes(): array
    {
        $path = dirname(__DIR__) . '/Fixtures/web_store_expected.json';
        $expected = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        ksort($expected);
        return $expected;
    }

    private function persistedAttributes(?Video $video = null): array
    {
        $attributes = ($video ?? Video::query()->firstOrFail())->fresh()->toArray();
        unset($attributes['id'], $attributes['created_at'], $attributes['updated_at']);
        ksort($attributes);
        return $attributes;
    }

    public function test_web_store_records_are_identical_after_service_extraction(): void
    {
        $expected = $this->expectedAttributes();

        // Web path: same multipart payload, same JSON response, same row.
        $response = (new VideoController())->store($this->request());
        $this->assertSame(
            ['status' => 200, 'success' => __('label.success_add_video')],
            $response->getData(true)
        );
        $this->assertSame($expected, $this->persistedAttributes(), 'Web store() changed a persisted field.');

        // Shared path: the API's entry point must write the same record.
        $this->assertTrue(
            class_exists(ProducerVideoCreator::class),
            'The shared ProducerVideoCreator service must exist.'
        );
        $created = app(ProducerVideoCreator::class)->create($this->payload());
        $this->assertInstanceOf(Video::class, $created);
        $this->assertSame($expected, $this->persistedAttributes($created), 'The shared creator changed a persisted field.');
    }
}
