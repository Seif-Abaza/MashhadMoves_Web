# ADR-005: Expose client connection endpoints through `general_setting`

## Status
Accepted

## Date
2026-11-22

## Context
The desktop/mobile client needs three URLs: the platform API base, the IPFS gateway, and the Kubo RPC API. The VideoPipeline package emits `ipfs_gateway_url` in playback manifests but has no `api_base_url`, and the host app had no such config. Hardcoding the LAN IP in clients would break when accessed through the local domain or a different address.

## Decision
- `config/client_endpoints.php` holds the three values with env overrides (`API_BASE_URL`, `IPFS_GATEWAY_URL`, `IPFS_API_URL`, `VP_KUBO_PUBLIC_PATH`).
- `ApiBaseUrl` middleware, attached to the API route group, derives `api_base_url` and `ipfs_gateway_url` from `$request->getSchemeAndHttpHost()` at request time. `ipfs_api_url` reads the Kubo RPC setting (`VP_KUBO_RPC`, default `http://127.0.0.1:5001`).
- `HomeController::general_setting()` appends the three as ordinary `{key, value}` rows, so existing clients that already fetch settings need no new endpoint.

Observed values:
| key | via LAN IP | via local domain |
|---|---|---|
| `api_base_url` | `http://192.168.1.7/public/api` | `http://starshortmove.local/public/api` |
| `ipfs_api_url` | `http://127.0.0.1:5001` | same |
| `ipfs_gateway_url` | `http://192.168.1.7/vp-ipfs` | `http://starshortmove.local/vp-ipfs` |

## Alternatives Considered

### Dedicated `/api/client_config` endpoint
- Pros: cleaner separation.
- Cons: new contract for every client; the settings endpoint is already the discovery point. Rejected for now.

### Env-only absolute values
- Cons: wrong host when the same app is reached by domain and IP; would need per-deployment env edits. Rejected.

## Consequences
- Existing `general_setting` consumers see three new rows (additive, non-breaking).
- Kubo RPC is bound to `127.0.0.1` by design; a remote client cannot use `ipfs_api_url` directly. It is informational — pin management stays server-side.
- `/vp-ipfs` on the LAN IP required widening the LAN vhost to the read-only VideoPipeline media locations (ADR-004).
