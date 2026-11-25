# ADR-008: nginx is authoritative for IPFS gateway CORS/Range policy

## Status
Accepted

## Date
2026-11-22

## Context
Browser playback of HLS through the IPFS gateway failed with CORS errors. The live config had two `Access-Control-Allow-Origin: *` headers (one from Kubo, one from nginx) — browsers reject duplicate ACAO values. It also allowed every origin, omitted `Authorization`/`Accept` from allowed headers, and its preflight guard was bypassed when `try_files` redirected to the `@vp_gateway` named location.

## Decision
- Kubo stays private on `127.0.0.1:8080` with `Gateway.NoFetch = true`. Its `Gateway.HTTPHeaders` are set to the same allowlist as defense in depth, but nginx is the policy layer.
- An http-context `map $http_origin $vp_cors_origin` allowlists exact origins (`starshortmove.local`, `192.168.1.7`, localhost). Unlisted origins get an empty value, which nginx omits — the browser blocks them.
- Every public media location sends one ACAO, `Vary: Origin`, methods `GET, HEAD, OPTIONS`, headers `Range, Content-Type, Authorization, Origin, Accept`, exposed `Content-Length, Content-Range, Accept-Ranges`, `Accept-Ranges: bytes`, and `OPTIONS → 204`.
- `@vp_gateway` uses `proxy_hide_header` for all upstream `Access-Control-*` headers before re-adding the single allowlisted set; repeats the `OPTIONS → 204` guard; forwards `Range`/`If-Range`; enables `proxy_force_ranges` and caches only `200` (not `206`) to avoid poisoning.
- No `Access-Control-Allow-Credentials: true` — not needed for media and would increase risk.

## Alternatives Considered

### Configure CORS only in Kubo
- Pros: one place.
- Cons: static (cannot select origin dynamically), requires daemon restart, and cannot hide duplicate headers added by nginx. Rejected as the primary layer.

### Wildcard `*`
- Rejected: grants every site read access, incompatible with credentials, and already causing duplicate-header failures.

## Consequences
- Config written to `docs`-adjacent package templates `nginx/vp-stream-http.conf` / `nginx/vp-stream.conf` and prepared for install at `/tmp/opencode/{videopipeline-http.conf,videopipeline-stream.conf}`; syntax validated with `nginx -t`.
- Install requires sudo (operator runs `/tmp/opencode/setup-kubo-cors.sh` then `/tmp/opencode/install-vp-cors.sh`); not applied by the agent because sudo needs a password.
- Verification: preflight from allowed origin → 204 with one ACAO; disallowed origin → no ACAO; Range GET → 206 with `Accept-Ranges` and `Content-Range`; browser DevTools shows no CORS errors.
