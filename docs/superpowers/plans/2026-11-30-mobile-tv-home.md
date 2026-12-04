# Mobile & TV Home Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let admins manage the Flutter home-screen demo content and main sections in Laravel, and serve both to Flutter through validated public APIs.

**Architecture:** Two Eloquent-backed admin CRUDs beside Categories, two read-only public API endpoints with an explicit field whitelist, and Flutter models/provider that prefer API data with `DemoContent` as fallback.

**Tech Stack:** Laravel 10, MySQL, Blade/jQuery DataTables, Sanctum/`API_TOKEN`, Flutter 3 with Provider/Dio.

**Spec:** `docs/superpowers/specs/2026-11-30-mobile-tv-home-design.md`

## Global Constraints
- Admin routes use `authadmin` + `permission`; destroy routes inside `checkadmin`.
- Public API routes keep `api.baseurl`, `apipurchasecode`, `apiauthtoken`, `throttle:100,15`.
- Icon keys are a strict whitelist; no raw icon markup from the database reaches Flutter.
- API responses contain only whitelisted, active records; no secrets or internal columns.
- Nothing committed or pushed.

## Review Focus
- A non-admin cannot reach any CRUD route → HTTP test with a normal user.
- An inactive home item or section never appears in the API → test with status 0 rows.
- Unknown icon key / non-existent category id rejected on save → validation test.
- Flutter parses malformed API data without crashing and falls back to demo data → unit test.
- Category name is resolved server-side from `admin/category` data → API test assertion.

---

### Task 1: Schema + models
- Create: `database/migrations/2026_11_30_000001_create_mobile_tv_home_tables.php`
- Create: `app/Models/MobileTvHome.php`, `app/Models/MobileTvSection.php`
- Update: `tests/Support/CreatesMinimalContentSchema.php` (add both tables when needed)
- Interfaces: `MobileTvHome::items()`, `MobileTvSection::sections()` local scopes on `status=1` ordered by `sort_order`.

- [ ] Write migration with reversible `down()`, timestamps, indexes on `status`, `item_type`, `category_id`.
- [ ] Run `php artisan migrate --force`; verify tables exist and rollback is syntactically valid.
- [ ] Add casts/`$guarded` and scopes to models.

### Task 2: Admin CRUD
- Create: `app/Http/Controllers/Admin/MobileTvHomeController.php`, `app/Http/Controllers/Admin/MobileTvSectionController.php`
- Create: `resources/views/admin/mobile_tv_home/index.blade.php`, `resources/views/admin/mobile_tv_section/index.blade.php`
- Modify: `routes/admin.php`, `config/permissions.php`, `resources/lang/en/label.php`, `sidebar.blade.php`
- Interfaces: routes `admin.mobile_tv_home.index/store/update/show/destroy`, `admin.mobile_tv_section.*`.

- [ ] Write failing HTTP tests for: list page 200, store with valid data, reject invalid icon key and category id, scoped delete.
- [ ] Implement controllers/views/routes/permissions/sidebar following Category patterns with `@csrf`.
- [ ] Run tests to green; `php artisan route:list --path=admin/mobile-tv` shows all routes.

### Task 3: Public API
- Create: `app/Http/Controllers/Api/MobileTvHomeController.php`
- Modify: `routes/api.php`
- Interfaces: `POST api/mobile_tv/home`, `POST api/mobile_tv/sections` returning `API_Response(200, ..., $data)`; each item has `id`, `title: {en, ar}`, `category: {en, ar}`, `duration_minutes`, `image_url`, `accent_color`, `item_type`, hero fields; each section has `id`, `category_id`, `label: {en, ar}`, `icon`, `sort_order`.

- [ ] Write failing API tests: active-only, category resolved, whitelisted keys, no `status`/`storage_type`/`created_by` keys, invalid params rejected.
- [ ] Implement controller with eager-loaded category and explicit mapping; register routes.
- [ ] Run tests to green.

### Task 4: Flutter models + API + provider
- Create: `lib/model/mobiletvhome.dart`, `lib/utils/mobiletv_icons.dart`
- Modify: `lib/webservice/apiservices.dart`, `lib/provider/generalprovider.dart`
- Interfaces: `MobileTvCatalog` with `items`, `sections`, `heroSlides`, `loaded`; provider `getMobileTvCatalog()`.

- [ ] Write failing Dart tests for strict parsing, icon whitelist, malformed fallback.
- [ ] Implement models/helpers/API/provider.
- [ ] `flutter analyze` clean for touched files; tests green.

### Task 5: Flutter screen wiring
- Modify: `lib/features/mobile/mobile_home_screen.dart`, `lib/features/tv/tv_home_screen.dart`
- [ ] Replace direct `DemoContent.*` reads with catalog data when loaded, preserving fallback and loading/error states.
- [ ] Add widget test that API data renders and a malformed response falls back.
- [ ] `flutter test` and `flutter analyze` green.

### Task 6: End-to-end verification
- [ ] Full Laravel suite and Flutter suite.
- [ ] Live admin: create a section + home item, confirm list and API output; clean up test rows.
