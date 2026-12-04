<?php

namespace Tests\Feature;

use App\Http\Controllers\Producer\VideoController;
use App\Models\Category;
use App\Models\Language;
use App\Models\Producer;
use App\Models\Review;
use App\Models\Type;
use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesProducerApiSchema;
use Tests\TestCase;

final class ProducerReviewsPageTest extends TestCase
{
    use CreatesProducerApiSchema;

    private Producer $producer;
    private Video $video;
    private Type $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProducerApiSchema();

        Schema::dropIfExists('tbl_video');
        Schema::create('tbl_video', function (Blueprint $table): void {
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

        Schema::dropIfExists('tbl_general_setting');
        Schema::create('tbl_general_setting', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        foreach ([
            'app_name' => 'Mashhad Movies', 'app_logo' => '',
            'app_logo_storage_type' => 1, 'app_favicon' => '',
            'currency' => '$', 'currency_symbol' => '$',
        ] as $key => $value) {
            DB::table('tbl_general_setting')->insert(['key' => $key, 'value' => $value]);
        }

        Schema::table('tbl_notification', function (Blueprint $table): void {
            $table->unsignedInteger('producer_id')->default(0);
            $table->unsignedTinyInteger('is_read')->default(0);
        });

        Schema::dropIfExists('tbl_review');
        Schema::create('tbl_review', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('video_type');
            $table->unsignedInteger('sub_video_type')->default(0);
            $table->unsignedInteger('video_id');
            $table->unsignedInteger('rating');
            $table->text('review_text');
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('tbl_user');
        Schema::create('tbl_user', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_name')->nullable();
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('image')->nullable();
            $table->unsignedTinyInteger('storage_type')->default(1);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        $this->type = Type::create(['name' => 'Movies', 'type' => 1, 'status' => 1]);
        Category::create(['name' => 'Action', 'status' => 1]);
        Language::create(['name' => 'English', 'status' => 1]);

        $this->producer = Producer::create([
            'user_name' => 'studio', 'full_name' => 'Studio Owner',
            'email' => 'studio@example.test', 'password' => Hash::make('secret123'),
            'status' => 1,
        ]);
        $this->video = Video::create($this->videoRow([
            'name' => 'My Movie', 'producer_id' => $this->producer->id,
        ]));

        $user = User::create([
            'user_name' => 'alice', 'full_name' => 'Alice Viewer',
            'email' => 'alice@example.test', 'password' => Hash::make('secret123'),
        ]);
        Review::create([
            'user_id' => $user->id, 'video_type' => 1, 'sub_video_type' => 1,
            'video_id' => $this->video->id, 'rating' => 5,
            'review_text' => 'Absolutely wonderful film', 'status' => 1,
        ]);

        $this->withoutMiddleware(\App\Http\Middleware\Installation::class);
        $this->actingAs($this->producer, 'producer');
    }

    private function videoRow(array $overrides = []): array
    {
        return array_merge([
            'type_id' => $this->type->id, 'video_type' => 1, 'channel_id' => 0,
            'producer_id' => $this->producer->id, 'category_id' => '1',
            'language_id' => '1', 'cast_id' => '', 'name' => 'Movie',
            'storage_type' => 2, 'thumbnail' => '', 'landscape' => '',
            'description' => '', 'video_storage_type' => 2,
            'video_upload_type' => 'server_video', 'video_320' => '',
            'video_480' => '', 'video_720' => '', 'video_1080' => '',
            'video_extension' => 'mp4', 'video_duration' => 0,
            'trailer_storage_type' => 2, 'trailer_type' => '', 'trailer_url' => '',
            'subtitle_storage_type' => 2, 'subtitle_type' => '', 'subtitle_lang_1' => '', 'subtitle_1' => '',
            'subtitle_lang_2' => '', 'subtitle_2' => '', 'subtitle_lang_3' => '',
            'subtitle_3' => '', 'release_date' => '', 'is_premium' => 0,
            'is_title' => 0, 'is_download' => 0, 'is_comment' => 0,
            'is_like' => 0, 'is_rent' => 0, 'price' => 0, 'rent_day' => 0,
            'avg_rating' => 5, 'total_review' => 1, 'total_view' => 0,
            'total_like' => 0, 'status' => 1, 'approval' => 1,
        ], $overrides);
    }

    public function test_reviews_page_shows_rating_review_user_and_date(): void
    {
        $response = $this->get('/producer/reviews/'.$this->video->id.'/'.$this->type->id);

        $response->assertOk();
        $response->assertSee('Alice Viewer');
        $response->assertSee('Absolutely wonderful film');
        $response->assertSee('My Movie');
        $response->assertSee(now()->format('d M Y'));
    }

    public function test_producer_cannot_open_reviews_for_another_producers_video(): void
    {
        $other = Producer::create([
            'user_name' => 'other', 'full_name' => 'Other Studio',
            'email' => 'other@example.test', 'password' => Hash::make('secret123'),
            'status' => 1,
        ]);
        $foreignVideo = Video::create($this->videoRow([
            'name' => 'Foreign Movie', 'producer_id' => $other->id,
        ]));

        $response = $this->get('/producer/reviews/'.$foreignVideo->id.'/'.$this->type->id);

        $response->assertStatus(404);
    }

    public function test_video_list_action_links_to_reviews_page(): void
    {
        $response = (new VideoController())->index(Request::create('/', 'GET', [
            'draw' => 1, 'start' => 0, 'length' => 10,
        ], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']), $this->type->id);

        $data = json_decode($response->getContent(), true);
        $row = collect($data['data'])->firstWhere('name_col', '<div style="text-align:left;">My Movie</div>');
        $this->assertNotNull($row);
        $this->assertStringContainsString(
            '/producer/reviews/'.$this->video->id.'/'.$this->type->id,
            $row['action'],
        );
    }
}
