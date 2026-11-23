# IPFS + VideoPipeline operations (local LAN)

Date: 2026-11-23. Scope: the video-pipeline stack used by VideoPipeline Studio.

## Requested client endpoints

Configured in `.env` (read by `config/client_endpoints.php` and surfaced by the API config endpoint):

```
IPFS_API_URL=http://192.168.1.7:5001
IPFS_GATEWAY_URL=http://192.168.1.7/vp-ipfs
VP_IPFS_GATEWAY_URL=http://192.168.1.7/vp-ipfs
```

`VP_IPFS_GATEWAY_URL` is also required: the VideoPipeline `PlaylistValidator` accepts studio m3u8 URIs only when their host matches this value. Without it, every create request would be rejected with 422.

## Current state (verified 2026-11-23)

| Check | Result |
|---|---|
| `ipfs.service`, `nginx.service` | active |
| Kubo API `127.0.0.1:5001` | OK |
| Kubo gateway `127.0.0.1:8080/ipfs/{cid}` | OK |
| `http://192.168.1.7/vp-ipfs/{cid}` | **200 — works** |
| `http://192.168.1.7/vp-ipfs/ipfs/{cid}` (URL the validator generates) | **301 → 403 — broken** |
| `IPFS_API_URL` at `192.168.1.7:5001` | **unreachable — Kubo is loopback-only** |
| CORS on public media paths | **broken — duplicate `Access-Control-Allow-Origin: *`** (ADR-008 not installed) |
| Range GET | **301 instead of 206** |
| nginx configs in `deploy/nginx/` | syntax validated OK, not yet installed |

## Doctor script

```bash
cd /var/www/admin_panel
./scripts/ipfs-vp-doctor.sh check     # read-only diagnostics; no sudo
./scripts/ipfs-vp-doctor.sh test      # pin/read/unpin round-trip + Laravel test suite
```

It exits non-zero if any required check fails. It never changes system config in these modes.

## Advanced steps that require root/sudo

### 1. Install the hardened nginx CORS/Range config (ADR-008)

```bash
cd /var/www/admin_panel
sudo ./scripts/ipfs-vp-doctor.sh run-cors
```

This backs up both `/etc/nginx/snippets/videopipeline-{http,stream}.conf`, installs the reviewed copies from `deploy/nginx/`, runs `nginx -t`, and reloads nginx. The new config:

- emits exactly one `Access-Control-Allow-Origin` from an exact-origin allowlist (`starshortmove.local`, `192.168.1.7`, `localhost`), with `Vary: Origin`;
- hides all upstream Kubo `Access-Control-*` headers before adding its own;
- answers `OPTIONS` with 204 in both the public location and the gateway fallback;
- forwards `Range`/`If-Range`, enables `proxy_force_ranges`, and caches only 200 responses;
- accepts **both** path shapes — `/vp-ipfs/{cid}/...` and `/vp-ipfs/ipfs/{cid}/...` — so the validator-generated `playlist_url` works.

Manual equivalent if you prefer:

```bash
sudo cp /var/www/admin_panel/deploy/nginx/videopipeline-http.conf  /etc/nginx/snippets/videopipeline-http.conf
sudo cp /var/www/admin_panel/deploy/nginx/videopipeline-stream.conf /etc/nginx/snippets/videopipeline-stream.conf
sudo nginx -t && sudo systemctl reload nginx
```

### 2. Expose the Kubo API on the LAN — SECURITY-SENSITIVE

The IPFS HTTP RPC allows `add`, `pin`, `unpin`, `repo` operations and reads of files the daemon can access. Exposing it on `192.168.1.7:5001` gives every device on the LAN those powers. Do this only on a trusted network, and ideally add a firewall rule or authenticated reverse proxy in front of it.

```bash
sudo ./scripts/ipfs-vp-doctor.sh run-api-lan --i-understand-the-risk
```

This sets Kubo `Addresses.API` to `/ip4/192.168.1.7/tcp/5001`, adds an API CORS allowlist, and restarts `ipfs.service`. To revert:

```bash
sudo -u www-data env IPFS_PATH=/var/lib/ipfs /usr/local/bin/ipfs config Addresses.API /ip4/127.0.0.1/tcp/5001
sudo systemctl restart ipfs
```

If you do **not** want to expose the RPC, keep `IPFS_API_URL=http://127.0.0.1:5001` in `.env` — the desktop studio must then run on this host or reach the API through an authenticated tunnel.

### 3. CORS in the browser still needs the allowlisted origin

The player must be opened from one of the allowlisted origins. If you add another hostname, add it to the `map $http_origin $vp_cors_origin` block in `deploy/nginx/videopipeline-http.conf` and re-run `run-cors`.

## After the sudo steps

Re-run:

```bash
./scripts/ipfs-vp-doctor.sh check
./scripts/ipfs-vp-doctor.sh test
```

Expected: all PASS, Range GET = 206, one ACAO for allowed origins, none for `https://evil.example`, and both gateway path shapes returning 200. Then do the manual acceptance from `docs/api/producer-upload-api.md`: login → lookups → create with a valid IPFS m3u8 → approve → play.

## Notes

- The test DB suite and API tests do not require the LAN IP to be reachable; the script's gateway/API checks do.
- The probe file pinned by `test` is unpinned automatically on exit.
- `.env` is never committed. The deployable nginx configs and script are in `deploy/nginx/` and `scripts/`.
