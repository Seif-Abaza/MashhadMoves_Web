# ADR-004: Expose only the API on the machine's LAN IP

## Status
Accepted

## Date
2026-11-22

## Context
External clients must reach the platform at `http://192.168.1.7/`, but the admin panel, installer and arbitrary PHP files must not be reachable from the network. The machine already had a `btcpay` vhost as the default server for port 80, so IP requests returned 404 from that app.

## Decision
Add a dedicated nginx server block for `server_name 192.168.1.7` that **denies by default** (`location / { return 403; }`) and allows only:
- `^~ /public/api/` → rewritten to `/api/…` and passed to PHP-FPM with `SCRIPT_NAME=/public/index.php` so Laravel computes `baseUrl=/public`;
- `/storage/…` and `/public/storage/…` → read-only aliases for media referenced by API responses;
- later, the read-only `/vp-stream/` and `/vp-ipfs/` locations from the VideoPipeline snippet for playback manifests.

Direct `/api/…`, `/index.php`, admin routes and dotfiles remain blocked. The config was prepared at `/tmp/opencode/starshortmove-api-ip.conf` and installed by the operator with `/tmp/opencode/install_api_vhost.sh` (sudo required on this machine).

## Alternatives Considered

### Add `192.168.1.7` to the existing `server_name`
- Pros: one-line change.
- Cons: exposes the entire admin panel on the LAN, contradicting the requirement. Rejected.

### Firewall only
- Pros: simple.
- Cons: all-or-nothing per port; cannot restrict to a URL prefix. Rejected.

## Consequences
- Verified: `/public/api/get_type` → 405 (POST-only endpoint, so routing works), `/public/admin/login` → 403, `/` → 403.
- CORS is already `allowed_origins => ['*']` in `config/cors.php`, so browser/mobile clients can call it.
- If the IP changes (DHCP), update `server_name` in the vhost; API media URLs follow the request host automatically (see ADR-005).
