# Star Short Move — Installation & Project Scan Report

**Date:** 2026-11-17
**Local domain:** `https://starshortmove.local`
**Platform name:** **Star Short Move**
**Project path:** `/var/www/admin_panel`

---

## 1. Environment

| Component | Version / Value |
|---|---|
| PHP | 8.5.4 (php8.5-fpm, unix socket `/run/php/php-fpm.sock`) |
| Laravel | 10.50.2 |
| nginx | 1.28.3 (Ubuntu) |
| Database | MariaDB 11.8.6 (`localhost:3306`) |
| DB name / user | `dt_live` / `root` |
| Composer / Node | present (`composer`, `node`, `npm`) |

---

## 2. Database — which dump and why

**Chosen: `db/dt_live.sql`** (68 KB, generated 2026-05-11) — *not* `DTLive_db_23_12_2025.sql`.

Reason — the code only works against the newer schema:

| Evidence in code | `dt_live.sql` | `DTLive_db_23_12_2025.sql` |
|---|---|---|
| `CouponController` uses `code`, `title`, `discount_type` | ✅ has them | ❌ still has `unique_id`, `name`, `amount_type` |
| Tables `tbl_comment`, `tbl_review`, `tbl_refer_earn`, `tbl_user_interest`, `tbl_wallet_transaction`, `tbl_avatar`, `tbl_rent_price_list` (referenced by 47 models) | ✅ present | ❌ missing several |
| `tbl_transaction` / `tbl_rent_transaction` use `coupon_code` + `payment_type` | ✅ | ❌ uses `unique_id`, no `payment_type` |
| `app_version` | 2.1 (matches `.env` `VERSION=2.1`) | 1.8 |
| Settings rows | 67 (incl. refer-&-earn, vdocipher, panel images) | 61 (older set) |

Import: `mysql -uroot -p dt_live < db/dt_live.sql` → **46 tables**, seed data intact
(admin user, general settings, pages, payment options, SMTP, storage settings, type "Movies").

> ⚠️ **Incident during testing (self-inflicted, resolved):** my automated smoke test hit the
> unauthenticated `GET /import_sql` route, which dropped all tables and re-imported the dump.
> Only my own `app_name` change was lost and it has been **restored to `Star Short Move`**.
> Content tables were already empty in the dump, so no real data was lost.
> The vulnerability behind this was then fixed — see §5.

---

## 3. Application configuration (`.env`)

```
APP_NAME="Star Short Move"
APP_URL=https://starshortmove.local
WEB_URL=https://starshortmove.local
DB_DATABASE=dt_live
DB_USERNAME=root
DB_PASSWORD=********
PURCHASE_CODE / BUYER_USERNAME / PURCHASE_STATUS=1   ← required by the
                                                        "installation" middleware gate
```

- Platform name is read from DB `tbl_general_setting.app_name` → set to **`Star Short Move`**
  (it overrides `APP_NAME` wherever `App_Name()` is used: login page, sidebar, header, titles).
- `storage:link` created: `public/storage → storage/app/public`.
- Permissions: `storage/` + `bootstrap/cache/` → `www-data:www-data` mode `775`;
  `abaza` added to `www-data` group so CLI (`php artisan …`) and FPM both work.
- `.env` → `abaza:www-data` `664` (installer needs to write it).

---

## 4. nginx vhost

**File:** `/etc/nginx/sites-available/starshortmove.local.conf` (symlinked in `sites-enabled/`)
**Root:** `/var/www/admin_panel/public`
**Hosts:** `127.0.0.1 starshortmove.local www.starshortmove.local` appended to `/etc/hosts`

Notable rules:

- `client_max_body_size 512M` — video/thumbnail/subtitle uploads.
- **Installer compatibility:** `InstallController::step0()` requires `/public` in the request URL
  (the script assumes an Apache docroot at project root). Handled entirely in nginx, **no app code changed**:
  - `location = /public` → `302 /public/`
  - `location ^~ /public/` → strips the prefix for routing, sets `$app_base`
  - FastCGI `SCRIPT_NAME $app_base$fastcgi_script_name` → Symfony computes
    `baseUrl=/public`, `pathInfo=/` → route matches; deep links like
    `/public/admin/login` also work.
- `location ^~ /storage/app/public/` → alias to the real storage dir (the app builds image URLs as
  `APP_URL + /storage/app/public/…`, which is **not** the standard `/storage` symlink path).
- Denies `*.sql|gz|zip|tar|bak`, dotfiles; static/media caching.
- nginx reloaded and verified with `nginx -t`.

**Pre-existing issue encountered (your call, applied):** `nginx -t` was already failing because
the `do5aan` vhost referenced `/var/www/do5aan/server-config/ssl/*.crt`, but that directory no
longer exists (project now lives at `/var/www/html/do5aan`, which *does* contain the certs).
This froze **all** nginx reloads. Per your instruction the **do5aan vhost was disabled**
(`rm /etc/nginx/sites-enabled/do5aan.conf`) so nginx could load. To re-enable it later, either
relink the project path or update the cert/root paths inside the vhost.

---

## 5. Code fixes (security) — 3 changes, all in the installer

### 5.1 `GET /import_sql` was fully unauthenticated — **database wipe**
`routes/install.php` exposes `import_sql` with **no token check**, unlike every sibling step.
A single unauthenticated GET dropped every table and re-imported the dump.

**Fix** (`app/Http/Controllers/Install/InstallController.php`): added the same
`Hash::check('step_4', $request['token'])` gate used by the other steps, and passed the token
from `resources/views/installation/step4.blade.php`.

✅ Verified: unauthenticated → `302` blocked, DB intact (46 tables); legitimate flow
`step3 → step4 → import_sql?token=…` still renders/works.

### 5.2 `step4` token bypass — operator-precedence bug
```php
// BEFORE — always true when backup=0, so the token check never applied
if (Hash::check('step_4', $request['token']) && base64_decode($request['backup']) == 1
    || base64_decode($request['backup']) == 0) {
```
**Fix:** token check is now the only condition; `backup` is read with a null-safe default.

### 5.3 Verification
`php -l` clean; `pint --test` fails on **this whole codebase including untouched files**
(pre-existing, not introduced by these edits); my change matches surrounding style.

---

## 6. Functional verification (evidence)

| Check | Result |
|---|---|
| `GET /` | `302 /public` → `302 /public/admin/login` → **200** |
| Page title | `<title>Login \| Star Short Move</title>`, brand `Star Short Move` ✅ |
| Admin login (`admin@admin.com` / `admin`) | `{"status":200,"success":"Login Successfully."}` |
| Dashboard | 200 — `Dashboard \| Star Short Move` |
| **38/38** parameter-less admin GET pages smoke-tested | **200, zero errors** (Types, Category, Language, Season, Avatar, Banner, Cast, Channel, Users, Package, Payment, Transactions, Section, System/App/AdMob Settings, Pages, Notification, Coupon, Producer, Reviews, Profile, Wallet, Withdrawal, Rent… ) |
| Static assets (CSS/JS/webp) | 200 |
| App logo `/storage/app/public/app/…png` | 200 `image/png` |
| API `POST /api/general_setting` + token | 200, returns `app_name: "Star Short Move"` ✅ |
| API without token | 401 `API token is missing.` ✅ |
| Routes registered | 349 total / 142 GET / 73 API |
| Installer routes unauthenticated (`step1–5`, `backupdb`, `update_purchase_code`) | all `302` ✅ |
| `.env`, `/db/*.sql`, `/artisan`, `/vendor/*` over HTTP | 403 / 404 ✅ |
| `storage/logs/laravel.log` | **0 errors** after all testing |
| `php artisan route:list` | 353 lines, no errors |
| `php artisan test` | 1 passed / 1 failed |

**Test-suite note:** the failure is `tests/Feature/ExampleTest` asserting `GET /` returns **200**;
in this app `/` intentionally `302`s to the installer/login. Pre-existing behaviour of the
vendor's own boilerplate test — not a regression. Consider updating it to `assertStatus(302)`.

---

## 7. Project scan — architecture map (for building/editing features later)

### 7.1 Structure

```
routes/        admin.php (148 routes, prefix /admin, guard: admin)
               api.php   (69 routes, guards: apipurchasecode → apiauthtoken)
               producer.php (56 routes, prefix /producer, guard: producer)
               web.php, install.php, channels.php, console.php
app/Http/Controllers/
               Admin/ (34) · Producer/ (10) · Api/ (3) · Install/ (1)
app/Models/    47 models, all `tbl_*` prefixed  (Common.php = 1140-line god object)
resources/views/ 101 blade files · layout/{page-app,header,sidebar}.blade.php
resources/lang/  en, fr, hi  (labels via __('label.*'))
config/auth.php  guards: admin, producer (session)
```

### 7.2 The pattern used everywhere (copy this for new features)

A typical admin CRUD feature = **5 touchpoints**:

1. **Migration-less schema** — tables come from the SQL dump, *not* `database/migrations`
   (`database/migrations/` is empty). New columns → write a migration anyway, or ALTER manually.
2. **Model** `app/Models/X.php` → `protected $table = 'tbl_x';` + `$fillable` + `$casts`.
3. **Controller** `app/Http/Controllers/Admin/XController.php` →
   `index/store/show/update/destroy`, lists via **yajra DataTables** (used in 25 controllers),
   validation inline with `Validator::make`, responses via `Common::API_Response()`.
4. **Route** in `routes/admin.php`, inside the existing
   `Route::group(['middleware'=>'installation'], … authadmin …)` closure.
5. **View** `resources/views/admin/x/index.blade.php` + menu entry in
   `resources/views/admin/layout/sidebar.blade.php` + labels in `resources/lang/{en,fr,hi}/label.php`.

To surface a new module to the **mobile/web API**: add a `POST` route in `routes/api.php`
inside the `apiauthtoken` group and return `Common::API_Response(200, …, $data)`.

### 7.3 Key building blocks already available

- **`app/Models/Common.php`** — `getImage()` (local/S3/Wasabi), `API_Response()`, upload helper
  (moves files to `storage/app/public/<folder>`), pagination helpers. Use it instead of re-inventing.
- **`app/Helpers/functions.php`** (autoloaded) — `Setting_Data()`, `App_Name()`, `TMDB_*()`,
  `Setting` toggles (`rent_status`, `coupon_status`…), `Set_Environment_Value()`, `Time_To_Milliseconds()`.
- **Settings UI** → `admin/app-setting` + `admin/system-setting` (writes `tbl_general_setting`,
  `tbl_storage_setting`, `tbl_smtp_setting`, `tbl_payment_option`).
- **Home page composition** → `tbl_home_section` + `admin/section` (manual/dynamic/AI layouts).
- **Content types** → `tbl_type` (`admin/type`) drives Movies / TV / Shorts / Channels / Kids.

### 7.4 Gaps & risks found during the scan (prioritised)

| # | Severity | Finding |
|---|---|---|
| 1 | 🔴 Fixed | `GET /import_sql` unauthenticated DB wipe (+ `step4` precedence bypass) — **patched, §5** |
| 2 | 🔴 High | `VerifyCsrfToken::$except = ['*']` → **CSRF protection disabled app-wide**. Login/data-changing POSTs are forgeable from another origin. Recommend removing `'*'`. |
| 3 | 🟠 Med | `APP_DEBUG=true` — full stack traces + env exposure on errors. Set `false` before any real deployment. |
| 4 | 🟠 Med | **No DB indexes beyond PKs, 0 foreign keys.** Every `user_id`/`video_id` lookup is a full scan. As data grows, add composite indexes (e.g. `tbl_view(user_id,video_type,video_id)`, `tbl_video_watch(user_id,…)`). |
| 5 | 🟠 Med | **43 raw `DB::select/whereRaw` calls** — mostly parameterised string building; audit before adding user input into them (SQLi surface). |
| 6 | 🟠 Med | **N+1 risk:** only 5 `::with()` eager loads across 34 controllers; lists rely on DataTables closures. |
| 7 | 🟡 Low | **44 `env()` calls in app code** → `php artisan config:cache` would break them. Keep `CACHE_DRIVER=file` and avoid config caching, *or* migrate to `config()`. Also `Installation`/`ApiPurchaseCode` middleware call `Artisan::call('config:clear')` **on every request** — a measurable performance drag. |
| 8 | 🟡 Low | `QUEUE_CONNECTION=sync`, no `app/Jobs`, no scheduler entries. OneSignal push, mail and TMDB fetches run inline → long admin POSTs. Introduce a queue worker for notifications/imports. |
| 9 | 🟡 Low | `Common.php` is a 1140-line god object (upload + settings + API response + profile logic). Split into Services when touching it. |
| 10 | 🟡 Low | Tests: only 2 stock example tests, 1 of which fails by design (§6). No coverage of real features. |
| 11 | 🟡 Low | `DEMO_MODE=OFF`; `Installation` middleware + `Demo_Domain()` whitelist only `localhost`/`*.divinetechs.com`, which is why `PURCHASE_*` env flags were needed (§3). |

### 7.5 Likely future features & where they'd go

| Feature idea | Primary files |
|---|---|
| New admin CRUD module | `app/Models/X.php`, `app/Http/Controllers/Admin/XController.php`, `routes/admin.php`, `resources/views/admin/x/`, `resources/lang/*/label.php`, sidebar menu |
| Expose it to the app | `routes/api.php` (inside `apiauthtoken`) + `app/Http/Controllers/Api/HomeController.php` |
| Producer-side variant | mirror under `app/Http/Controllers/Producer/` + `routes/producer.php` + `resources/views/producer/` |
| New global setting toggle | `Setting_Data()` + `admin/app-setting` blade + `tbl_general_setting` row + a helper in `app/Helpers/functions.php` |
| Payment gateway | `app/Http/Controllers/Admin/PaymentController.php`, `tbl_payment_option` (10 gateways already stubbed), API `get_payment_option` |
| Push notification | `app/Http/Controllers/Admin/NotificationController.php` (OneSignal HTTP call exists) + `tbl_notification_configuration` |
| Scheduled/expiring jobs | `app/Console/Kernel.php::schedule()` (currently empty) or `app/Jobs/` + switch `QUEUE_CONNECTION` |
| Search / recommendation (AI section) | `tbl_home_section.section_type = 2 (AI)`, `tbl_user_interest` (watch-count scoring already exists) |

---

## 8. Final state — all green

```
https://starshortmove.local/            → 302 → /public → /public/admin/login → 200
https://starshortmove.local/admin/login → 200  (brand: Star Short Move)
login admin@admin.com / admin          → 200 Dashboard | Star Short Move
38/38 admin pages                      → 200, no errors
API + Api-Token                        → 200 / 401 without token
DB                                     → 46 tables, app_name = Star Short Move
nginx -t                               → OK, vhost starshortmove.local.conf enabled
laravel.log                            → 0 errors
```

### Quick commands

```bash
# logs
tail -f /var/www/admin_panel/storage/logs/laravel.log
tail -f /var/log/nginx/starshortmove_error.log

# nginx
sudo nginx -t && sudo systemctl reload nginx

# artisan (run as www-data group — storage/bootstrap are www-data-owned)
cd /var/www/admin_panel && sg www-data -c "php artisan route:list"

# DB
mysql -uroot -p dt_live
```
