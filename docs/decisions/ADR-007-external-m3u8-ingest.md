# ADR-007: Accept pre-built m3u8 from the desktop app without transcoding

## Status
Accepted

## Date
2026-11-22

## Context
A PySide6 desktop client now transcodes to fMP4 HLS, pins every file to IPFS (one CID per file) and uploads a finished master playlist + metadata JSON. The server must accept these without running ffmpeg, and must not claim to have pinned content it did not pin.

## Decision
- `POST /vp/api/videos` (config `ingest_path`), multipart `m3u8` + `meta`, middleware from `ingest_middleware` (default `['api','auth:sanctum']`) plus a `vp:ingest` ability enforced in the controller. The host owns login.
- Pure `PlaylistValidator` (no framework state) enforces: ≤1 MiB, `#EXTM3U`, stream-inf present and matching rendition count, `duration ≤ VP_MAX_DURATION`, every URI `https` with host exactly equal to `VP_IPFS_GATEWAY_URL`'s host, path `/ipfs/{cidv1}`, no port/userinfo/query/fragment, no `#EXT-X-KEY`/`#EXT-X-SESSION-KEY`, every CID present in `cid_map`, `master_cid` in `cid_map`, rendition URLs present in the playlist.
- `ExternalAssetIngestor` persists `origin=external`, `playlist_url`, `master_cid`; `vp_pins` rows use `driver=external`, `status=external`; 422 aborts before any write. Idempotent by `master_cid` (200 existing / 201 new).
- `VP_EXTERNAL_MODERATION=review` (default) → `needs_review`; `approve()` on an external asset calls `markReady()` only — no `TranscodeJob`. Events `VideoNeedsReview`/`VideoReady` fire as usual.
- `PlaybackResolver` emits absolute gateway `master_url`, `encrypted=false`, absolute rendition URLs, no key route, and `origin: external` in the manifest.

## Alternatives Considered

### Re-transcode on the server
- Rejected: wasteful and would produce different CIDs from the ones already pinned.

### Encrypt external assets on ingest
- Rejected: IPFS content is immutable; encrypting already-pinned files is impossible without new CIDs. Policy states external assets are plaintext and public by CID.

## Consequences
- No ffmpeg/ProcessRunner call on the ingest path (asserted in tests by no local HLS directory + `Queue::assertNothingPushed()`).
- CID validation uses a base32 regex `b[a-z2-7]{58,}` — no new dependency, preserving the free/OSS and no-runtime-network constraints.
- Tests: `ExternalIngestTest` (9), `PlaybackTest` (1). Package suite: 69 tests, 231 assertions, 1 skipped (Kubo).
- Gate callbacks in tests must accept a nullable user (`fn ($user = null) => true`) or Laravel denies guests.
