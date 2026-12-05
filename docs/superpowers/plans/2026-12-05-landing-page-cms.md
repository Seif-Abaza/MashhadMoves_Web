# Landing Page CMS Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make `/` render the existing Mashhadd landing page as a database-driven Blade view, editable from a new "Landing Page" tab in admin Settings, with validated public-disk media uploads and caching.

**Architecture:** A key-value `landing_page_settings` table + `LandingPageSetting` model backed by a `config/landing_page.php` defaults array and a `landing_setting()` helper (with `Cache::rememberForever`). `index.html` becomes `landing.blade.php` (inline `<style>`/`<script>` kept intact; only content/media bound from settings). Admin editing reuses the existing Bootstrap-tabbed `admin.app_setting.index` screen.

**Tech Stack:** Laravel (existing), public disk (`storage/app/public/landing_page`), no new packages.

**Spec:** `docs/superpowers/specs/2026-12-05-landing-page-cms-design.md`

## Global Constraints

- Public disk only for media: files under `landing_page/` on `Storage::disk('public')`; URLs via `Storage::url()`.
- Allowed image mimes: `jpg,jpeg,png,webp,svg`; video mimes: `mp4,webm,ogg`. Image max 5120 KB, video max 51200 KB.
- Static assets live in `public/landing_page/` (relocated from `resources/views/landing_page/assets/`) and are referenced with `asset('landing_page/…')`.
- The decorative layer (intro countdown, canvas FX, scroll film-prop backgrounds, cursor) stays hardcoded — content-only scope.
- Default for every setting is the exact `index.html` value (see `config/landing_page.php`).
- Cache key is `landing_page_settings`, `Cache::rememberForever`, invalidated (`Cache::forget`) on every save.
- Route names: root `/`, `admin.login`, `producer.login` (already exist); new save route `admin.appsetting.landing`.

## Review Focus

- **Long text with quotes/newlines** (descriptions, lead copy, copyright with `©`/`·`): must round-trip through `landing_setting()` and render correctly, not be broken by `json_encode`/HTML. Pin with a setting value containing `'` and `©`.
- **Empty vs "0" vs whitespace**: an admin clearing a field must fall back to the default, not render the literal string `"0"` or an empty `<meta>` that breaks SEO. Pin with `landing_setting('key')` returning default when value is `null`/`''`.
- **Media fallback when no upload exists**: `landing_media_url()` must return `asset($defaultPath)` (or `''` when no default) and the Blade must render the embedded original, never a broken `storage/` URL. Pin with a never-uploaded key.
- **Replaced media must delete the old file** and `remove` must both clear the setting and delete the stored file. Pin with `Storage::fake('public')` asserting the old file is absent.
- **`/` must not break auth flows**: `admin.login` and `producer.login` return 200 and the landing nav buttons point at them. Pin with route assertions on all three.

---

### Task 1: Settings foundation (table, model, defaults, seeder, helpers)

**Files:**
- Create: `database/migrations/2026_12_05_000001_create_landing_page_settings_table.php`
- Create: `app/Models/LandingPageSetting.php`
- Create: `config/landing_page.php`
- Create: `database/seeders/LandingPageSettingSeeder.php`
- Modify: `app/Helpers/functions.php` (append helpers)
- Create: `tests/Support/CreatesLandingSchema.php`
- Test: `tests/Feature/LandingPageSettingTest.php`

**Interfaces:**
- Produces (used by all later tasks):
  - `LandingPageSetting` — table `landing_page_settings`, `$guarded = []`, casts `value => string`.
  - `landing_setting(string $key, mixed $default = null): mixed` — returns the cached DB value when it is not `null` and not `''` (trimmed); otherwise `$default`; otherwise `config("landing_page.defaults.$key")`.
  - `landing_media_url(string $key, ?string $defaultPath = null): string` — if `landing_setting($key)` non-empty returns `Storage::disk('public')->url('landing_page/'.$value)`, else `$defaultPath ? asset($defaultPath) : ''`.
  - `landing_settings_all(): array` — cached map `key => value`.
  - `landing_cache_forget(): void` — `Cache::forget('landing_page_settings')`.
  - `config('landing_page.defaults')` — flat map of every key to its `index.html` default.
  - `config('landing_page.media')` — list of media keys (used by validation).

- [ ] **Step 1: Write the failing tests** in `tests/Feature/LandingPageSettingTest.php`

Use `CreatesApplication, CreatesLandingSchema` (trait creates `landing_page_settings` via `Schema::create`). Assert:
1. `config('landing_page.defaults.seo_title') === "Mashhadd | مشهد"`.
2. `landing_setting('seo_title')` returns the default when the table is empty.
3. After `LandingPageSetting::create(['key'=>'seo_title','value'=>'Custom'])` and `landing_cache_forget()`, `landing_setting('seo_title')` returns `'Custom'`.
4. `landing_setting('hero_title', 'Fallback')` returns `'Fallback'` when neither DB nor config has it.
5. `landing_media_url('media_hero_image', 'landing_page/images/default.jpg')` equals `asset('landing_page/images/default.jpg')` when unset; after `LandingPageSetting::create(['key'=>'media_hero_image','value'=>'a.png'])`, it equals `Storage::disk('public')->url('landing_page/a.png')`.
6. A setting value `"O'Brien's © · café"` round-trips through `landing_setting()` unchanged.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageSettingTest.php`
Expected: FAIL (helper/model/config missing).

- [ ] **Step 3: Implement migration, model, config, seeder, trait**

- Migration: `landing_page_settings` — `id`, `key` (string, unique index), `value` (text nullable), `timestamps`.
- Model: `protected $table='landing_page_settings'; protected $guarded=[];` casts `key=>string`, `value=>string`.
- `config/landing_page.php`: return `['defaults'=>[…], 'media'=>['media_logo','media_hero_image','media_hero_video','media_og_image']]`. Defaults (verbatim from `index.html`, extract the rest where noted):

```
seo_title          => "Mashhadd | مشهد"
seo_description    => "Mashhadd produces short films, children's films and theater, and develops screenwriters, playwrights and actors across the Arab world. Download the app."
seo_keywords       => "short films, Arab cinema, theater, screenwriting, actors, children's films, Mashhadd, مشهد"
og_title           => "Mashhadd | مشهد"
og_description     => "Cinema for short films, art and human-centric content."
theme_color        => "#070708"
nav_brand          => "MASHHADD"
hero_title         => "Mashhadd"
hero_subline       => (extract from #hero <h2>)
hero_subline_ar    => (extract from #hero <h2> <small>)
hero_cta_ios       => "Download Apps · iOS"
hero_cta_android   => "Android"
store_ios_url      => "https://apps.apple.com/"
store_android_url  => "https://play.google.com/store"
news_heading       => (extract from #news <h2>)   news_heading_ar => (…<small>)
news_1_title => "The Mashhadd app is live"   news_1_body => "Watch short films, children's stories and filmed theater on iOS and Android."
news_2_title => "New genres to explore"      news_2_body => "Action, drama and family collections arrive alongside the original shorts."
news_3_title => (extract)                     news_3_body => (extract)
what_heading => "What we want"                what_heading_ar => "ماذا نريد"
what_lead    => "A home for short cinema, art and human-centric stories, strengthened by artificial intelligence — never replaced by it. We make, teach and stream work that reflects the Arab world in its own voice."
what_1_title => "Short films"         what_1_body => "Original shorts, produced and curated."
what_2_title => "Children's films"    what_2_body => "Safe, imaginative stories in Arabic."
what_3_title => "Theater"             what_3_body => "Stage plays, filmed and live."
what_4_title => "Writing"             what_4_body => "Screenwriting and playwriting support."
what_5_title => "Actors"              what_5_body => "Training and development for performers."
plan_heading => "Our plan"            plan_heading_ar => "خطتنا"
plan_1_title..plan_4_title/body => (extract: Discover/Develop/Produce/Stream)
targets_heading => (extract)          targets_heading_ar => (extract)
targets_1_title..targets_5_title/body => (extract: Directors/Actors/Screenwriters/Content creators/Families)
dl_heading => "Cinema in your pocket" dl_heading_ar => (extract)
footer_copyright => "© 2026 Mashhadd Movies · مشهد"
```

Media keys default to `null` (embedded originals stay in the Blade). `media_hero_video` may default to `null` (video not used yet).
- Seeder: `foreach (config('landing_page.defaults') as $k=>$v) LandingPageSetting::updateOrCreate(['key'=>$k],['value'=>$v]);` (skip null values).
- `CreatesLandingSchema` trait: `Schema::dropIfExists('landing_page_settings'); Schema::create(…)`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageSettingTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_12_05_000001_create_landing_page_settings_table.php app/Models/LandingPageSetting.php config/landing_page.php database/seeders/LandingPageSettingSeeder.php app/Helpers/functions.php tests/Support/CreatesLandingSchema.php tests/Feature/LandingPageSettingTest.php
git commit -m "feat(landing): add settings model, defaults, seeder and helpers"
```

---

### Task 2: Root route + asset relocation + `landing.blade.php`

**Files:**
- Create: `resources/views/landing_page/landing.blade.php` (from `index.html`)
- Modify: `routes/web.php` (add `/`)
- Relocate: `resources/views/landing_page/assets/*` → `public/landing_page/*`
- Test: `tests/Feature/LandingPageViewTest.php`

**Interfaces:**
- Consumes: `landing_setting()`, `landing_media_url()` (Task 1).
- Produces: the rendered landing page at `/`; nav buttons to `route('admin.login')` / `route('producer.login')`.

- [ ] **Step 1: Relocate assets**

Move `resources/views/landing_page/assets/` contents to `public/landing_page/` (so `public/landing_page/style.css`, `…/film-props/…`, `…/images/…`, `…/video/…`). Keep `index.html` and `README.md` in place for reference.

- [ ] **Step 2: Write the failing test** `tests/Feature/LandingPageViewTest.php` (uses `CreatesApplication, CreatesLandingSchema`)

Assert:
1. `get('/')` → 200 and contains `Mashhadd`.
2. `get('/admin/login')` and `get('/producer/login')` → 200.
3. The landing HTML contains `{{ route('admin.login') }}`-derived URL and `{{ route('producer.login') }}`-derived URL (i.e. `admin/login`, `producer/login`).
4. After `LandingPageSetting::create(['key'=>'hero_title','value'=>'MY BRAND'])` + `landing_cache_forget()`, `get('/')` contains `MY BRAND`.
5. `landing.blade.php` file contains `asset('landing_page/style.css')` and no literal `href="assets/style.css"`.

- [ ] **Step 3: Add the root route**

In `routes/web.php` (inside the `installation` middleware group, or above it), add:
`Route::get('/', fn () => view('landing_page.landing'))->name('landing');`

- [ ] **Step 4: Build `landing.blade.php`**

Copy `index.html` verbatim, then: change `href="assets/style.css"` → `{{ asset('landing_page/style.css') }}`; bind each content key with `{{ landing_setting('key') }}` (SEO `<title>`, meta description/keywords/og, theme-color, nav brand, hero title/subline/cta, store URLs, every section heading + Arabic small + card title/body, footer copyright); wrap hero/OG media in `@if(landing_setting('media_hero_image')) <img src="{{ landing_media_url('media_hero_image') }}"> @else <img src="data:…original…"> @endif` (same pattern for logo/og:image; render `media_hero_video` as a `<video>` only when set). Preserve all inline `<style>`, `<script>`, the intro loader, canvas FX, and scroll backgrounds unchanged. Change the two store CTA links to `{{ landing_setting('store_ios_url') }}` / `{{ landing_setting('store_android_url') }}` and the "Login"/"Producer Portal"/"Get Started" nav buttons to `{{ route('admin.login') }}` / `{{ route('producer.login') }}`.

- [ ] **Step 5: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageViewTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add routes/web.php resources/views/landing_page/landing.blade.php public/landing_page tests/Feature/LandingPageViewTest.php
git commit -m "feat(landing): root landing blade bound to settings"
```

---

### Task 3: Admin update controller, FormRequest, media handler, cache invalidation

**Files:**
- Create: `app/Http/Requests/LandingPageSettingRequest.php`
- Create: `app/Http/Controllers/Admin/LandingPageSettingController.php`
- Modify: `routes/admin.php` (add `app-setting/landing` POST)
- Test: `tests/Feature/LandingPageAdminTest.php`

**Interfaces:**
- Consumes: `LandingPageSetting`, `landing_cache_forget()`, `landing_media_url()`, `config('landing_page.defaults')`, `config('landing_page.media')`.
- Produces: `POST admin/app-setting/landing` → `LandingPageSettingController@update` returning `{status:200, success: …}` on success, `{status:400, errors}` on validation failure. Accepts `multipart/form-data`.

- [ ] **Step 1: Write the failing test** `tests/Feature/LandingPageAdminTest.php` (uses `CreatesApplication, CreatesLandingSchema`, `Storage::fake('public')`, acting as admin)

Assert:
1. `postJson(route('admin.appsetting.landing'), ['seo_title'=>'Hi'])` (valid) returns `status 200` and `landing_setting('seo_title') === 'Hi'`.
2. `postJson(…, ['media_hero_image' => UploadedFile::fake()->image('hero.jpg')])` returns 200; `landing_media_url('media_hero_image')` points under `landing_page/`; `Storage::disk('public')->assertExists('landing_page/hero.jpg')` (or the stored name).
3. `postJson(…, ['media_hero_image' => UploadedFile::fake()->create('x.txt', 10, 'text/plain')])` returns 422 with an `errors` entry for `media_hero_image`.
4. Re-uploading a second image deletes the first: `Storage::disk('public')->assertMissing(oldPath)`.
5. Sending `remove_media_hero_image = 1` clears the setting and deletes the stored file.
6. `Cache::has('landing_page_settings')` is false after a successful update (invalidation).

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageAdminTest.php`
Expected: FAIL (route/controller missing).

- [ ] **Step 3: Implement `LandingPageSettingRequest`**

`authorize()` true. `rules()`: for every key in `config('landing_page.defaults')` allow `sometimes|nullable|string` (text); for media keys use `sometimes|nullable|file|mimes:jpg,jpeg,png,webp,svg|max:5120` (images) and `mp4,webm,ogg|max:51200` (videos). Also accept `remove_media_{key}` booleans.

- [ ] **Step 4: Implement `LandingPageSettingController@update`**

Loop text keys → `LandingPageSetting::updateOrCreate(['key'=>$k], ['value'=>$v])`. For each media key: if `remove_media_{key}` truthy, delete the stored file and set value null; else if a file is uploaded, store via `Storage::disk('public')->putFileAs('landing_page', $file, $file->hashName())`, delete the previously stored file, set value to the new filename. Finally `landing_cache_forget()` and return `['status'=>200,'success'=>__('label.setting_save')]`.

- [ ] **Step 5: Register the route**

In `routes/admin.php` after line 241: `Route::post('app-setting/landing', [LandingPageSettingController::class, 'update'])->name('appsetting.landing');`

- [ ] **Step 6: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageAdminTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Requests/LandingPageSettingRequest.php app/Http/Controllers/Admin/LandingPageSettingController.php routes/admin.php tests/Feature/LandingPageAdminTest.php
git commit -m "feat(landing): admin update controller with media upload and validation"
```

---

### Task 4: Admin Settings "Landing Page" tab + accordion UI + labels

**Files:**
- Modify: `app/Http/Controllers/Admin/AppSettingController.php` (inject `landing_page` data)
- Modify: `resources/views/admin/app_setting/index.blade.php` (tab + form + JS)
- Modify: `resources/lang/en/label.php`, `resources/lang/ar/label.php`
- Test: `tests/Feature/LandingPageAdminViewTest.php`

**Interfaces:**
- Consumes: `landing_settings_all()`, `landing_media_url()`, `config('landing_page.defaults')`, `config('landing_page.media')`, `route('admin.appsetting.landing')`.
- Produces: a `#landing` tab with accordions (General & SEO, Hero, News, What, Plan, Targets, Download, Footer, Media) and a `#landing_setting` form posting to `admin.appsetting.landing`.

- [ ] **Step 1: Write the failing test** `tests/Feature/LandingPageAdminViewTest.php`

Assert:
1. `get(route('admin.appsetting'))` returns 200 and contains `id="landing-tab"` and `id="landing"`.
2. The response contains `name="seo_title"`, `name="media_hero_image"` (file input), and `route('admin.appsetting.landing')` URL.
3. `lang/en/label.php` and `lang/ar/label.php` each contain keys `landing_page_settings`, `landing_general_seo`, `landing_hero`, `landing_media`, `landing_reset_default`, `landing_remove`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageAdminViewTest.php`
Expected: FAIL.

- [ ] **Step 3: Inject landing data**

In `AppSettingController::index()`, add `$params['landing_page'] = landing_settings_all();` and `$params['landing_media'] = config('landing_page.media');` inside the `if ($params['data'])` block before `return view(...)`.

- [ ] **Step 4: Add the tab + accordions + JS**

Add a `#landing` nav pill and a `.tab-pane` with `form id="landing_setting" enctype="multipart/form-data"`, containing one Bootstrap accordion per section (General & SEO, Hero, News, What, Plan, Targets, Download, Footer, Media). Text fields use `name="{{$key}}" value="{{ landing_setting($key) }}"`; media fields use `<input type="file" name="media_hero_image">` with a live `<img>`/`<video>` preview (via `landing_media_url()`) and a "Reset to default / Remove" checkbox `name="remove_media_hero_image"`. Add a JS block mirroring the existing `#app_setting` handler that posts `FormData($("#landing_setting")[0])` to `route('admin.appsetting.landing')` and calls `get_responce_message(resp)`.

- [ ] **Step 5: Add label keys** (EN/AR)

`landing_page_settings`, `landing_general_seo`, `landing_hero`, `landing_news`, `landing_what`, `landing_plan`, `landing_targets`, `landing_download`, `landing_footer`, `landing_media`, `landing_reset_default`, `landing_remove`.

- [ ] **Step 6: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/LandingPageAdminViewTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Admin/AppSettingController.php resources/views/admin/app_setting/index.blade.php resources/lang/en/label.php resources/lang/ar/label.php tests/Feature/LandingPageAdminViewTest.php
git commit -m "feat(landing): admin settings tab with accordions and labels"
```

---

### Task 5: Wiring verification, seeder run, and full suite

**Files:**
- Modify: `database/seeders/DatabaseSeeder.php` (call `LandingPageSettingSeeder`)
- Test: none new (verification only)

- [ ] **Step 1: Register the seeder**

Add `$this->call(LandingPageSettingSeeder::class);` to `database/seeders/DatabaseSeeder.php`.

- [ ] **Step 2: Run the seeder + link storage**

Run: `php artisan db:seed --class=LandingPageSettingSeeder` and `php artisan storage:link` (idempotent).
Expected: defaults seeded; `public/storage` symlink exists (or already linked).

- [ ] **Step 3: Verify routes**

Run: `php artisan route:list | grep -E "landing|admin.login|producer.login"`
Expected: `/`, `admin/app-setting/landing`, `admin/login`, `producer/login` all listed.

- [ ] **Step 4: Run the full suite**

Run: `php vendor/bin/phpunit --no-coverage`
Expected: 0 failures (all landing + existing tests green).

- [ ] **Step 5: Commit**

```bash
git add database/seeders/DatabaseSeeder.php
git commit -m "chore(landing): register landing seeder and verify wiring"
```
