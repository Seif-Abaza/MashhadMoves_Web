# Producer Upload API Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Token-authenticated producer API for the desktop studio that shares one creation service with the web form and supports HLS playback through both the VideoPipeline package and a direct fallback.

**Architecture:** Extract `Producer\VideoController::store()` persistence into `App\Services\ProducerVideoCreator`, called unchanged by web and API. New API routes sit outside the legacy global-token group, use Sanctum abilities, and validate m3u8/`vp_meta` through VideoPipeline's own `PlaylistValidator`. Success optionally ingests into VideoPipeline and stores `vp_asset_id` on the video.

**Tech Stack:** Laravel 10, Sanctum 3, PHPUnit (MySQL `movie_approval_test`), VideoPipeline package at `/var/www/packages/video-pipeline`, hls.js already vendored.

**Spec:** `docs/superpowers/specs/2026-11-22-producer-upload-api-design.md`

## Global Constraints

- Web `store()` behaviour must stay identical (regression test compares records).
- New videos: `status = 0`, `approval = Video::APPROVAL_PENDING`, counters 0.
- Producer identity always from the token; ignore request `producer_id`.
- API enforces producer `status = 1`; web login untouched.
- Lookups: active rows only (`status = 1`), same queries/ordering as `Producer\VideoController::create()`, exactly documented fields.
- m3u8 and `vp_meta` validation must use `Ssm\VideoPipeline\Ingest\PlaylistValidator`; no playlist rewriting.
- Both `IPFS_GATEWAY_HOST` and `VP_IPFS_GATEWAY_URL` must name the same HTTPS host.
- Idempotency: 24 h, per producer + key; only successful responses cached.
- Real HTTP codes: 201 success, 422 validation, 401/403 auth, 413 oversize, 429 throttle.
- Validation errors are a flat array of human-readable strings.

## Review Focus

- **A producer submits a foreign/HTTP/key-bearing playlist** — must be rejected with 422 before any row or file is written. → Task 5 tests `rejects_m3u8_with_foreign_host`, `rejects_m3u8_with_ext_x_key`, `rejects_non_https_uri`.
- **A request supplies `producer_id` or inactive/unknown reference IDs** — must be ignored/rejected; no cross-producer ownership. → Task 6 `ignores_producer_id_from_request`; Task 5 `rejects_unknown_or_inactive_category_language_cast`.
- **A file save fails mid-create** — must leave no video row and no written files. → Task 4 `no_partial_row_or_files_on_failure`.
- **The same idempotency key is retried, or a producer exceeds 20 creates/hour** — must return the original response / 429, never a duplicate. → Task 6 `idempotency_key_prevents_duplicate`, `rate_limit_applies`.
- **An approved vs pending video's VP player** — manifest player must appear only for Approved videos; pending ones use the direct hls.js path. → Task 7 `vp_player_only_for_approved_videos`.

---

### Task 1: Schema and configuration foundations

**Files:**
- Create: `database/migrations/2026_11_22_000004_add_vp_asset_to_tbl_video.php`
- Modify: `db/dt_live.sql`, `.env.example`, `config/services.php`, `config/producer_api.php`
- Test: `tests/Feature/ProducerApiSchemaTest.php`

**Interfaces:**
- Produces: `tbl_video.vp_asset_id` unsigned bigint nullable + index; config keys `services.ipfs.gateway_host`, `producer_api.token_expiry_minutes` (720), `producer_api.rate_limits.login` (5), `producer_api.rate_limits.create` (20), `producer_api.idempotency_ttl_minutes` (1440).

- [ ] **Step 1: Write the failing test**

```php
public function test_video_table_has_vp_asset_id_and_config_defaults_are_set(): void
{
    $this->assertTrue(Schema::hasColumn('tbl_video', 'vp_asset_id'));
    $this->assertSame('720', (string) config('producer_api.token_expiry_minutes'));
    $this->assertNotNull(config('services.ipfs.gateway_host'));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProducerApiSchemaTest`
Expected: FAIL — column/config missing.

- [ ] **Step 3: Implement migration, dump and config**

Migration adds `vp_asset_id` nullable unsignedBigInteger + index after `approval`, guarded by `Schema::hasColumn`, reversible. Add matching column + KEY to `tbl_video` in `db/dt_live.sql`. Add env keys `IPFS_GATEWAY_HOST=`, `PRODUCER_TOKEN_EXPIRY_MINUTES=720`, `PRODUCER_LOGIN_RATE_LIMIT=5`, `PRODUCER_CREATE_RATE_LIMIT=20` to `.env.example`; read them in the two config files.

- [ ] **Step 4: Run test to verify it passes and apply the migration locally**

Run: `php artisan test --filter=ProducerApiSchemaTest` → PASS; then `php artisan migrate --force` → migration DONE.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_11_22_000004_add_vp_asset_to_tbl_video.php db/dt_live.sql config/services.php config/producer_api.php .env.example tests/Feature/ProducerApiSchemaTest.php
git commit -m "feat: add VP asset column and producer API config"
```

---

### Task 2: Token authentication

**Files:**
- Modify: `app/Models/Producer.php`, `app/Helpers/functions.php`, `app/Providers/AppServiceProvider.php`, `routes/api.php`, `resources/lang/en/api_msg.php`
- Create: `app/Http/Middleware/EnsureProducerActive.php`, `app/Http/Controllers/Api/Producer/AuthController.php`, `tests/Support/CreatesProducerApiSchema.php`, `tests/Feature/ProducerApiAuthTest.php`

**Interfaces:**
- Consumes: config keys from Task 1.
- Produces: route names `producer.api.login`, `producer.api.logout`; middleware alias `producer.active`; `CreatesProducerApiSchema` trait (uses `CreatesMinimalContentSchema`, adds `tbl_category`, `tbl_language`, `tbl_cast`, `personal_access_tokens`, `vp_asset_id` column).

- [ ] **Step 1: Write the failing auth tests**

```php
login_succeeds_for_producer                 // 200 + token + producer{id,name,email}
login_fails_for_wrong_password              // 401, same message as unknown email
login_rejects_non_producer_with_same_message // 401, identical message
login_rejects_inactive_producer             // 401, identical message
login_is_throttled                          // 6th attempt in a minute -> 429
endpoints_require_token_and_ability         // no token -> 401; wrong ability -> 403
logout_revokes_token                        // token cannot be reused after logout
```

Use `$this->postJson(route('producer.api.login'), ['email'=>..., 'password'=>'secret123'])`. Producer fixture: `Producer::create([... 'email'=>'prod@example.test','password'=>Hash::make('secret123'),'status'=>1])`. Clear `RateLimiter` in `setUp()`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ProducerApiAuthTest`
Expected: FAIL — routes/controller missing.

- [ ] **Step 3: Implement auth**

Add `use Laravel\Sanctum\HasApiTokens;` to `Producer`. `AuthController@login`: generic `__('label.error_login')` for all failures, `RateLimiter::for('producer-login', ...)` keyed by `email|ip` with `Limit::perMinute(config('producer_api.rate_limits.login'))`, `createToken('studio', ['producer:upload'])` then set `expires_at` from config. `logout()` deletes `currentAccessToken()`. Add `EnsureProducerActive` checking `status = 1`; register alias and named rate limiter `producer-video-create` (per producer id) in `AppServiceProvider`. Make `Producer_Data()` prefer a Sanctum user that is a `Producer`, falling back to the session guard. Add API routes **outside** the existing legacy group in `routes/api.php`.

- [ ] **Step 4: Run auth tests and the existing web visibility test to verify no web regression**

Run: `php artisan test --filter=ProducerApiAuthTest` → PASS; `php artisan test --filter=ProducerMovieVisibilityTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Models/Producer.php app/Helpers/functions.php app/Providers/AppServiceProvider.php routes/api.php app/Http/Middleware/EnsureProducerActive.php app/Http/Controllers/Api/Producer/AuthController.php resources/lang/en/api_msg.php tests/Support/CreatesProducerApiSchema.php tests/Feature/ProducerApiAuthTest.php
git commit -m "feat: add producer token authentication API"
```

---

### Task 3: Read-only lookups

**Files:**
- Create: `app/Http/Controllers/Api/Producer/LookupController.php`, `tests/Feature/ProducerApiLookupTest.php`
- Modify: `routes/api.php`

**Interfaces:**
- Consumes: `producer.active` middleware, `Common::getImage()`.
- Produces: route names `producer.api.types|channels|categories|languages|casts`.

- [ ] **Step 1: Write failing lookup tests**

```php
lookups_return_only_active_items_in_web_order  // inactive excluded; category/language by sort_order; channel latest(); cast DB order
lookups_expose_only_documented_fields           // exact key sets per endpoint; image values are full URLs
```

Assert exact key arrays: `types => id,name,type`; `channels => id,name`; `categories => id,name,image`; `languages => id,name,image`; `casts => id,name,type,image`. Also assert `?search=` filters casts and `?per_page=` caps at 5000.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ProducerApiLookupTest`

- [ ] **Step 3: Implement lookups**

Controller methods mirror `Producer\VideoController::create()` queries, call `Common::getImage()` with folders `category`, `language`, `cast` (image type `normal`/`normal`/`profile`), and `->only(...)`/`->map()` to emit exactly the documented keys. `casts` applies `where('name','LIKE',...)` and `min(max((int)$request->per_page, 1), 5000)` with no per_page meaning all (cap 5000). Wrap each result in `Cache::remember('producer-lookup:...', 60, ...)`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter=ProducerApiLookupTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Api/Producer/LookupController.php routes/api.php tests/Feature/ProducerApiLookupTest.php
git commit -m "feat: add producer lookup endpoints"
```

---

### Task 4: Shared creation service and web regression

**Files:**
- Create: `app/Services/ProducerVideoCreator.php`, `tests/Feature/ProducerWebStoreRegressionTest.php`
- Modify: `app/Http/Controllers/Producer/VideoController.php` (`store()` body replaced by a call)

**Interfaces:**
- Consumes: `Video::APPROVAL_PENDING`, `Common::saveImage()/deleteImageToFolder()/getImage()/sendNotification()/NotificationConfiguration()`, helpers `Producer_Data`, `Storage_Type`, `String_Cut`, `Time_To_Milliseconds`.
- Produces: `ProducerVideoCreator::create(array $payload): Video`. Payload keys are the normalized `store()` field names; media values are `UploadedFile|string|null` (string = already-saved filename for web local). Sets `$video->vp_asset_id` only when the payload contains it.

- [ ] **Step 1: Write the failing regression test**

```php
public function test_web_store_records_are_identical_after_service_extraction(): void
{
    // capture the serialized Video attributes produced by the pre-refactor store()
    // (fixture JSON committed with the test), call store() with the same multipart payload,
    // assert every persisted field equals the fixture except id/timestamps.
}
```

Commit a fixture file `tests/Fixtures/web_store_expected.json` captured from the current `store()` on the test schema before refactoring.

- [ ] **Step 2: Run test to verify it fails before the service exists**

Run: `php artisan test --filter=ProducerWebStoreRegressionTest`

- [ ] **Step 3: Extract the service**

Move the full `store()` persistence block into `ProducerVideoCreator::create()`. Private `resolveMedia($value, $folder, $prefix, $storageType)` returns strings untouched and calls `saveImage()` for `UploadedFile`. Wrap row + file writes in `DB::transaction()`; track written filenames and delete them on `Throwable`. Dispatch notifications after commit, exactly as today. Replace the web `store()` body with payload construction + `$this->creator->create($payload)` + the same JSON response.

- [ ] **Step 4: Run regression and all existing feature tests**

Run: `php artisan test --filter=ProducerWebStoreRegressionTest` → PASS; `php artisan test` → all existing tests PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/ProducerVideoCreator.php app/Http/Controllers/Producer/VideoController.php tests/Feature/ProducerWebStoreRegressionTest.php tests/Fixtures/web_store_expected.json
git commit -m "refactor: extract shared producer video creator"
```

---

### Task 5: Strict validation rules and FormRequest

**Files:**
- Create: `app/Rules/IpfsM3u8Playlist.php`, `app/Rules/SubtitleFile.php`, `app/Rules/VpMeta.php`, `app/Http/Requests/Api/Producer/StoreVideoRequest.php`, `tests/Feature/ProducerApiValidationTest.php`

**Interfaces:**
- Consumes: `Ssm\VideoPipeline\Ingest\PlaylistValidator`, `InvalidExternalManifestException` with public `$errors`, `config('services.ipfs.gateway_host')`, `config('videopipeline.ingest_gateway_url')`.
- Produces: `StoreVideoRequest` whose `authorize()` is true and whose `rules()` covers every field in the spec; rules reusable by tests.

- [ ] **Step 1: Write failing validation tests**

```php
rejects_unknown_or_inactive_category_language_cast
rejects_type_video_type_mismatch
requires_channel_for_type_6
rent_requires_price_and_days
rejects_m3u8_with_foreign_host
rejects_m3u8_with_ext_x_key
rejects_non_https_uri
rejects_bad_subtitle
rejects_duplicate_subtitle_language
rejects_malformed_vp_meta
```

Build a valid multipart payload helper `validCreatePayload()` in the test and mutate one field per test. Assert 422 and `errors` is a flat array of strings.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ProducerApiValidationTest`

- [ ] **Step 3: Implement rules and FormRequest**

`IpfsM3u8Playlist` parses the uploaded file, then delegates to `app(PlaylistValidator::class)->validate($playlist, $metaJson, ['max_playlist_bytes'=>1048576,'gateway_url'=>config('videopipeline.ingest_gateway_url'),'max_duration'=>3600.0])`, mapping `$e->errors` to a single readable message; also asserts first line `#EXTM3U` and URL scheme/host rules as defense in depth. `SubtitleFile` checks finfo/UTF-8/≤2 MB, SRT or VTT parseability and extension agreement. `VpMeta` decodes JSON ≤512 KB and checks required keys `title,duration,has_audio,gateway,master_cid,renditions,cid_map`. `StoreVideoRequest` adds existence+status rules for IDs, `video_type` match via `Rule::in`/closure, conditional `channel_id`/`price`/`rent_day`, `HH:MM:ss` duration, flags 0/1, and image MIME rules.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter=ProducerApiValidationTest` → PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Rules app/Http/Requests/Api/Producer/StoreVideoRequest.php tests/Feature/ProducerApiValidationTest.php
git commit -m "feat: add producer video validation rules"
```

---

### Task 6: Create endpoint, rate limit, idempotency, notifications

**Files:**
- Create: `app/Http/Controllers/Api/Producer/VideoController.php`, `tests/Feature/ProducerApiCreateTest.php`
- Modify: `routes/api.php`

**Interfaces:**
- Consumes: `StoreVideoRequest`, `ProducerVideoCreator::create()`, route middleware `auth:sanctum,abilities:producer:upload,producer.active,throttle:producer-video-create`.
- Produces: route name `producer.api.videos.store`.

- [ ] **Step 1: Write failing create tests**

```php
creates_pending_content_owned_by_token_producer
ignores_producer_id_from_request
no_partial_row_or_files_on_failure
idempotency_key_prevents_duplicate
rate_limit_applies
notification_dispatched_like_web_flow
oversize_upload_returns_413               // playlist > 1 MB, subtitle > 2 MB, image > 5 MB, vp_meta > 512 KB
```

Use `Storage::fake('public')` and `Http::fake()` for OneSignal. Assert HTTP 201, envelope, DB row `status=0`, `approval=PENDING`, `producer_id` = token producer, `video_extension=m3u8`, `is_download=0` when not server_video (no-op), counters 0, `video_duration` in ms.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ProducerApiCreateTest`

- [ ] **Step 3: Implement the controller and routes**

`store(StoreVideoRequest $request)`: check `Idempotency-Key` in cache (key `producer-create:{id}:{key}`) and return the cached response on hit; build the normalized payload (identity from `$request->user()->id`, never input), call `ProducerVideoCreator::create()`, return `response()->json([...], 201)` with `data.id`, `data.approval = 'pending'`, and cache the successful response for 1440 minutes. Throttle via the named `producer-video-create` limiter (20/hour per producer). Validation exceptions are rendered as `{"status":422,"errors":[...all()]}` by overriding `failedValidation()` in `StoreVideoRequest`; when the failed rule is an oversize check (playlist > 1 MB, subtitle > 2 MB, image > 5 MB, `vp_meta` > 512 KB) the same override returns HTTP 413 with the same flat error shape.

- [ ] **Step 4: Run create tests and all feature tests**

Run: `php artisan test --filter=ProducerApiCreateTest` → PASS; `php artisan test` → all PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Api/Producer/VideoController.php routes/api.php tests/Feature/ProducerApiCreateTest.php
git commit -m "feat: add producer video create endpoint"
```

---

### Task 7: VideoPipeline ingest and HLS playback

**Files:**
- Modify: `app/Services/ProducerVideoCreator.php`, `app/Models/Common.php`, `resources/views/admin/video/index.blade.php`, `resources/views/producer/video/index.blade.php`, `app/Http/Controllers/Admin/VideoController.php`, `app/Http/Controllers/Producer/VideoController.php`
- Test: `tests/Feature/ProducerApiPlaybackTest.php`

**Interfaces:**
- Consumes: `Ssm\VideoPipeline\Ingest\ExternalAssetIngestor::ingest(string $playlist, string $metaJson): array{asset: VideoAsset, created: bool}`, `VideoAsset::approve()`, route `vp.manifest`, component `videopipeline-player`.
- Produces: `vp_asset_id` persisted on approved videos; preview modal uses VP player when present and approved, else hls.js for `.m3u8`, else the existing `<source type="video/mp4">`.

- [ ] **Step 1: Write failing playback tests**

```php
ingests_playlist_and_links_asset          // mock ExternalAssetIngestor; assert vp_asset_id persisted and approve() called
ingest_failure_keeps_content_row          // ingestor throws -> 201, vp_asset_id null, log written
vp_player_only_for_approved_videos        // DataTables JSON/Blade: VP player path only when approval=APPROVED and vp_asset_id set; pending shows hls.js fallback
api_payload_exposes_vp_asset_id_when_approved
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ProducerApiPlaybackTest`

- [ ] **Step 3: Implement ingest and playback wiring**

In the service after commit, call `app(ExternalAssetIngestor::class)->ingest($playlist, $metaJson)` inside `try/catch (\Throwable)`; on success `$result['asset']->approve()` and set `vp_asset_id` on the video with a separate `save()`; on failure `Log::warning()` and continue. Add `vp_asset_id` to `Common::add_url_to_array()` output only when `approval == APPROVED`. In both preview modals include the vendored `public/vendor/vp/hls.min.js`, set row data `vp_asset_id`, and in the `.video` click handler choose VP player / hls.js / plain source (destroy Hls on modal close). Document the ADR-008 nginx CORS prerequisite in the endpoint docs.

- [ ] **Step 4: Run playback tests and the full suite**

Run: `php artisan test --filter=ProducerApiPlaybackTest` → PASS; `php artisan test` → all PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/ProducerVideoCreator.php app/Models/Common.php resources/views/admin/video/index.blade.php resources/views/producer/video/index.blade.php app/Http/Controllers/Admin/VideoController.php app/Http/Controllers/Producer/VideoController.php tests/Feature/ProducerApiPlaybackTest.php
git commit -m "feat: link VP ingest and HLS playback for producer videos"
```

---

### Task 8: Documentation and manual acceptance

**Files:**
- Create: `docs/api/producer-upload-api.md`
- No tests; verification is the manual curl run.

- [ ] **Step 1: Document endpoints**

Include curl examples for login → lookups → create (multipart with m3u8, subtitles, images, `vp_meta`), plus logout. Document headers (`Authorization: Bearer`, `Idempotency-Key`), exact response envelopes, new `.env` keys with defaults, the 5 endpoints, rate limits, error codes, and the ADR-008 CORS prerequisite.

- [ ] **Step 2: Verify routes and run the full suite**

Run: `php artisan route:list | grep producer.api` → all routes present; `php artisan test` → all PASS.

- [ ] **Step 3: Commit**

```bash
git add docs/api/producer-upload-api.md
git commit -m "docs: document producer upload API"
```

---

### Final verification

- [ ] `php artisan test` — all tests pass.
- [ ] `php artisan route:list | grep -E 'producer.api|vp.manifest'` — expected routes present.
- [ ] Manual curl: login → types/categories/casts → create with a valid IPFS m3u8 and `vp_meta` → pending item visible in producer list → admin approves → VP manifest player or hls.js fallback plays (subject to ADR-008 CORS).
