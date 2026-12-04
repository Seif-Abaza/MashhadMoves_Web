# Mobile & TV Home — Design

## Requirements (EARS)

- While an admin is authenticated with the `mobile_tv_home` permission, when
  they open **Content Setup → Mobile&Tv Home**, the system shall list and edit
  the demo content shown on the Flutter home screens.
- While an admin is authenticated with the `mobile_tv_section` permission,
  when they open **Mobile&Tv Home → Main Sections**, the system shall list and
  edit sections with `category_id`, `label_en`, `label_ar` and `icon`.
- When the Flutter app calls the public home API, the system shall return only
  active home items with their category name resolved from `admin/category`
  data, never internal columns.
- When the Flutter app calls the public sections API, the system shall return
  active sections with bilingual labels and a whitelisted icon key.
- When an unverified or non-admin actor calls any admin CRUD route, the system
  shall deny access; when a caller supplies an unknown icon key or invalid
  category id, the system shall reject the request before saving.

## Three perspectives

### Frontend (Flutter)
- `lib/model/mobiletvhome.dart`: `MobileTvContent`, `MobileTvSection` models
  with strict parsing of `en`/`ar` label maps and optional image/accent.
- `lib/core/models/content_item.dart`: keep `ContentItem`, `HeroSlide`,
  `PlatformSection`; add `MobileTvCatalog` provider-backed source with the
  existing `DemoContent` constants as fallback when the API is unavailable.
- `lib/utils/mobiletv_icons.dart`: whitelist map from icon key → `IconData`.
- `ApiService`/`GeneralProvider`: `mobileTvHome()` / `mobileTvSections()`.
- Wire `features/mobile/mobile_home_screen.dart` and
  `features/tv/tv_home_screen.dart` to prefer API data, keep loading/error/
  empty states, render labels through native `Text` (no HTML evaluation).

### Backend (Laravel)
- Migrations: `tbl_mobile_tv_home` (item_type, title_en/ar, category_id,
  duration, image, storage_type, accent_color, hero line1/2/subtitle en/ar,
  sort_order, status) and `tbl_mobile_tv_section` (category_id, label_en/ar,
  icon key, sort_order, status). Both with `down()` rollback and indexes.
- Eloquent models with casts, guarded attributes, no raw SQL.
- Admin controllers following the existing modal CRUD pattern (index/store/
  update/show/destroy), Eloquent `updateOrCreate`, image validation and
  `Common::saveImage` conventions.
- Public API controller `Api\MobileTvHomeController` with two GET endpoints,
  `API_Response` envelope, eager-loaded category, explicit field whitelist,
  `status=1` filter, and `imageNameToUrl()` decoration.
- Routes: admin resource routes + `admin.mobile_tv_home.*`,
  `admin.mobile_tv_section.*`; API routes in the legacy `Api-Token` group with
  `throttle:100,15`.
- Permissions config modules + route_modules, `label.module_*` keys, sidebar
  entries under Content Setup (parent → child).

### Security
- Admin routes: `authadmin` + `permission` middleware; deletes inside
  `checkadmin`; all Blade forms include `@csrf`.
- Validation: FormRequests with strict allowlists (`item_type`, icon keys),
  integer/exists category id, bilingual labels `string|max:100`, image
  `file|mimes:jpeg,png,jpg,webp|max:2048`, accent as `/^#[0-9A-Fa-f]{6}$/`.
- Output: `{{ }}` escaping in Blade; explicit API resource field whitelist;
  no `created_by`/internal flags/`storage_type` leaked to clients.
- Public read endpoints are unauthenticated by design but rate-limited and
  return only active rows; no admin data in responses.
- Log admin create/update/delete with actor id and record id (no PII).
- Treat API data as untrusted in Flutter: validate types and icon key before
  use; never render API strings as HTML.

## Non-goals
- No changes to the existing admin Categories page (it is the data source).
- No new authentication mechanism; reuse `API_TOKEN`/admin session.
- Web login pages unchanged.
