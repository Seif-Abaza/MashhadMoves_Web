# ADR-014: Admin-managed Mobile & TV home catalogue

- Status: Accepted
- Date: 2026-11-30

## Context

Flutter's `lib/core/models/content_item.dart` hardcoded `DemoContent.latest`,
`heroSlides` and `platformSections`. Admins had no way to edit them, and the
`category` badge was a literal Arabic string. The admin Categories page
(`admin/category`) was already the content taxonomy source.

## Decision

- Two admin CRUDs under **Content Setup → Mobile&Tv Home**:
  - `Mobile&Tv Home` (`admin.mobile-tv-home.*`) manages `tbl_mobile_tv_home`
    (latest/hero items, bilingual labels, category id, duration, image,
    accent colour, hero lines, sort order, status).
  - `Main Sections` (`admin.mobile-tv-section.*`) manages
    `tbl_mobile_tv_section` (category id, `label_en`, `label_ar`, whitelisted
    icon key, sort order, status).
- Permissions modules `mobile_tv_home` and `mobile_tv_section` were added, so
  the existing `authadmin` + `permission` middleware governs every route;
  deletes sit inside `checkadmin`.
- `POST api/mobile_tv/home` and `POST api/mobile_tv/sections` return only
  active rows, with the category name resolved server-side from `tbl_category`
  (the same table behind `admin/category`). Responses are explicit whitelists
  with bilingual label objects; internal flags and storage columns are excluded.
- Flutter parses these into `MobileTvItem` / `MobileTvSection`, maps icon keys
  through a fixed whitelist, and the home screens prefer API data while
  falling back to `DemoContent` when unavailable or malformed.

## Security notes

- Admin mutations validate category existence, icon allowlist, label lengths,
  image MIME/size, and accent-colour format; output is escaped in Blade and
  native `Text` widgets.
- The public endpoints are read-only, rate-limited (`throttle:100,15`) and
  expose no admin/internal fields.
- Edit buttons use `data-*` attributes with a delegated listener rather than
  interpolating admin text into inline JavaScript.

## Consequences

- The categories page remains the single source of taxonomy; editing a
  category name changes the label delivered to the app.
- Unknown icon keys degrade to a neutral tile instead of crashing the app.
