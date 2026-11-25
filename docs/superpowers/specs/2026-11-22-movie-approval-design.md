# Movie Approval Workflow — Design

Date: 2026-11-22
Scope: **Movies only** (`tbl_video` / the `video` module). TV Shows, Shorts and their episodes are explicitly out of scope.

## Intent / why

Producer-uploaded movies currently go live immediately: `Producer\VideoController::store()` hard-codes `status = 1` (`app/Http/Controllers/Producer/VideoController.php:324`). The requirement is a moderation gate:

- A producer's upload starts hidden and **Pending**.
- A system role holding the "Movie Approval" permission can **Approve** (movie becomes visible; producer may then show/hide it freely) or **Reject** (movie stays hidden, producer is notified in-app to follow up with administration).
- Content Library tables gain an **Approval** column before **Status**; Assign Permissions gains a **Movie Approval** checkbox.

## Goals

1. Producer movie uploads start `approval = 0` (Pending) and `status = 0` (Hide).
2. Authorized admin (role with `video.can_approve`, or any system role which bypasses checks) can Approve or Reject a movie.
3. **Approve:** `approval = 1`, `status = 1` — producer can subsequently toggle show/hide normally.
4. **Reject:** `approval = 2`, `status = 0` — producer cannot toggle visibility and receives an in-app notification in the producer panel.
5. Content Library tables (admin + producer) show an **Approval** badge column before **Status**.
6. Producer panel gains a notifications page with a bell + unread badge in the header.
7. Assign Permissions page shows a **Movie Approval** checkbox under the Movies module.

## Non-goals / anti-goals

- No approval workflow for TV Shows, Shorts, or episodes.
- No email or OneSignal push for rejection — **in-app producer notification only** (per decision).
- No internal messaging / ticketing system; the notification table is intentionally simple so it can be upgraded later.
- No API changes: mobile still reads `status = 1`; approved movies become visible because approval flips `status` to `1`.
- No audit columns (`approved_by`, `approved_at`) — not requested.
- No change to producer upload broadcast notifications to app users.

## Constraints

- Traditional Laravel 10 + Blade + Yajra DataTables admin panel (no Livewire/Vue/Filament). Follow existing patterns.
- Custom config-driven RBAC (`config/permissions.php`); authorization is entirely route middleware (`CheckPermission`) — no policies/Gates/`@can`.
- `status` must remain `0 = Hide, 1 = Show` (API filters and toggle JS depend on it).
- System roles (`is_system_role = 1`, e.g. "Owner") and legacy no-role admins bypass all permission checks.
- `tbl_notification` currently has **no recipient field** and is read by the mobile API (`HomeController::get_notification`, line 3661) — producer notifications must be excluded there.
- Producers have no push token; `tbl_producer.email` and SMTP exist but are out of scope.
- Schema source of truth is SQL dumps in `db/`; new schema goes through Laravel migrations.

## Approaches considered

1. **Separate 3-state `approval` flag + in-app producer notification — SELECTED.** Keeps moderation separate from visibility, API `status = 1` filters keep working, and gives the producer a visible rejection reason. Matches all stated requirements.
2. Two-state approval only (Pending/Approved) — rejected: user now requires Reject + notification.
3. Reuse `status` as a multi-state field — rejected: breaks API filters and toggle logic.

## Decided design (file-by-file)

### Schema — new migrations
1. `2026_11_22_000000_add_approval_to_tbl_video.php`
   - `approval` TINYINT `NOT NULL DEFAULT 0` (`0 Pending, 1 Approved, 2 Rejected`), added after `status`; reversible `down()`.
   - **Backfill** existing rows to `approval = 1` so currently-live content stays approved/visible.
2. `2026_11_22_000001_add_recipient_to_tbl_notification.php`
   - `producer_id` unsigned int `NOT NULL DEFAULT 0` (0 = global/app-user notification), indexed.
   - `is_read` TINYINT `NOT NULL DEFAULT 0` (used only for producer notifications; app users keep using `tbl_read_notification`).
   - Reversible `down()`.

### Models
- `app/Models/Video.php`: add `'approval' => 'integer'` to `$casts`.
- `app/Models/Notification.php`: add `producer_id` and `is_read` to `$casts`.

### Upload
- `Producer\VideoController::store()` (~line 324): `status = 0`, `approval = 0`.
- `Admin\VideoController::store()` (~line 343): `status = 1`, `approval = 1` (admin-created movies are immediately approved; only producer uploads are gated).

### Admin approval/rejection
- `Admin\VideoController::index()`: select `approval`; new `addColumn('approval', ...)` before `status` rendering badges (Pending = warning, Approved = success, Rejected = danger, reusing `label.pending/approved/rejected`) plus Approve/Reject buttons; include `approval` in `rawColumns`.
- `Admin\VideoController::approve(int $id)`: allow from `[0, 2]`; set `approval = 1, status = 1`; JSON success. Mirror `ReviewController::approve()` style.
- `Admin\VideoController::reject(int $id)`: allow from `[0, 1]`; set `approval = 2, status = 0`; create a `Notification` with `producer_id = $video->producer_id`, title `label.movie_rejected`, message from `label.movie_rejected_message` with the movie name substituted, `status = 1`, `is_read = 0`; JSON success. Skip notification if `producer_id == 0`.
- `routes/admin.php`: `POST video/approve/{id}` → `video.approve`; `POST video/reject/{id}` → `video.reject`. `admin.video` already maps to module `video`, and `.approve/.reject` resolve to `can_approve` in `CheckPermission` — no route-map change.

### Permissions / Assign Permissions page
- `config/permissions.php:38`: add `can_approve` to the `video` module actions (checkbox appears automatically).
- `resources/views/admin/role/add.blade.php:74`: override the label for `video.can_approve` only → **Movie Approval** (new `label.movie_approval`), leaving global `can_approve` = "Approve" intact for Reviews/Withdrawals.
- `resources/lang/en/label.php`: add `approval`, `movie_approval`, `movie_approved`, `movie_rejected`, `movie_rejected_message`, `awaiting_approval`. (`pending`, `approved`, `rejected`, `approve`, `reject`, `notifications` already exist.)

### Producer visibility lock
- `Producer\VideoController::index()` + `resources/views/producer/video/index.blade.php`: show Approval badge column before Status; render the status toggle only when `approval == 1`.
- `Producer\VideoController::changeStatus()`: if `approval != 1`, return JSON error (`label.awaiting_approval` / rejected message) and leave `status` unchanged. This closes the self-approval bypass.

### Producer notifications (in-app)
- `app/Http/Controllers/Producer/NotificationController.php`: `index()` lists `Notification::where('producer_id', $loggedInProducerId)->orderBy('id','desc')->paginate(...)`; `read($id)` and `readAll()` mark `is_read = 1`, scoped to the logged-in producer.
- `resources/views/producer/notification/index.blade.php`: list title/message/date + unread styling + Mark as read / Mark all as read actions.
- `routes/producer.php`: `GET notification` → `producer.notification.index`; `POST notification/read/{id}` → `producer.notification.read`; `POST notification/read-all` → `producer.notification.read-all`.
- `resources/views/producer/layout/sidebar.blade.php`: add a Notifications link (with unread count badge) alongside other menu items.
- `resources/views/producer/layout/header.blade.php`: add a bell icon link to the notifications page with an unread-count badge. Unread count is supplied by a `View::composer('producer.layout.header', ...)` registered in `app/Providers/AppServiceProvider.php` (avoids a raw query in Blade; consistent with the project's layout structure).
- `app/Http/Controllers/Api/HomeController.php:3661`: add `->where('producer_id', 0)` to `get_notification()` so app users never receive producer notifications.
- `Admin\NotificationController::index()`: add `where('producer_id', 0)` so producer notifications don't appear in the admin broadcast list.

### Admin UI wiring
- `resources/views/admin/video/index.blade.php`: add **Approval** `<th>` before **Status**, matching DataTables column, and `approve_movie(id)` / `reject_movie(id)` JS (POST + CSRF, reload table on success), mirroring `approve_review`/`reject_review`.

## What's left to the builder

Calls made in this design — flag disagreements before I write the plan:
- **Backfill existing movies to Approved** so migration doesn't hide live content.
- **Admin-created movies are Approved immediately**; only producer uploads are gated.
- **Reject also hides an approved movie** (`status = 0`) and notifies its producer.
- **Producer can re-toggle show/hide only while Approved**; a rejected movie requires admin follow-up (admin may then approve it).
- **Email/push not used** for rejection — in-app notification only, as chosen.
- **Notification table extended in place** (`producer_id`, `is_read`) rather than a separate table, to keep the door open for the future internal-messages/ticketing upgrade.
- App-user and admin notification lists explicitly filter producer notifications out.
- No changes to TV Shows/Shorts/API; no audit fields.

Please approve this updated design (or tell me what to change), and I'll write the implementation plan.
