# Producer Upload API

Version 1 — 2026-11-22. Token-authenticated API used by the desktop studio to publish
HLS content into the same `tbl_video` records the web producer panel manages.

These routes are **separate from the legacy global `Api-Token` API**. The legacy
endpoints (`/api/login`, `/api/get_category`, etc.) live behind the
`api.baseurl` / `apipurchasecode` / `apiauthtoken` middleware group in
`routes/api.php` and authenticate with the `Api-Token` + `ApiPurchaseCode` headers.
The producer upload routes below are deliberately registered **outside** that
group and authenticate with a scoped Sanctum bearer token instead. Do not send
`Api-Token` to these routes, and do not send a producer bearer token to the
legacy routes.

## Base URL and endpoints

All paths are prefixed with `/api` by `RouteServiceProvider`. The API exposes
eight route entries — login, logout, five read-only lookup GETs, and the create
endpoint — all listed below:

| Method | Path | Name | Auth | Purpose |
| --- | --- | --- | --- | --- |
| `POST` | `/api/producer/login` | `producer.api.login` | none (throttled) | Exchange email + password for a scoped token |
| `POST` | `/api/producer/logout` | `producer.api.logout` | bearer | Revoke the current token |
| `GET` | `/api/producer/types` | `producer.api.types` | bearer | Active content types |
| `GET` | `/api/producer/channels` | `producer.api.channels` | bearer | Active channels |
| `GET` | `/api/producer/categories` | `producer.api.categories` | bearer | Active categories |
| `GET` | `/api/producer/languages` | `producer.api.languages` | bearer | Active languages |
| `GET` | `/api/producer/casts` | `producer.api.casts` | bearer | Active casts (`?search=`, `?per_page=`) |
| `POST` | `/api/producer/videos` | `producer.api.videos.store` | bearer | Create a pending video (multipart) |

A global `throttle:api` (60 requests/minute) from the `api` middleware group also
applies to every route above, in addition to the named limits described below.

## Authentication

- Log in once per studio session with `POST /api/producer/login` using JSON
  `{"email": "...", "password": "..."}`. Only **active** producers
  (`tbl_producer.status = 1`) can log in.
- The response returns `token_type: "Bearer"`, the `token`, `expires_in`
  (minutes), and a small `producer` object. The token is a Sanctum personal
  access token with the single ability `producer:upload`.
- Default expiry is **720 minutes (12 h)** (`PRODUCER_TOKEN_EXPIRY_MINUTES`).
  The token's `expires_at` is set at login time; expired tokens are rejected.
- Send the token on every other request:

  ```http
  Authorization: Bearer <token>
  ```

- All non-login routes require `auth:sanctum`, the `producer:upload` ability, and
  an active producer account (`producer.active`). A token with any other
  ability is rejected with `403`. Ownership of created videos always comes from
  the token; a request-supplied `producer_id` is ignored.
- Log out with `POST /api/producer/logout` to revoke the token used for that
  request. The token is then invalid immediately.

Every authentication failure on login (unknown email, wrong password, inactive
producer, or a non-producer account with the same email) returns the **identical**
body, and every path runs exactly one bcrypt verification (a real stored hash or
a fixed dummy hash) so the endpoint cannot be used to enumerate accounts by
response body or by timing.

### Optional `Idempotency-Key`

`POST /api/producer/videos` accepts an optional `Idempotency-Key` header:

```http
Authorization: Bearer <token>
Idempotency-Key: 7f3c9e1a-studio-upload-0042
```

The key is scoped to the authenticated producer and cached for 24 h
(`producer_api.idempotency_ttl_minutes = 1440`). Replaying the same key with the
same producer returns the cached **successful** response (HTTP 201 body) without
creating a second video. Only successful responses are cached; a failed create
(422/413/500) is never cached, so it can be retried with the same key.

The check → create → cache-put sequence is serialized by a cache lock
`producer-create-lock:{producerId}:{key}`, so two concurrent requests with the
same key cannot both create a row. A replay waits up to
`PRODUCER_IDEMPOTENCY_LOCK_WAIT_SECONDS` (default 10 s, config
`producer_api.idempotency_lock_wait_seconds`) for the winner, then re-reads the
cache and returns its original 201 body. If the claim is still held and no
response was cached (for example, the winner crashed), the request is refused
with `409 Conflict` rather than risking a duplicate.

## Rate limits

| Limit | Rule | Key | Default env |
| --- | --- | --- | --- |
| Login | 5 requests/minute | lowercased `email` + client IP | `PRODUCER_LOGIN_RATE_LIMIT=5` |
| Create video | 20 requests/hour | authenticated producer id | `PRODUCER_CREATE_RATE_LIMIT=20` |

Login uses Laravel's named `throttle:producer-login` limiter, keyed by
`strtolower(email)|ip`. Create uses `throttle:producer-video-create`, keyed by the
producer id (falls back to the IP only when no producer is resolved). The
read-only lookups are **not** covered by the named create limiter, so refreshing
the studio form does not consume the create quota. Exceeding any limit returns
`429` with `{"message":"Too Many Attempts."}` and a `Retry-After` header.

## Configuration (`.env`)

Add these keys to your deployment `.env` (defaults shown; see `.env.example`):

```dotenv
# The validators hard-code HTTPS: studio m3u8 URIs MUST be
# https://<host>/ipfs/<cid> and vp_meta.gateway MUST be https://<host>.
# VP_IPFS_GATEWAY_URL is an ORIGIN (https + host, no path) and its host must
# match where those URIs resolve. IPFS_GATEWAY_URL is the client-facing base.
# Local example:
#   VP_IPFS_GATEWAY_URL=https://192.168.1.7
#   IPFS_GATEWAY_URL=https://192.168.1.7/vp-ipfs
# IPFS_GATEWAY_HOST is optional; when unset it defaults to the VP URL host.
IPFS_GATEWAY_HOST=

# Sanctum token lifetime in minutes (default 720 = 12 h).
PRODUCER_TOKEN_EXPIRY_MINUTES=720

# Login attempts per minute per email+IP; creates per hour per producer.
PRODUCER_LOGIN_RATE_LIMIT=5
PRODUCER_CREATE_RATE_LIMIT=20

# Seconds a replay of an Idempotency-Key waits for the in-flight create.
PRODUCER_IDEMPOTENCY_LOCK_WAIT_SECONDS=10
```

`VP_IPFS_GATEWAY_URL` (consumed by the VideoPipeline package as
`videopipeline.ingest_gateway_url`) is an **existing** required setting whenever
VP playback is enabled. `IPFS_GATEWAY_HOST` feeds `services.ipfs.gateway_host`
and is used by the app-level `IpfsM3u8Playlist` rule, while
**`VP_IPFS_GATEWAY_URL` feeds the package validator's expected host** and is also
used by VP ingest. Both should name the same host: if they disagree, the
app-level rule can accept a URI that the delegated validator then rejects with
422. When `IPFS_GATEWAY_HOST` is unset, `services.ipfs.gateway_host` now defaults
to the host parsed from `VP_IPFS_GATEWAY_URL`, so setting only the VP URL is
safe and the two validators agree. An explicitly set `IPFS_GATEWAY_HOST` always
wins.

## Fresh install / deployment

The Sanctum token table (`personal_access_tokens`) and the API's other schema
changes ship in two equivalent forms:

- `php artisan migrate` — the guarded migrations
  `2026_11_22_000005_create_personal_access_tokens_table.php` (standard Sanctum
  schema, including the unique `token` and composite `tokenable` indexes),
  `2026_11_22_000004_add_vp_asset_to_tbl_video.php`, and the approval /
  notification migrations create everything needed on a fresh install. The
  Sanctum migration is guarded by `Schema::hasTable`, so it is safe to run after
  importing the dump.
- `db/dt_live.sql` — the same `personal_access_tokens` table and indexes are
  declared in the install dump, so importing it first and then running
  `php artisan migrate` leaves the schema unchanged.

Neither path needs manual SQL. Migrations must be run (or the dump imported)
before calling `POST /api/producer/login`; otherwise tokens cannot be stored.

## Response envelopes

All responses are JSON. The success and validation envelopes are exact:

- **200 login:** `{"status":200,"message":"Login Successfully.","token_type":"Bearer","token":"...","expires_in":720,"producer":{"id":…,"name":"…","email":"…"}}`
- **200 logout:** `{"status":200,"message":"Logout Successfully."}`
- **200 lookups:** `{"status":200,"data":[…]}` — `data` is a flat JSON array; each
  element contains only the documented fields (see below). Cached 60 s.
- **201 create:** `{"status":201,"success":"Video Add Successfully.","data":{"id":…,"approval":"pending"}}`.
  `data.approval` is derived from the committed row (`pending` / `approved` /
  `rejected`), so it is `pending` for a fresh create. `data.vp_asset_id` is
  included **only** when the linked VP asset exists *and* the movie has been
  Approved; a fresh create is Pending, so it is normally absent.
- **422 validation / 413 oversize upload:** `{"status":422|413,"errors":["message", …]}`.
  `errors` is a **flat** array of human-readable strings (not a field-keyed
  object). Oversize uploads (playlist > 1 MB, `vp_meta` > 512 KB, subtitle >
  2 MB, image > 5 MB) use `413`; every other validation failure uses `422`.
- **401 failed login:** `{"status":401,"message":"Your Username and Password are Wrong."}`
  — wrong password, unknown email, inactive producer, or a non-producer account
  with the same email. Every failure is byte-identical so the endpoint cannot be
  used to enumerate accounts.
- **401 unauthenticated token:** `{"message":"Unauthenticated."}` — no token, or
  an unknown/revoked/expired bearer token on a protected route.
- **403 forbidden:** `{"status":403,"message":"This producer account is inactive."}`
  when the token's producer is disabled; Sanctum's ability check returns `403`
  for a token without `producer:upload`.
- **429 throttled:** `{"message":"Too Many Attempts."}` with `Retry-After`.
- **409 idempotency contention:** `{"status":409,"errors":["Video Not Added."]}`
  when the same key's create is still in flight and no successful response has
  been cached; retry the request. No duplicate is ever created.
- **500 create failure:** `{"status":500,"errors":["Video Not Added."]}` only
  when no content row was committed.

Message text is localized via `api_msg.*` and `label.*`; the strings above are
the English (`en`) values and may differ when the app locale is changed.

## Lookup response fields

Only active (`status = 1`) reference rows are returned, with queries/ordering
matching the web create form. Image URLs are resolved through `Common::getImage()`.

- `types`: `{"id","name","type"}` — active `Type`s ordered by `sort_order` asc.
- `channels`: `{"id","name"}` — active `Channel`s, newest first.
- `categories`: `{"id","name","image"}` — active `Category`s ordered by `sort_order` asc.
- `languages`: `{"id","name","image"}` — active `Language`s ordered by `sort_order` asc.
- `casts`: `{"id","name","type","image"}` — active `Cast`s ordered by id asc.
  Supports `?search=<substring>` (LIKE on name) and `?per_page=<n>` (clamped to
  1…5000, default all active up to 5000).

## Create: accepted fields and validation

`POST /api/producer/videos` is **`multipart/form-data`** (files), with these rules
enforced server-side by `StoreVideoRequest` and the custom rules. Nothing is
trusted from the client for identity, IDs, or gateway host.

Required:

| Field | Rule |
| --- | --- |
| `name` | string, 2–255 chars |
| `type_id` | integer; must exist in `tbl_type` with `status = 1` |
| `video_type` | integer; must equal the selected Type's `type` value |
| `channel_id` | required **iff** the type is `6`; otherwise optional; integer, active `tbl_channel` |
| `category_id[]` | array, ≥1; each integer, distinct, active `tbl_category` |
| `language_id[]` | array, ≥1; each integer, distinct, active `tbl_language` |
| `cast_id[]` | optional array; each integer, distinct, active `tbl_cast` |
| `video_upload_type`, `trailer_type`, `subtitle_type` | literal `server_video` only (other upload paths are not exposed) |
| `video_320` | uploaded **file**; validated by `IpfsM3u8Playlist` (see below) |
| `vp_meta` | uploaded file or raw JSON string; validated by `VpMeta` (see below) |
| `video_duration` | string exactly `HH:mm:ss` with minutes/seconds `00`–`59` (converted to milliseconds) |
| `is_premium`, `is_title`, `is_download`, `is_comment`, `is_like`, `is_rent` | required integer `0` or `1` |
| `price`, `rent_day` | required numeric ≥1 **iff** `is_rent = 1`; otherwise stored as `0` |

Optional:

| Field | Rule |
| --- | --- |
| `subtitle_1..3` | file, `SubtitleFile` rule (≤2 MB, UTF-8, SRT or VTT, extension must match detected format) |
| `subtitle_lang_1..3` | free-text string ≤50 chars; must be unique case-insensitively and paired 1:1 with a subtitle file (no fixed language catalogue exists) |
| `thumbnail`, `landscape` | file, ≤5 MB, content sniffed by `finfo` as PNG/JPEG/WebP (client MIME/filename ignored) |
| `description` | string ≤5000 chars |
| `release_date` | date in `Y-m-d` format |

All referenced IDs are existence-checked against the database with `status = 1`;
the API never creates reference rows. `is_download` is forced to `0` for any
non-`server_video` upload type (no-op for the API, which only allows
`server_video`).

### `video_320` playlist rules (`IpfsM3u8Playlist`)

- ≤1 MB; first line must be exactly `#EXTM3U`; at least one `#EXT-X-STREAM-INF`
  tag is required.
- **HTTPS is mandatory and not configurable.** Both validators hard-code the
  `https` scheme (`app/Rules/IpfsM3u8Playlist.php:150`,
  `PlaylistValidator.php:185,216`); an `http://` URI produces
  `"every URI must be an HTTPS URL on the configured IPFS gateway (/ipfs/{cid})"`
  and an `http://` `vp_meta.gateway` produces
  `"gateway must be the configured HTTPS IPFS origin"`. The validators only
  parse the URL string — they do not verify the certificate — so a locally
  trusted self-signed certificate satisfies them.
- Every non-comment line is a URI that must be HTTPS, on the configured IPFS
  gateway host (exactly `IPFS_GATEWAY_HOST` / the host of `VP_IPFS_GATEWAY_URL`),
  with the **bare** path `/ipfs/{cid}` — `{cid}` is a CIDv1 (`b[a-z2-7]{58,}`)
  and nothing may follow it. The app-level rule syntactically tolerates a
  trailing path (`/ipfs/{cid}/...`), but the delegated VideoPipeline validator
  does **not**: a URI such as `/ipfs/{cid}/360p.m3u8` is rejected. No port,
  userinfo, query string or fragment is allowed.
- `#EXT-X-KEY` and `#EXT-X-SESSION-KEY` tags are rejected (encrypted playlists
  are not accepted).
- The bytes are passed to VideoPipeline's `PlaylistValidator`, which additionally
  enforces these cross-checks against `vp_meta`: the number of renditions must
  equal the number of `#EXT-X-STREAM-INF` tags; every rendition URL must appear
  verbatim in the playlist's URI list; every playlist URI and rendition CID must
  be present in `cid_map`; `master_cid` must be in `cid_map`; and duration
  (≤3600 s) and gateway origin must agree.

### `vp_meta` rules (`VpMeta`)

- ≤512 KB, valid JSON object with required keys:
  `title`, `duration`, `has_audio`, `gateway`, `master_cid`, `renditions`, `cid_map`.
- `title`: non-empty string; `duration`: number of seconds 0–3600;
  `has_audio`: boolean.
- `gateway`: HTTPS origin of the configured IPFS host, with no port/userinfo/
  query/fragment and no path other than `/`.
- `master_cid`: CIDv1; `cid_map`: non-empty map of safe paths to CIDv1 values and
  must contain `master_cid`.
- `renditions`: non-empty array of objects each with
  `name`, `width`, `res_h`, `kbps`, `bandwidth`, `url`; numeric fields are
  non-negative; `url` must be an allowed HTTPS IPFS URL whose CID is in
  `cid_map`.

## Walkthrough: login → lookups → create → logout

Replace `<HOST>` (quoted in the curl commands so the shell does not interpret
`<`/`>` as redirection), `<TOKEN>`, the gateway host, and the CIDs with your own
values. The example playlist and `vp_meta` below are a consistent pair that
passes all checks when **both** `IPFS_GATEWAY_HOST=ipfs.example.com` and
`VP_IPFS_GATEWAY_URL=https://ipfs.example.com` are set. Each rendition uses its
own distinct bare `/ipfs/{cid}` URL.

### 1. Log in

```bash
curl -sS -X POST 'https://<HOST>/api/producer/login' \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  -d '{"email":"studio@example.com","password":"correct-horse-battery-staple"}'
```

A successful response:

```json
{
  "status": 200,
  "message": "Login Successfully.",
  "token_type": "Bearer",
  "token": "1|aBcDeFgHiJkLmNoPqRsTuVwXyZ0123456789",
  "expires_in": 720,
  "producer": {"id": 7, "name": "Studio Owner", "email": "studio@example.com"}
}
```

Export the token for the following calls:

```bash
export TOKEN='1|aBcDeFgHiJkLmNoPqRsTuVwXyZ0123456789'
```

### 2. Lookups

```bash
curl -sS 'https://<HOST>/api/producer/types' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

curl -sS 'https://<HOST>/api/producer/channels' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

curl -sS 'https://<HOST>/api/producer/categories' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

curl -sS 'https://<HOST>/api/producer/languages' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'

curl -sS 'https://<HOST>/api/producer/casts?search=amir&per_page=50' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Example `types` response:

```json
{
  "status": 200,
  "data": [
    {"id": 1, "name": "Movies", "type": 1},
    {"id": 2, "name": "Live TV", "type": 6}
  ]
}
```

Use the returned IDs for `type_id`, `category_id[]`, `language_id[]`, etc., and
set `video_type` to the chosen type's `type` value.

### 3. Create a video (multipart)

Prepare the master playlist that the studio pinned to IPFS
(`master.m3u8`):

```m3u8
#EXTM3U
#EXT-X-VERSION:6
#EXT-X-STREAM-INF:BANDWIDTH=800000,RESOLUTION=640x360,NAME=360p
https://ipfs.example.com/ipfs/bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdj
#EXT-X-STREAM-INF:BANDWIDTH=1500000,RESOLUTION=1280x720,NAME=720p
https://ipfs.example.com/ipfs/bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdk
```

Prepare the matching metadata (`vp_meta.json`):

```json
{
  "title": "Launch Film",
  "duration": 120,
  "has_audio": true,
  "gateway": "https://ipfs.example.com",
  "master_cid": "bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdi",
  "renditions": [
    {"name": "360p", "width": 640, "res_h": 360, "kbps": 800, "bandwidth": 800000, "url": "https://ipfs.example.com/ipfs/bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdj"},
    {"name": "720p", "width": 1280, "res_h": 720, "kbps": 1500, "bandwidth": 1500000, "url": "https://ipfs.example.com/ipfs/bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdk"}
  ],
  "cid_map": {
    "master.m3u8": "bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdi",
    "360p.m3u8": "bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdj",
    "720p.m3u8": "bafybeigdyrzt5sfp7udm7hu76uh7y26nf3efuylqabf3oclgtqy55fbzdk"
  }
}
```

Submit the create request (subtitles and images are optional; `vp_meta` may be
sent as a file as shown, or as a raw JSON string field):

```bash
curl -sS -X POST 'https://<HOST>/api/producer/videos' \
  -H "Authorization: Bearer $TOKEN" \
  -H 'Idempotency-Key: 7f3c9e1a-studio-upload-0042' \
  -H 'Accept: application/json' \
  -F 'name=Launch Film' \
  -F 'type_id=1' \
  -F 'video_type=1' \
  -F 'category_id[]=3' \
  -F 'language_id[]=1' \
  -F 'video_upload_type=server_video' \
  -F 'trailer_type=server_video' \
  -F 'subtitle_type=server_video' \
  -F 'video_duration=00:02:00' \
  -F 'is_premium=0' \
  -F 'is_title=0' \
  -F 'is_download=0' \
  -F 'is_comment=1' \
  -F 'is_like=1' \
  -F 'is_rent=0' \
  -F 'description=A short launch film.' \
  -F 'release_date=2026-11-22' \
  -F 'video_320=@/path/to/master.m3u8;type=application/vnd.apple.mpegurl' \
  -F 'vp_meta=@/path/to/vp_meta.json;type=application/json' \
  -F 'subtitle_lang_1=English' \
  -F 'subtitle_1=@/path/to/english.srt;type=text/plain' \
  -F 'thumbnail=@/path/to/thumbnail.jpg;type=image/jpeg' \
  -F 'landscape=@/path/to/landscape.jpg;type=image/jpeg'
```

For a `type` of `6`, also send `-F 'channel_id=<id>'`. For a rental
(`is_rent=1`), also send `-F 'price=9.99'` and `-F 'rent_day=7'`.

Success (HTTP 201):

```json
{
  "status": 201,
  "success": "Video Add Successfully.",
  "data": {"id": 42, "approval": "pending"}
}
```

A validation failure (HTTP 422) uses a flat `errors` array:

```json
{
  "status": 422,
  "errors": [
    "The video type must match the selected type.",
    "The subtitle 1 file is required for its language."
  ]
}
```

An oversize upload uses the same shape with `"status": 413`.

### 4. Log out

```bash
curl -sS -X POST 'https://<HOST>/api/producer/logout' \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

```json
{"status": 200, "message": "Logout Successfully."}
```

## Playback, VP ingest, and moderation

- Every API-created video is written with `status = 0` and
  `approval = Video::APPROVAL_PENDING` (Pending), so it is hidden from viewers
  until an admin approves it. **The new item is visible in the producer list as
  Pending; it is not publicly visible.**
- After the content row commits, the service calls VideoPipeline's external
  ingest with the validated playlist, `vp_meta`, and gateway host, then marks
  the asset ready so `/vp/manifest/{asset}` can serve it. Ingest is
  **best-effort**: if it fails, the failure is logged and the content row is
  kept with no `vp_asset_id`; direct m3u8 playback still works. `vp_asset_id` is
  therefore **optional** and may be absent even on a successful create.
- `tbl_video.approval` is the authoritative visibility gate. The panel renders
  the VP manifest player only for **Approved** movies, and both the create
  response and the mobile video payload (`Common::add_url_to_array()`) omit
  `vp_asset_id` until the movie is Approved. Pending videos never expose it.
- Two playback paths exist: the VideoPipeline manifest player
  (`/vp/manifest/{asset}`) when an asset is linked, and a direct hls.js fallback
  on the absolute IPFS m3u8 in `video_320` when it is not. Other (non-m3u8) files
  keep the original `<source type="video/mp4">` path.

### Deployment prerequisite: ADR-008 CORS

Browser playback of IPFS-hosted HLS segments requires the nginx CORS/Range change
described in `docs/decisions/ADR-008-ipfs-gateway-cors.md`. The gateway currently
runs with duplicate `Access-Control-Allow-Origin` headers and an allow-all policy;
browsers reject that. Until an operator installs the prepared nginx config
(`/tmp/opencode/setup-kubo-cors.sh` then `/tmp/opencode/install-vp-cors.sh`,
requiring sudo — not applied by this repository), playback of the IPFS segments
will fail in browsers even though the API create itself succeeds. Verify with a
preflight from an allowed origin → `204` with a single ACAO, a disallowed origin
→ no ACAO, and a Range GET → `206` with `Accept-Ranges`/`Content-Range`.

## Manual acceptance checklist

1. `POST /api/producer/login` with valid active credentials → 200 + token.
2. Call all five lookups with the bearer token → `{"status":200,"data":[…]}`.
3. `POST /api/producer/videos` with a valid IPFS m3u8 and consistent `vp_meta`
   (plus subtitles/images) → 201 with `data.id` and `data.approval = "pending"`.
4. Confirm the pending item appears in the producer video list.
5. Admin approves the movie; verify the VP manifest player (or the hls.js
   fallback) plays, subject to the ADR-008 CORS prerequisite above.
6. `POST /api/producer/logout` → 200; reusing the token → 401.

## Related documents

- Design: `docs/superpowers/specs/2026-11-22-producer-upload-api-design.md`
  (§D create validation/response, §E dual playback, §F conflict decisions).
- `docs/decisions/ADR-007-external-m3u8-ingest.md` — external m3u8 ingest.
- `docs/decisions/ADR-008-ipfs-gateway-cors.md` — gateway CORS prerequisite.
