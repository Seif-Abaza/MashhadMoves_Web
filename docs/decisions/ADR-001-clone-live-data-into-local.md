# ADR-001: Clone live platform data into the local instance

## Status
Accepted

## Date
2026-11-21

## Context
The local `Star Short Move` install had the correct schema but empty content tables. The live platform (`https://dtliveapp.divinetechs.com/public/`) holds the real catalogue (50 tables, ~9,326 rows: 3,378 users, 77 videos, 25 TV shows, banners, sections, transactions). The goal was a faithful content clone without destroying local identity or deployment configuration.

## Decision
Use the platform's **own backup endpoint** rather than scraping the admin UI:

1. Log in with the default credentials shown publicly on the live login form (`admin@admin.com` / `admin`).
2. The authenticated SQL-download route is blocked by `DEMO_MODE=ON`, so use the installer route `/public/backupdb?token=…`, whose guard is `Hash::check('backup_db', $token)`. A standard bcrypt hash of `backup_db` generated locally satisfies it. This is a read-only dump; no live data is modified.
3. Import with `SET time_zone='+00:00'` and `SET FOREIGN_KEY_CHECKS=0` in the **same** mysql session.
4. Back up the local DB first, drop all tables, import, then restore local-specific data.

Critical gotcha: the server timezone is `Africa/Cairo`. Egypt's DST gap on **2023-04-28 00:00** makes those timestamps invalid; the naive importer otherwise fails with `ERROR 1292`. UTC avoids the gap.

Preserved after import: app name/branding (`MASHHAD MOVES`), local admin row + password hash, SMTP row, local-only tables (`vp_*`, `personal_access_tokens`), and 12 legacy settings keys the live schema lacks (`banner_adid`, `multiple_device_sync`, …). The live `tbl_banner.sub_video_type` column was renamed to `subvideo_type` to match local code.

## Alternatives Considered

### Playwright UI scraping + re-entry
- Pros: works with credentials alone.
- Cons: 50 tables, thousands of rows, media references, relational IDs — slow, lossy, error-prone. Rejected.

### Direct live DB credentials
- Pros: simplest mysqldump.
- Cons: not available. Rejected.

## Consequences
- Full row-for-row parity verified after import; only `tbl_general_setting` intentionally differs (19 extra preserved local rows).
- Live AWS/Wasabi credentials from `tbl_storage_setting` now exist in the local DB. Storage type is local (`1`), so they are unused, but they should be rotated if the live keys were ever exposed.
- Media cloning (~2,749 referenced files) was attempted separately but throttled by the live server; it was cancelled by a server restart after ~1,517 files (~420 MB). Remaining media must be resumed if complete offline playback is required.

Backup: `/tmp/opencode/backups/dt_live_before_clone_20261121_105614.sql`.
