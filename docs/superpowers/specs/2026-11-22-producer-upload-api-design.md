# Producer Upload API (VideoPipeline Studio) — Design

Date: 2026-11-22
Scope: new token-authenticated producer API + shared creation service + HLS playback support (direct and via VideoPipeline). Web producer panel behaviour must not change.

## Intent / why

The desktop studio transcodes to HLS, pins segments to IPFS, and wants to publish content into the same `tbl_video` records the producer panel manages. Today the only creation path is the session-guarded web form, which posts pre-uploaded filenames for local storage and raw files for S3, and has no API. We need one canonical creation service used by both paths, with strict server-side validation (never trusting the client), and playback support for the absolute-IPFS m3u8 the studio produces.

## Step 0 findings (read before writing code)

- **`Producer\VideoController::store()`** (`app/Http/Controllers/Producer/VideoController.php:164-370`): validates a subset of fields, pulls `Producer_Data()` and `Storage_Type()`, writes ~40 columns including `status = 0`, `approval = PENDING`, counters 0, `video_extension` from the last dot-segment of `video_320`, `video_duration` via `Time_To_Milliseconds`, and dispatches OneSignal pushes gated by `NotificationConfiguration('add_movies'|'add_upcoming_content'|'add_channel_content'|'add_kids_content')`. It accepts **pre-uploaded filename strings** for local storage (plupload → `/admin/video/saveChunk`) and **raw `UploadedFile`s** for S3/Wasabi (`Common::saveImage()`). `thumbnail`/`landscape` are always raw files (or TMDb URL strings).
- **`Common`**: `saveImage()` returns only a generated filename and moves/stores the file; `getVideo()` returns `""` unless a file with that exact name exists on the configured disk; `getImage()` returns full URLs with placeholders. `sendNotification()` is fire-and-forget cURL to OneSignal.
- **`Producer_Data()`** (`app/Helpers/functions.php:155-162`): session-based (`Auth::guard('producer')->user()`), returns the Eloquent `Producer` or a redirect. **The web login checks only email+password and never checks `status`.** `tbl_producer.status`: `0 = Inactive, 1 = Active`; there is no producer approval column.
- **Sanctum**: installed (`^3.2`) but unused — no `HasApiTokens`, no app `PersonalAccessToken` model, no `personal_access_tokens` migration, no `createToken()`/`auth:sanctum` usage. Existing API auth is a global shared `Api-Token` header (`ApiAuthToken` + `ApiPurchaseCode`) — the new routes must sit **outside** that group.
- **Lookups on the web create page** (`Producer\VideoController::create()`, lines 153-157): `Channel::where('status',1)->latest()`, `Category`/`Language` `where('status',1)->orderBy('sort_order','asc')`, `Cast::where('status',1)`, plus active `Type`s. Selects use numeric IDs as values.
- **Subtitles**: the form's plupload accepts `mp4,srt` (not `vtt`); the S3 inputs accept only `.mp4`; `subtitle_lang_1..3` are **free-text inputs**, not a fixed set of offered values. No panel player renders subtitle tracks.
- **`video_duration`**: `HH:mm:ss` exactly → `Time_To_Milliseconds()` → integer milliseconds.
- **`video_extension`**: written from `video_320`, **never read anywhere** (no player/query uses it).
- **Playback (critical contradiction)**: the admin/producer preview modal is `<video><source type="video/mp4">` with no hls.js and no `video_extension` branch. `getVideo()` returns `""` for an IPFS m3u8 filename unless a matching local file exists. No browser except Safari plays HLS natively. The IPFS gateway CORS fix in `docs/decisions/ADR-008-ipfs-gateway-cors.md` was **prepared but never applied** (sudo unavailable) — browser playback of IPFS segments will still fail until nginx is configured. The repo already contains a tested HLS player in the VideoPipeline package (`public/vendor/vp/hls.min.js`, `public/vendor/vp/vp-player.js`, `<x-videopipeline-player>`, `/vp/manifest/{id}`) and an external-ingest path for pre-built m3u8 (`POST /vp/api/videos`, ADR-007) with strict HTTPS-gateway-host validation.

## Goals

1. Producer can log in with email/password and receive a scoped Sanctum token (ability `producer:upload`).
2. Read-only lookup endpoints expose only active reference data with documented fields.
3. Create endpoint mirrors web persistence through a single shared service, with much stricter validation and real HTTP status codes.
4. Producer identity always comes from the token; request-supplied `producer_id` is ignored.
5. Every created video is Pending + hidden and owned by the token producer.
6. Both playback paths work: direct hls.js fallback for the m3u8 in `video_320`, and VideoPipeline ingest + manifest player via a linked `vp_asset_id`.
7. Comprehensive feature tests and endpoint documentation.

## Non-goals / anti-goals

- No changes to web login, web `store()` validation rules, or web request shapes.
- No client-side trust: no ID creation, no playlist rewriting, no acceptance of foreign gateway hosts.
- No email/push auth flows, no producer self-registration, no new role system.
- No fixing nginx CORS in this repo (documented as a deployment prerequisite).
- No replacement of the existing global `Api-Token` API; these are separate routes.
- No TMDb import through the API.

## Constraints

- Laravel 10, PHPUnit with MySQL test DB (`movie_approval_test`), Sanctum 3, existing Blade/DataTables admin panel.
- `Video::APPROVAL_PENDING = 0`; new videos must have `status = 0`.
- Files land in `storage/app/public/content` for local storage; storage type is the global `Storage_Type()` setting.
- Web `store()` must keep producing byte-identical records for the same payload (regression test).
- Notifications must remain gated by `NotificationConfiguration` and dispatched exactly as the web path.

## Approaches considered

1. **Token API + shared service + direct hls.js only** — smallest; leaves the already-solved HLS/CORS/manifest problem to clients. Rejected by the human partner.
2. **Token API + shared service + VideoPipeline ingest/player only** — uses the tested package player, but creates a hard dependency between content creation and the VP package and drops the direct-m3u8 path.
3. **Token API + shared service + BOTH playback paths — SELECTED.** Ingest into VP for the tested manifest player and keep a direct hls.js fallback on the m3u8 URL; store `vp_asset_id` on the video so the panel can choose. Costs more work and one extra column, but matches the request and gives a working fallback if VP ingest is unavailable.

## Decided design

### A. Shared creation service (non-negotiable)
- New `App\Services\ProducerVideoCreator` with one entry point `create(array $payload): Video`.
- Both `Producer\VideoController::store()` (after its existing validation) and the API controller build the same normalized payload and call it. No duplicated persistence code.
- Media values in the payload may be `UploadedFile` (API / web S3) **or** a plain string filename already saved by plupload (web local). A private `resolveMedia()` keeps the string path untouched (web-identical) and calls `Common::saveImage()` only for `UploadedFile`.
- `DB::transaction()` covers the row insert and all file saves; a `$writtenFiles` list is rolled back with `Common::deleteImageToFolder()` on any failure. Notifications fire **after commit**, matching current web behaviour (a notification failure must not roll back content).

### B. Auth
- Add `HasApiTokens` to `App\Models\Producer`; add a standard Sanctum `personal_access_tokens` migration (guarded by `Schema::hasTable`).
- `POST /api/producer/login`: generic failure message for unknown email / bad password / inactive producer / non-producer; `RateLimiter` key `producer-login:{email}|{ip}`, 5/min. Token ability `producer:upload`; `expires_at` set from `config('producer_api.token_expiry_minutes', 720)` (12 h default).
- `POST /api/producer/logout` revokes the current token.
- A small `EnsureProducerActive` middleware checks `status = 1`. `Producer_Data()` is made API-aware: prefer `Auth::guard('sanctum')->user()` when it is a `Producer`, otherwise use the existing session guard — web flow unchanged.
- New routes live **outside** the existing `api.baseurl`/`apipurchasecode`/`apiauthtoken` group in `routes/api.php`.

### C. Lookups
- `Api\Producer\LookupController` with `types`, `channels`, `categories`, `languages`, `casts`; same queries/ordering as `create()`; project only documented fields; image URLs via `Common::getImage()`; `casts` supports `?search=` and `?per_page=` (default all, cap 5000); `Cache::remember(..., 60s)`.

### D. Create validation and response
- `StoreVideoRequest` (FormRequest) with flat 422 errors from `$validator->errors()->all()`.
- Custom rules: `IpfsM3u8Playlist` (≤1 MB, first line `#EXTM3U`, every URI https + host exactly `config('services.ipfs.gateway_host')` from `IPFS_GATEWAY_HOST`, path `/ipfs/{cid}…`, no userinfo/query/fragment, reject `#EXT-X-KEY`/`#EXT-X-SESSION-KEY`, content decided by parsing bytes); `SubtitleFile` (UTF-8, ≤2 MB, `.srt` or `.vtt`, parseable, extension matches detected format); image rule uses `finfo` MIME + size.
- All referenced `type_id`, `channel_id`, `category_id[]`, `language_id[]`, `cast_id[]` must exist with `status = 1`; `video_type` must equal the chosen Type's `type`; `channel_id` required iff type `type == 6`.
- `price`/`rent_day` required iff `is_rent = 1`, else stored 0. `video_upload_type`/`trailer_type`/`subtitle_type` = `server_video` only; `is_download` forced to 0 otherwise (no-op for the API).
- `vp_meta` JSON ≤512 KB is validated **against the VideoPipeline ingest metadata schema** (`title`, `duration`, `has_audio`, `gateway`, `master_cid`, `renditions`, `cid_map`) and forwarded to the ingest service; malformed meta → 422. Human decision (1A).
- Rate limit: named `throttle:producer-video-create`, 20/hour keyed by producer id. Idempotency: `Idempotency-Key` header cached 24 h per producer; only successful responses are cached.
- Success: HTTP 201 with `{"status":201,"success":<label.success_add_video>,"data":{"id":…,"approval":"pending","vp_asset_id":…}}`.

### E. Dual playback
- New nullable `vp_asset_id` column on `tbl_video` (+ migration + `db/dt_live.sql`), indexed.
- After a successful create, call the VideoPipeline external-ingest service directly (not over HTTP) with the validated playlist, validated `vp_meta` and gateway host; store the returned asset id on the video. Ingest failure is **best-effort**: log it, keep the content row, and omit `vp_asset_id` — the direct m3u8 fallback still works. (Decision: content creation must not fail because an optional playback enhancement is down.)
- On successful ingest, call the VP service's `markReady()` so the asset is immediately playable through `/vp/manifest/{id}`; **`tbl_video.approval` remains the authoritative visibility gate** — the panel renders the VP player only for Approved movies, and API responses omit `vp_asset_id` until Approved. Human decision (2A).
- Admin/producer preview modal: if the row has a `vp_asset_id`, render/use the existing `<x-videopipeline-player>`; otherwise detect `.m3u8` and use the vendored `hls.min.js` with native-HLS fallback; keep the current `<source type="video/mp4">` path for other files. Expose `vp_asset_id` to the DataTables row.
- Add `vp_asset_id` to the API's `add_url_to_array()` output so mobile clients can request `/vp/manifest/{id}`.

### F. Decisions where the prompt conflicts with the codebase
- **Producer "status checks"**: the web panel has none; the API will enforce `status = 1` only. No web login change.
- **Subtitle languages**: the web form offers free text, not a fixed set; the API will require non-empty ≤50-char strings, unique case-insensitively, each with a file. No "offered values" list exists to validate against.
- **Subtitle formats**: web accepts `.srt` (plupload also `.mp4`, S3 only `.mp4`) and no player renders tracks; per the prompt the API accepts `.srt` and `.vtt` with content/extension agreement.
- **Image size limit**: the web form has no server-side validation; the API will use 5 MB per image (at least as strict as the client-side picker).
- **CORS**: cannot be fixed in code; document the ADR-008 nginx change as a prerequisite for browser playback of IPFS segments.

## Tests (all to be written)

Auth (7), lookups (2), create (~15 including all prompt-named cases), dual-write/playback (2), plus a web `store()` regression that compares records before/after the shared-service extraction. HTTP status codes and flat error arrays are asserted.

## Builder check — questions and answers

- **`vp_meta` forwarding** — asked the human partner; answer **A**: structurally validate against the VP ingest schema and forward it, malformed meta → 422. Documented in §D/§E.
- **VP moderation / `needs_review`** — asked the human partner; answer **A**: mark the asset ready at creation, with `tbl_video.approval` as the sole visibility gate. Documented in §E.
- **Lookup response fields** — answered already by the prompt's table: exactly `types(id,name,type)`, `channels(id,name)`, `categories(id,name,image)`, `languages(id,name,image)`, `casts(id,name,type,image)`. `rent_price_list` is not requested and is out of scope.
- **Gateway host / CID rules** — my call: the API reuses VideoPipeline's `PlaylistValidator` as the single source of truth so the two stages cannot disagree. `IPFS_GATEWAY_HOST` and `VP_IPFS_GATEWAY_URL` must resolve to the same host; deployments set both. Cost if wrong: an operator who sets only one gets ingest failures logged while direct-m3u8 playback still works.

## Decisions I made that the prompt did not cover

- `vp_asset_id` nullable column + best-effort ingest (content row survives VP failure).
- Only successful create responses are cached for idempotency.
- API enforces producer `status = 1`; the web login is untouched.
- Free-text subtitle language names (no catalogue exists).
- 5 MB image cap; `.srt`/`.vtt` accepted.
- `vp_asset_id` added to API video payloads, hidden until the movie is Approved.
