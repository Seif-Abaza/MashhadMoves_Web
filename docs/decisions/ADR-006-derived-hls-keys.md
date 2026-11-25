# ADR-006: Derive per-asset HLS keys from one master keyring

## Status
Accepted

## Date
2026-11-22

## Context
The `ssm/video-pipeline` package generated an independent random 16-byte AES key per asset, stored with Laravel `Crypt` in `vp_assets.encrypted_key`. That means N secrets to back up and rotate. A single shared raw key would be simpler but would expose every video if leaked. A static IV would weaken CBC across segments.

## Decision
- One master keyring in `.env`: `VP_KEY_MASTER_V1…V16` (base64; decoded ≥32 bytes) plus `VP_KEY_ACTIVE_VERSION`.
- Per-asset key = `hash_hkdf('sha256', secret_of_version_v, 16, 'vp-hls-aes128|' . $asset->id)`. No salt; the asset id is the info string.
- Keep the HLS-default IV = 128-bit big-endian media sequence number. No `VP_AES_IV`.
- New assets store only `key_version`; raw bytes never touch disk, logs, segments or IPFS. Legacy assets (`encrypted_key != null && key_version == null`) keep their stored key through the same `KeyProvider`.
- Validation fails closed: bad base64, short value, placeholder (`changeme`, empty, all-same bytes), missing active version → `InvalidKeyConfigurationException`; `KeyController` returns 503; `video:doctor` reports status without printing secrets.
- Key route gains `throttle` and an identical 404 for unknown/denied assets.

## Alternatives Considered

### One global raw key
- Rejected: a single leak exposes every asset, and rotation requires re-encrypting everything.

### Keep independent random keys, back them all up
- Rejected: operational burden; rotation still needs per-asset rewrites.

### Static IV
- Rejected: reusing an IV under one key breaks CBC semantic security.

## Consequences
- A leaked master secret has a large blast radius (every asset under that version); per-asset derivation limits the damage of a leaked *single* key. Rotation protects future assets only and does not revoke distributed content; old secrets must remain in the keyring.
- `VP_KEY_MASTER_V1` was generated and added to the host `.env` (value not recorded in docs).
- Optional `video:reencrypt` and `PinExternalJob` were not implemented (prompt marked them optional); documented in the package README known limits.
- Tests: `KeyProviderTest` (5), `EncryptionTest` (2 new), `KeyControllerTest` (4), including legacy fallback and fail-closed cases.
