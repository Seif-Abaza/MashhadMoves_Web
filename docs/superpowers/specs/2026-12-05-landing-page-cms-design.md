# Landing Page CMS — Design

Date: 2026-12-05
Status: Approved (scope: content-only, public disk)

## Intent & why

The app has no public-facing root page today — `/` returns nothing (only
`/admin/login` and `/producer/login` are reachable). There is a finished,
offline-first landing page in `resources/views/landing_page/index.html`
("Mashhadd | مشهد") that should become the site's front door, and its text,
links, images and videos must be editable by admins from the Settings panel
without touching code.

## Goals

- `/` renders the landing page for all visitors.
- `/admin/login` and `/producer/login` keep working unchanged.
- Every piece of *content* (text, CTA/store links, SEO tags, and the headline
  media) is stored in the DB and editable from a new "Landing Page" tab inside
  the existing admin Settings screen, with per-section collapsible accordions.
- Media uploads are validated (image: jpg/jpeg/png/webp/svg; video:
  mp4/webm/ogg), stored on the **public disk** under `landing_page/`, previewed
  live, and support "Reset to default / Remove".
- Landing settings are cached (`Cache::rememberForever`) and invalidated on save.
- Original `index.html` content is the default fallback for every field.

## Non-goals

- Not rebuilding the page's decorative engine (intro countdown, canvas `#fx`,
  scroll-driven film-prop backgrounds, custom cursor) — these stay intact as
  the "style" layer.
- Not touching the existing `tbl_general_setting` app settings.
- Not adding i18n content editing (the page is a single-language marketing
  site; Arabic/English switching of the page content is out of scope).

## Anti-goals

- No broken asset URLs (every static asset referenced via `asset()`).
- No storage bloat (replaced media files are deleted).
- No hardcoded fallbacks that silently diverge from `index.html` defaults.

## Constraints

- Laravel (existing app); Bootstrap-tabbed admin settings screen already exists.
- Route groups: `web.php` = root; `admin.php` prefixed `/admin`; `producer.php`
  prefixed `/producer`. `admin.login` and `producer.login` already exist.
- The template assets currently live in `resources/views/landing_page/assets/`
  and must move to `public/landing_page/` so `asset()` resolves them.

## Approaches

### Media storage (decided)
- **Chosen: public disk.** Files stored at `storage/app/public/landing_page/`
  via `Storage::disk('public')`, served through `php artisan storage:link` and
  `Storage::url('landing_page/'.$name)`. A landing page is always public, so the
  app's existing S3/Wasabi `Common`/`Storage_Type` abstraction adds nothing.
- Rejected: reusing `Common`/`Storage_Type` — couples a public marketing page
  to the app's private media pipeline and complicates "reset to default".

### Settings storage (decided)
- **Chosen: key-value table** `landing_page_settings` (`key` unique string,
  `value` nullable text), model `LandingPageSetting`, plus a
  `config/landing_page.php` defaults array and a seeder that upserts every
  default. Consistent with the app's existing `tbl_general_setting` pattern and
  simplest for the admin form (each field = one key).
- Rejected: a single JSON blob row — harder to migrate, seed, and validate
  per-field in `FormRequest`.

### Template conversion strategy (decided)
- Keep `index.html`'s inline `<style>` and `<script>` blocks byte-for-byte as
  the "style/behavior" layer.
- Parameterize only content: replace literal strings, store URLs, `<title>`/
  `<meta>`, and media `src`/`url` with `landing_setting('key', default)`.
- Move `assets/` to `public/landing_page/` and rewrite every local reference to
  `asset('landing_page/...')`. Embedded base64 images (cursor, some film props)
  stay inline unless they are the manageably-chosen headline media.

## Scope of editable content (content audit)

The template's real sections are: `intro` (loader), `hero`, `news`, `what`,
`plan`, `targets`, `dl` (store download), `seo`/footer. The generic list in the
request (Testimonials, FAQ) does **not** exist here, so fields map to the real
sections:

- **General & SEO:** page `<title>`, meta description, keywords, `og:image`,
  theme color, favicon/logo.
- **Hero:** brand name/wordmark, hero headline + subline, primary CTA text,
  hero background image (and/or video), app-store badges.
- **News / What / Plan / Targets:** each section heading and its card titles +
  body copy (repeatable where they are cards).
- **Download (dl):** iOS store URL, Android store URL, section heading.
- **Footer / Social:** footer copyright line, social link URLs.
- **Media (dedicated accordion):** logo, hero image, hero video, OG image,
  section illustrations — each with upload + live preview + "Reset to default".

Explicitly **not** editable (decorative): the intro countdown timing, canvas FX,
scroll-driven film-prop SVG backgrounds, custom cursor. These remain hardcoded.
**Decision (approved): content-only scope** — the decorative layer stays
hardcoded; only visitor-facing content and headline media are editable.

> Builder note: the exact final key list is produced during implementation by
> extracting every literal from `index.html`; the seeder then carries those
> exact values as defaults.

## What's left to the builder

- Exact field/key inventory + `config/landing_page.php` defaults + seeder.
- `landing_setting()` helper + cache invalidation.
- `LandingPageSetting` model + migration + seeder.
- `LandingPageSettingController` (index data + `update`), `LandingPageSettingRequest`
  (validation incl. image/video MIME + size), media upload/delete handler.
- `landing.blade.php` + `public/landing_page/` asset relocation.
- `Route::get('/', …)` in `web.php`; nav buttons to `route('admin.login')` /
  `route('producer.login')`.
- Admin Settings tab + accordion Blade view + route.
- Tests: landing page renders with defaults and with overridden settings; media
  validation; cache invalidation; `/`, `/admin/login`, `/producer/login` routes.
