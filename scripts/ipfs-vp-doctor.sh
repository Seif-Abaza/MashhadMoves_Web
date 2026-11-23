#!/usr/bin/env bash
# ipfs-vp-doctor.sh — check / test / repair the local IPFS + VideoPipeline stack.
#
#   ./scripts/ipfs-vp-doctor.sh check        # read-only diagnostics (no sudo)
#   ./scripts/ipfs-vp-doctor.sh test         # functional round-trip + Laravel tests
#   ./scripts/ipfs-vp-doctor.sh run-https       # mkcert + TLS vhost (calls sudo internally)
#   sudo ./scripts/ipfs-vp-doctor.sh run-cors
#   sudo ./scripts/ipfs-vp-doctor.sh run-api-lan --i-understand-the-risk
#
# `run-*` modes change system configuration (nginx snippets, Kubo bind address).
# They require root and will back up what they replace.

set -uo pipefail

APP_DIR=/var/www/admin_panel
REPO_DIR=/var/lib/ipfs
LOCAL_API=http://127.0.0.1:5001
LOCAL_GW=http://127.0.0.1:8080
ORIGIN=https://192.168.1.7
EXPECTED_API=http://192.168.1.7:5001
EXPECTED_GATEWAY=https://192.168.1.7/vp-ipfs
EXPECTED_HTTPS_ORIGIN=https://192.168.1.7
TLS_DIR=/tmp/opencode/vp-tls
TMP=/tmp/opencode/ipfs-vp-doctor
PASS=0; FAIL=0; WARN=0

mkdir -p "$TMP"
TRACKED_CIDS=""

pass() { printf '  \033[32mPASS\033[0m %s\n' "$1"; PASS=$((PASS+1)); }
fail() { printf '  \033[31mFAIL\033[0m %s\n' "$1"; FAIL=$((FAIL+1)); }
warn() { printf '  \033[33mWARN\033[0m %s\n' "$1"; WARN=$((WARN+1)); }
info() { printf '  \033[36mINFO\033[0m %s\n' "$1"; }
section() { printf '\n=== %s ===\n' "$1"; }

env_value() {
    grep -E "^[[:space:]]*$1=" "$APP_DIR/.env" 2>/dev/null | head -1 | cut -d= -f2- \
        | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'\$//"
}

api_code() { curl -s -o /dev/null -w '%{http_code}' --max-time 6 -X POST "$1/api/v0/version" 2>/dev/null || echo 000; }
url_code() { curl -s -L -o /dev/null -w '%{http_code}' --max-time 10 "$1" 2>/dev/null || echo 000; }
count_header() { local pattern="$1"; shift; curl -s -D - -o /dev/null --max-time 8 "$@" 2>/dev/null | grep -ic "$pattern"; }

pin_temp_file() {
    local text="ipfs-vp-doctor-$(date +%s)-$$"
    printf '%s\n' "$text" > "$TMP/probe.txt"
    local base
    base=$(api_base)
    curl -s --max-time 20 -X POST -F "file=@$TMP/probe.txt" "$base/api/v0/add" \
        | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["Hash"] ?? "";' 2>/dev/null
}

# Prefer the configured LAN API; fall back to loopback for older bindings.
api_base() {
    if [ "$(api_code "$EXPECTED_API")" = 200 ]; then echo "$EXPECTED_API"; else echo "$LOCAL_API"; fi
}

unpin() {
    [ -n "${1:-}" ] || return 0
    local base
    base=$(api_base)
    curl -s --max-time 8 -X POST "$base/api/v0/unpin/$1" >/dev/null 2>&1 || true
}

cleanup() {
    for c in $TRACKED_CIDS; do unpin "$c"; done
    rm -rf "$TMP"
}
trap cleanup EXIT

need_root() {
    if [ "$(id -u)" -ne 0 ]; then
        echo "This mode requires root. Run: sudo $0 $*" >&2
        exit 2
    fi
}

# ---------------------------------------------------------------------------
check_config() {
    section 'Configuration (.env + Laravel config)'
    local api gateway vp app_url web_url
    api=$(env_value IPFS_API_URL); gateway=$(env_value IPFS_GATEWAY_URL); vp=$(env_value VP_IPFS_GATEWAY_URL)
    app_url=$(env_value APP_URL); web_url=$(env_value WEB_URL)
    [ "$app_url" = 'https://starshortmove.local' ] && pass 'APP_URL is HTTPS' || fail "APP_URL='$app_url' (expected https://starshortmove.local)"
    [ "$web_url" = 'https://starshortmove.local' ] && pass 'WEB_URL is HTTPS' || fail "WEB_URL='$web_url' (expected https://starshortmove.local)"
    [ "$api" = "$EXPECTED_API" ] && pass ".env IPFS_API_URL=$api" || fail ".env IPFS_API_URL='$api' (expected $EXPECTED_API)"
    [ "$gateway" = "$EXPECTED_GATEWAY" ] && pass ".env IPFS_GATEWAY_URL=$gateway" || fail ".env IPFS_GATEWAY_URL='$gateway' (expected $EXPECTED_GATEWAY)"
    [ "$vp" = "$EXPECTED_HTTPS_ORIGIN" ] && pass ".env VP_IPFS_GATEWAY_URL=$vp" || fail ".env VP_IPFS_GATEWAY_URL='$vp' (expected HTTPS origin $EXPECTED_HTTPS_ORIGIN, no path)"
    case "$vp" in
        https://*) : ;;
        *) fail 'VP_IPFS_GATEWAY_URL must use https:// — validators hard-code HTTPS with no config flag' ;;
    esac
    if [ -n "$vp" ] && [ "$(printf '%s' "$vp" | awk -F/ '{print NF}')" -gt 3 ]; then
        fail 'VP_IPFS_GATEWAY_URL must be an origin only (no /vp-ipfs path)'
    fi

    local resolved
    resolved=$(cd "$APP_DIR" && php -r '
        require "vendor/autoload.php"; $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo config("client_endpoints.ipfs_api_url"), "|", config("client_endpoints.ipfs_gateway_url"), "|", config("videopipeline.ingest_gateway_url"), "|", config("services.ipfs.gateway_host");
    ' 2>/dev/null)
    info "resolved: $resolved"
    case "$resolved" in
        "$EXPECTED_API|$EXPECTED_GATEWAY|"*) pass 'Laravel resolves the requested client endpoints' ;;
        *) fail 'Laravel config does not resolve the requested endpoints (run php artisan config:clear)' ;;
    esac
}

check_services() {
    section 'Services and ports'
    systemctl is-active --quiet ipfs && pass 'ipfs.service active' || fail 'ipfs.service not active'
    systemctl is-active --quiet nginx && pass 'nginx.service active' || fail 'nginx.service not active'
    if ss -ltn 2>/dev/null | grep -qE '127\.0\.0\.1:5001|0\.0\.0\.0:5001|192\.168\.1\.7:5001'; then
        pass 'Kubo API port 5001 listening'
    else
        fail 'Kubo API port 5001 not listening'
    fi
    ss -ltn 2>/dev/null | grep -q '127.0.0.1:8080' && pass 'Kubo gateway listening on 127.0.0.1:8080' || fail 'Kubo gateway not listening on 127.0.0.1:8080'
    if ss -ltn 2>/dev/null | grep -qE '0\.0\.0\.0:5001|192\.168\.1\.7:5001'; then
        pass 'Kubo API exposed on a LAN address'
    else
        fail "Kubo API is NOT reachable at $EXPECTED_API (loopback only) — see run-api-lan"
    fi
    ss -ltn 2>/dev/null | grep -qE '(:443)' && pass 'TLS port 443 listening' || fail 'TLS port 443 not listening — run run-https'
    if [ -f /etc/ssl/local/starshortmove.local.pem ]; then
        openssl x509 -in /etc/ssl/local/starshortmove.local.pem -noout -enddate >/dev/null 2>&1 \
            && pass 'mkcert certificate installed' || fail 'installed certificate is unreadable'
    else
        fail 'mkcert certificate not installed — run run-https'
    fi
    command -v ffmpeg >/dev/null && pass 'ffmpeg available' || warn 'ffmpeg not found (transcoding will fail)'
}

check_api() {
    section 'IPFS API reachability'
    [ "$(api_code "$EXPECTED_API")" = 200 ] && pass "Kubo API OK on $EXPECTED_API" || fail "Kubo API not responding on $EXPECTED_API"
    if [ "$(api_code "$LOCAL_API")" = 200 ]; then
        pass "Kubo API also OK on $LOCAL_API"
    else
        info "loopback API not bound (ok when Kubo listens on the LAN address only)"
    fi
    local headers
    headers=$(curl -s -D - -o /dev/null --max-time 6 -X POST "$(api_base)/api/v0/version" 2>/dev/null | grep -ic '^access-control-allow-origin:')
    [ "$headers" -le 1 ] && pass "Kubo API ACAO header count=$headers" || warn "Kubo API emits $headers ACAO headers"
}

# Validate the DEPLOYED configs with a non-privileged harness. Running plain
# `nginx -t` as a normal user fails on the root-only TLS key and the pid file,
# which produces a false "syntax error" after a successful install.
nginx_syntax_check() {
    local base="$TMP/nginx-syntax"; mkdir -p "$base"
    ln -sf /etc/nginx/fastcgi_params "$base/fastcgi_params"
    local cert="$TLS_DIR/starshortmove.local.pem" key="$TLS_DIR/starshortmove.local-key.pem"
    if [ ! -f "$cert" ] || [ ! -f "$key" ]; then
        openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=localhost' \
            -keyout "$base/key.pem" -out "$base/cert.pem" >/dev/null 2>&1
        cert="$base/cert.pem"; key="$base/key.pem"
    fi
    sed 's#/etc/nginx/snippets/videopipeline-cors.conf#'"$APP_DIR"'/deploy/nginx/videopipeline-cors.conf#g' \
        "$APP_DIR/deploy/nginx/videopipeline-stream.conf" > "$base/stream.conf"
    sed \
        -e 's#/etc/nginx/snippets/videopipeline-stream.conf#'"$base"'/stream.conf#g' \
        -e 's#/etc/ssl/local/starshortmove.local.pem#'"$cert"'#g' \
        -e 's#/etc/ssl/local/starshortmove.local-key.pem#'"$key"'#g' \
        -e 's#/var/log/nginx/starshortmove_ssl_access.log#'"$base"'/access.log#g' \
        -e 's#/var/log/nginx/starshortmove_ssl_error.log warn#'"$base"'/error.log warn#g' \
        -e 's/listen 443 ssl;/listen 18443 ssl;/' \
        -e 's/listen \[::\]:443 ssl;/listen [::]:18443 ssl;/' \
        "$APP_DIR/deploy/nginx/starshortmove-ssl.conf" > "$base/ssl.conf"
    cat > "$base/main.conf" <<EOF
worker_processes 1;
error_log $base/error.log;
pid $base/nginx.pid;
events { worker_connections 16; }
http {
  access_log $base/access.log;
  include $APP_DIR/deploy/nginx/videopipeline-http.conf;
  include $base/ssl.conf;
}
EOF
    local out
    out=$(nginx -t -c "$base/main.conf" 2>&1 || true)
    case "$out" in *'test is successful'*) return 0 ;; *) info "nginx test output: $out"; return 1 ;; esac
}

check_gateway() {
    section 'IPFS gateway / nginx paths'
    grep -q 'videopipeline-http.conf' /etc/nginx/conf.d/*.conf 2>/dev/null && pass 'nginx http-context snippet included' || fail 'nginx http-context snippet not included'
    grep -q 'snippets/videopipeline-stream.conf' /etc/nginx/sites-enabled/*.conf 2>/dev/null && pass 'nginx server-context snippet included' || fail 'nginx server-context snippet not included'
    nginx_syntax_check && pass 'nginx config syntax OK (deployed configs)' || fail 'nginx config syntax error'

    local redir
    redir=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 8 http://starshortmove.local/admin/login 2>/dev/null)
    case "$redir" in
        301*https://starshortmove.local*|308*https://starshortmove.local*) pass "HTTP domain redirects to HTTPS ($redir)" ;;
        *) fail "http://starshortmove.local does not redirect to HTTPS: '$redir'" ;;
    esac

    local cid
    cid=$(pin_temp_file)
    if [ -z "$cid" ]; then fail 'could not pin a probe file via the local API'; return; fi
    TRACKED_CIDS="$TRACKED_CIDS $cid"
    info "probe CID=$cid"

    [ "$(url_code "$LOCAL_GW/ipfs/$cid")" = 200 ] && pass 'Kubo gateway serves /ipfs/{cid}' || fail 'Kubo gateway failed /ipfs/{cid}'
    [ "$(url_code "$EXPECTED_GATEWAY/$cid")" = 200 ] && pass "$EXPECTED_GATEWAY/{cid} serves content" || fail "$EXPECTED_GATEWAY/{cid} does not serve content"
    [ "$(url_code "$EXPECTED_GATEWAY/ipfs/$cid")" = 200 ] && pass "$EXPECTED_GATEWAY/ipfs/{cid} serves content" || fail "$EXPECTED_GATEWAY/ipfs/{cid} does not serve content"
    # This is the exact URL shape the studio emits and the validator checks.
    [ "$(url_code "$EXPECTED_HTTPS_ORIGIN/ipfs/$cid")" = 200 ] && pass "$EXPECTED_HTTPS_ORIGIN/ipfs/{cid} serves content" || fail "$EXPECTED_HTTPS_ORIGIN/ipfs/{cid} does not serve content (studio URI shape)"

    local c
    c=$(count_header '^access-control-allow-origin:' -H "Origin: $ORIGIN" -X OPTIONS -H 'Access-Control-Request-Method: GET' -H 'Access-Control-Request-Headers: range,authorization' "$EXPECTED_GATEWAY/ipfs/$cid/master.m3u8")
    [ "$c" = 1 ] && pass 'preflight emits exactly one ACAO' || fail "preflight emits $c ACAO headers (duplicate headers break hls.js)"
    local body
    body=$(curl -s -D - -o /dev/null --max-time 8 -H "Origin: $ORIGIN" -X OPTIONS -H 'Access-Control-Request-Method: GET' "$EXPECTED_GATEWAY/ipfs/$cid/master.m3u8" 2>/dev/null | grep -i '^access-control-allow-origin:')
    case "$body" in *"$ORIGIN"*) pass "preflight ACAO allowlists $ORIGIN" ;; *) fail "preflight ACAO is not $ORIGIN: '$body'" ;; esac

    local evil
    evil=$(curl -s -D - -o /dev/null --max-time 8 -H 'Origin: https://evil.example' -X OPTIONS "$EXPECTED_GATEWAY/ipfs/$cid/master.m3u8" 2>/dev/null | grep -ic '^access-control-allow-origin:')
    [ "$evil" = 0 ] && pass 'disallowed origin gets no ACAO' || fail 'disallowed origin still gets an ACAO'

    local range
    range=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 -H "Origin: $ORIGIN" -H 'Range: bytes=0-15' "$EXPECTED_GATEWAY/ipfs/$cid" 2>/dev/null)
    [ "$range" = 206 ] && pass 'Range GET returns 206' || warn "Range GET returned $range (expected 206)"
}

check_laravel() {
    section 'Laravel / VideoPipeline wiring'
    cd "$APP_DIR" || return
    php artisan route:list 2>/dev/null | grep -q 'vp.manifest' && pass 'vp.manifest route registered' || fail 'vp.manifest route missing'
    php artisan route:list 2>/dev/null | grep -q 'producer.api.videos.store' && pass 'producer API routes registered' || fail 'producer API routes missing'
    for t in vp_assets vp_renditions vp_pins personal_access_tokens; do
        mysql -h127.0.0.1 -uroot -ptrinitron -N -e "SELECT 1 FROM information_schema.tables WHERE table_schema='dt_live' AND table_name='$t'" 2>/dev/null | grep -q 1 \
            && pass "table $t exists" || fail "table $t missing (run php artisan migrate)"
    done
    php artisan test --filter=ProducerApiSchemaTest >/dev/null 2>&1 && pass 'schema regression test passes' || fail 'schema regression test failed'
}

# ---------------------------------------------------------------------------
run_cors() {
    need_root "run-cors"
    section 'Installing hardened nginx CORS config (ADR-008)'
    local ts; ts=$(date +%Y%m%d%H%M%S)
    cp -a /etc/nginx/snippets/videopipeline-http.conf  "/etc/nginx/snippets/videopipeline-http.conf.bak-$ts"
    cp -a /etc/nginx/snippets/videopipeline-stream.conf "/etc/nginx/snippets/videopipeline-stream.conf.bak-$ts"
    [ -f /etc/nginx/snippets/videopipeline-cors.conf ] && cp -a /etc/nginx/snippets/videopipeline-cors.conf "/etc/nginx/snippets/videopipeline-cors.conf.bak-$ts"
    install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-http.conf"  /etc/nginx/snippets/videopipeline-http.conf
    install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-stream.conf" /etc/nginx/snippets/videopipeline-stream.conf
    install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-cors.conf"   /etc/nginx/snippets/videopipeline-cors.conf
    nginx -t || { echo 'nginx -t failed; restoring backups' >&2; cp -a /etc/nginx/snippets/videopipeline-http.conf.bak-$ts /etc/nginx/snippets/videopipeline-http.conf; cp -a /etc/nginx/snippets/videopipeline-stream.conf.bak-$ts /etc/nginx/snippets/videopipeline-stream.conf; exit 1; }
    systemctl reload nginx
    pass 'nginx snippets installed and reloaded'
    info "backups: /etc/nginx/snippets/videopipeline-*.conf.bak-$ts"
}

run_https() {
    if [ "$(id -u)" -eq 0 ]; then
        echo "run-https must run as the normal user (mkcert uses your trusted CA); it calls sudo internally." >&2
        exit 2
    fi
    command -v mkcert >/dev/null || { echo 'mkcert not found' >&2; exit 1; }
    section 'Generating a locally trusted TLS certificate'
    mkdir -p "$TLS_DIR"
    mkcert -cert-file "$TLS_DIR/starshortmove.local.pem" \
           -key-file "$TLS_DIR/starshortmove.local-key.pem" \
           starshortmove.local www.starshortmove.local 192.168.1.7 localhost 127.0.0.1
    section 'Installing certificate and HTTPS vhost (sudo)'
    sudo install -d -m 0755 /etc/ssl/local
    sudo install -m 0644 "$TLS_DIR/starshortmove.local.pem"     /etc/ssl/local/starshortmove.local.pem
    sudo install -m 0600 "$TLS_DIR/starshortmove.local-key.pem" /etc/ssl/local/starshortmove.local-key.pem

    local ts; ts=$(date +%Y%m%d%H%M%S)
    for f in videopipeline-http videopipeline-stream videopipeline-cors; do
        [ -f "/etc/nginx/snippets/$f.conf" ] && sudo cp -a "/etc/nginx/snippets/$f.conf" "/etc/nginx/snippets/$f.conf.bak-$ts"
    done
    sudo install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-http.conf"  /etc/nginx/snippets/videopipeline-http.conf
    sudo install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-stream.conf" /etc/nginx/snippets/videopipeline-stream.conf
    sudo install -m 0644 "$APP_DIR/deploy/nginx/videopipeline-cors.conf"   /etc/nginx/snippets/videopipeline-cors.conf
    sudo install -m 0644 "$APP_DIR/deploy/nginx/starshortmove-ssl.conf" \
        /etc/nginx/sites-available/starshortmove-ssl.conf
    sudo ln -sfn /etc/nginx/sites-available/starshortmove-ssl.conf /etc/nginx/sites-enabled/starshortmove-ssl.conf

    if ! sudo nginx -t; then
        echo 'nginx -t failed; restoring snippet backups and disabling the new vhost' >&2
        sudo rm -f /etc/nginx/sites-enabled/starshortmove-ssl.conf
        for f in videopipeline-http videopipeline-stream videopipeline-cors; do
            [ -f "/etc/nginx/snippets/$f.conf.bak-$ts" ] && sudo cp -a "/etc/nginx/snippets/$f.conf.bak-$ts" "/etc/nginx/snippets/$f.conf"
        done
        exit 1
    fi
    sudo systemctl reload nginx
    pass 'HTTPS vhost installed and nginx reloaded'
    info "certificate: /etc/ssl/local/starshortmove.local.pem (backup suffix $ts)"
    info "studio URIs must be https://192.168.1.7/ipfs/{cid}"
}

run_api_lan() {
    need_root "run-api-lan --i-understand-the-risk"
    [ "${1:-}" = "--i-understand-the-risk" ] || { echo 'Refusing: add --i-understand-the-risk' >&2; exit 2; }
    section 'Exposing Kubo API on the LAN (SECURITY-SENSITIVE)'
    echo '  The IPFS API allows pin/unpin/add and local file reads. Anyone on the LAN'
    echo '  will be able to use it. Prefer a firewall rule or an authenticated proxy.' >&2
    local ip; ip=$(ip -4 addr show wlp0s20f3 2>/dev/null | awk '/inet /{print $2; exit}' | cut -d/ -f1)
    [ -n "$ip" ] || ip=0.0.0.0
    IPFS_PATH="$REPO_DIR" /usr/local/bin/ipfs config Addresses.API "/ip4/$ip/tcp/5001"
    IPFS_PATH="$REPO_DIR" /usr/local/bin/ipfs config --json API.HTTPHeaders.Access-Control-Allow-Origin '["https://starshortmove.local","https://192.168.1.7","https://localhost","http://192.168.1.7","http://localhost"]'
    systemctl restart ipfs
    pass "Kubo API rebound to /ip4/$ip/tcp/5001"
}

run_test() {
    section 'Functional round-trip'
    local cid; cid=$(pin_temp_file)
    [ -n "$cid" ] || { fail 'pin failed'; return; }
    TRACKED_CIDS="$TRACKED_CIDS $cid"
    local got
    got=$(curl -s --max-time 10 "$EXPECTED_GATEWAY/ipfs/$cid" 2>/dev/null)
    case "$got" in ipfs-vp-doctor-*) pass 'pinned content readable through the public gateway' ;; *) fail "gateway content mismatch: '$got'" ;; esac
    section 'Laravel test suite'
    (cd "$APP_DIR" && php artisan test) > "$TMP/tests.log" 2>&1
    if [ $? -eq 0 ]; then pass 'php artisan test green'; tail -3 "$TMP/tests.log" | sed 's/^/    /'; else fail 'php artisan test failed'; tail -20 "$TMP/tests.log" | sed 's/^/    /'; fi
}

summary() {
    section 'Summary'
    printf '  PASS=%d FAIL=%d WARN=%d\n' "$PASS" "$FAIL" "$WARN"
    [ "$FAIL" -eq 0 ] || exit 1
}

mode=${1:-check}
case "$mode" in
    check) check_config; check_services; check_api; check_gateway; check_laravel; summary ;;
    test) check_config; check_api; check_gateway; run_test; summary ;;
    run-cors) run_cors; check_config; check_gateway; summary ;;
    run-https) run_https; check_config; check_services; check_gateway; summary ;;
    run-api-lan) shift; run_api_lan "$@"; check_api; summary ;;
    *) echo "Usage: $0 {check|test|run-https|run-cors|run-api-lan --i-understand-the-risk}" >&2; exit 2 ;;
esac
