# Movie Approval Workflow Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Gate producer movie uploads behind an admin approval/rejection workflow with an in-app producer notification on rejection.

**Architecture:** Add a 3-state `approval` flag to `tbl_video` alongside the existing `status` visibility flag; add `producer_id`/`is_read` to `tbl_notification` for targeted in-app messages. Authorization stays in the existing route middleware and config-driven permission catalogue; all UI is Blade + Yajra DataTables.

**Tech Stack:** Laravel 10, PHPUnit, SQLite in-memory for tests, Blade, jQuery DataTables, custom RBAC (`config/permissions.php`).

**Spec:** `docs/superpowers/specs/2026-11-22-movie-approval-design.md`

## Global Constraints

- Movies only: `tbl_video` / `video` module. TV Shows, Shorts and episodes are out of scope.
- `status` remains `0 = Hide, 1 = Show`.
- `approval` is `0 = Pending, 1 = Approved, 2 = Rejected`.
- Producer uploads: `status = 0`, `approval = 0`. Admin uploads: `status = 1`, `approval = 1`.
- Approve: allowed from `[0, 2]` → `approval = 1, status = 1`. Reject: allowed from `[0, 1]` → `approval = 2, status = 0`.
- Producer may toggle visibility only when `approval == 1`.
- Backfill existing movies to `approval = 1` so currently-live content stays visible.
- System roles (`is_system_role = 1`) and legacy no-role admins bypass permission checks; other roles need `video.can_approve`.
- Rejection notification is **in-app only** (no email/push). App-user and admin notification lists must exclude producer notifications.
- No API changes, no audit columns, no TV Show/Shorts changes.
- New labels go in `resources/lang/en/label.php`.

## Review Focus

- **Migration against populated `tbl_video`:** existing live movies must remain visible. → Task 1 test asserts `status = 1` rows are backfilled to `approval = 1`.
- **Producer toggling a Pending/Rejected movie visible:** must be blocked and `status` unchanged. → Task 2 test calls `changeStatus()` on a pending movie and asserts the error + unchanged `status`.
- **App users receiving a producer rejection notification:** must never appear. → Task 1 test asserts `Notification::forAppUsers()` excludes `producer_id != 0`; Task 6 wires the scope into `HomeController`.
- **Producer A accessing Producer B's notifications:** must be impossible. → Task 6 test asserts `forProducer(5)` excludes producer 6's rows and that `read($id)` cannot mark another producer's row read.
- **Rejecting an already-approved/live movie:** must hide it and notify its producer. → Task 3 test rejects an approved movie and asserts `status = 0`, `approval = 2`, and one notification row with the correct `producer_id`.

---

### Task 1: Schema, model constants, and notification scopes

**Files:**
- Create: `database/migrations/2026_11_22_000000_add_approval_to_tbl_video.php`
- Create: `database/migrations/2026_11_22_000001_add_recipient_to_tbl_notification.php`
- Modify: `app/Models/Video.php`, `app/Models/Notification.php`
- Create: `tests/Support/MinimalContentSchema.php`
- Test: `tests/Feature/MovieApprovalSchemaTest.php`

**Interfaces:**
- Produces: `Video::APPROVAL_PENDING = 0`, `APPROVAL_APPROVED = 1`, `APPROVAL_REJECTED = 2` (public consts).
- Produces: `Notification::forAppUsers()` and `Notification::forProducer(int $producerId)` query scopes.
- Produces: `CreatesMinimalContentSchema` trait that creates `tbl_video`, `tbl_notification`, `tbl_producer` in SQLite for tests.

- [ ] **Step 1: Write the failing test**

```php
// tests/Feature/MovieApprovalSchemaTest.php
public function test_existing_live_movies_are_backfilled_to_approved(): void
{
    // schema from CreatesMinimalContentSchema; insert one status=1 and one status=0 row
    // run the 2026_11_22_000000 migration up()
    $this->assertSame(Video::APPROVAL_APPROVED, (int) DB::table('tbl_video')->where('id', 1)->value('approval'));
    $this->assertSame(Video::APPROVAL_PENDING, (int) DB::table('tbl_video')->where('id', 2)->value('approval'));
}

public function test_app_user_scope_excludes_producer_notifications(): void
{
    // insert Notification(producer_id=0) and Notification(producer_id=5)
    $this->assertSame([1], Notification::forAppUsers()->pluck('id')->all());
    $this->assertSame([2], Notification::forProducer(5)->pluck('id')->all());
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=MovieApprovalSchemaTest`
Expected: FAIL — classes/consts/scopes/migrations do not exist yet.

- [ ] **Step 3: Implement the migrations, casts, constants, scopes, and test trait**

Add `approval` unsignedTinyInteger default 0 after `status` to `tbl_video`, backfill `where('status', 1)` rows to `1`, reversible `down()`. Add `producer_id` unsignedInteger default 0 (indexed) and `is_read` unsignedTinyInteger default 0 to `tbl_notification`, reversible `down()`. Follow `2026_11_21_000000_create_access_control_tables.php` conventions (anonymous migration class, `Schema::hasColumn` guards). Add casts for the new columns and the three consts/scopes to the models.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=MovieApprovalSchemaTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add database/migrations app/Models/Video.php app/Models/Notification.php tests/Support tests/Feature/MovieApprovalSchemaTest.php
git commit -m "feat: add movie approval and producer notification schema"
```

---

### Task 2: Producer upload defaults and visibility lock

**Files:**
- Modify: `app/Http/Controllers/Producer/VideoController.php` (`store()` ~line 324, `changeStatus()` ~line 784, `index()` select + status column ~lines 60-112, `rawColumns` ~line 129)
- Modify: `resources/views/producer/video/index.blade.php` (table header before Status)
- Create: `resources/views/admin/video/approval_badge.blade.php` (shared by Tasks 2 and 4)
- Test: `tests/Feature/ProducerMovieVisibilityTest.php`

**Interfaces:**
- Consumes: `Video::APPROVAL_*` constants from Task 1; `approval_badge` partial takes `int $approval`.
- Produces: `producer.video.index` shows an Approval column; `changeStatus()` returns JSON `400` + `label.approval_required` when `approval != 1`.

- [ ] **Step 1: Write the failing test**

```php
public function test_producer_cannot_show_a_pending_or_rejected_movie(): void
{
    // pending movie: approval=0, status=0
    $response = (new \App\Http\Controllers\Producer\VideoController())->changeStatus(
        Request::create('/', 'GET', ['id' => $id])
    );
    $this->assertSame(400, $response->getData(true)['status']);
    $this->assertSame(0, (int) DB::table('tbl_video')->where('id', $id)->value('status'));

    // set approval=2 (rejected), repeat -> still blocked
}

public function test_producer_can_toggle_an_approved_movie(): void
{
    // approval=1, status=0 -> changeStatus -> status=1
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProducerMovieVisibilityTest`
Expected: FAIL — no approval check exists.

- [ ] **Step 3: Implement upload defaults, lock, and Approval column**

In `store()` set `status = 0`, `approval = 0`. In `changeStatus()`, before toggling, return `response()->json(['status' => 400, 'errors' => __('label.approval_required')])` when `approval != 1`. Add `approval` to the `index()` select, insert an `addColumn('approval', fn($row) => view('admin.video.approval_badge', ['approval' => $row->approval])->render())` before `status`, and add `approval` to `rawColumns`. Add the matching `<th>` before Status in the producer index Blade. Render badge as Pending (warning) / Approved (success) / Rejected (danger) using existing `label.pending|approved|rejected`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ProducerMovieVisibilityTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Producer/VideoController.php resources/views/producer/video/index.blade.php resources/views/admin/video/approval_badge.blade.php tests/Feature/ProducerMovieVisibilityTest.php
git commit -m "feat: gate producer movie visibility behind approval"
```

---

### Task 3: Admin approve/reject endpoints and rejection notification

**Files:**
- Modify: `app/Http/Controllers/Admin/VideoController.php` (`store()` ~line 343, add `approve(int $id)`, `reject(int $id)` after `changeStatus()`)
- Modify: `routes/admin.php` (near line 117)
- Test: `tests/Feature/AdminMovieApprovalTest.php`

**Interfaces:**
- Consumes: `Video::APPROVAL_*` from Task 1; `Notification` model from Task 1.
- Produces: `admin.video.approve`, `admin.video.reject` routes; controller methods `approve(int $id)`, `reject(int $id)` returning the codebase's JSON `['status' => 200|400, 'success'|'errors' => ...]`.

- [ ] **Step 1: Write the failing test**

```php
public function test_approve_publishes_and_reject_hides_and_notifies(): void
{
    // pending movie, producer_id=5
    $this->assertSame(200, (new VideoController())->approve($id)->getData(true)['status']);
    $this->assertSame(1, (int) DB::table('tbl_video')->where('id', $id)->value('status'));

    $response = (new VideoController())->reject($id);
    $this->assertSame(200, $response->getData(true)['status']);
    $this->assertSame(2, (int) DB::table('tbl_video')->where('id', $id)->value('approval'));
    $this->assertSame(0, (int) DB::table('tbl_video')->where('id', $id)->value('status'));
    $this->assertSame(5, (int) DB::table('tbl_notification')->whereNotNull('producer_id')->value('producer_id'));
}

public function test_approve_and_reject_reject_invalid_transitions(): void
{
    // approve an already-approved movie -> 400; reject an already-rejected movie -> 400
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AdminMovieApprovalTest`
Expected: FAIL — methods do not exist.

- [ ] **Step 3: Implement approve/reject and routes**

In `store()` (~line 343) add `$insert['approval'] = 1;` alongside the existing `$insert['status'] = 1;` so admin-created movies are approved immediately. Mirror `ReviewController::approve()/reject()` shape (`try/catch`, `label.data_not_found`, `label.invalid_action`, JSON success). `approve()` allows `[PENDING, REJECTED]`, sets `approval = APPROVED, status = 1`. `reject()` allows `[PENDING, APPROVED]`, sets `approval = REJECTED, status = 0`, then creates a `Notification` with `producer_id = $video->producer_id` (skip when 0), `title = __('label.movie_rejected')`, `message = __('label.movie_rejected_message', ['name' => $video->name])`, `status = 1`, `is_read = 0`. Register `POST video/approve/{id}` and `POST video/reject/{id}` inside the `admin.video` group in `routes/admin.php`. Add labels `movie_approved`, `movie_rejected`, `movie_rejected_message`, `approval_required` to `resources/lang/en/label.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AdminMovieApprovalTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/VideoController.php routes/admin.php resources/lang/en/label.php tests/Feature/AdminMovieApprovalTest.php
git commit -m "feat: add admin movie approve/reject with rejection notification"
```

---

### Task 4: Admin Content Library Approval column

**Files:**
- Modify: `app/Http/Controllers/Admin/VideoController.php` (`index()` select ~line 62, column before `status` ~line 112, `rawColumns` ~line 150)
- Modify: `resources/views/admin/video/index.blade.php` (header before Status ~line 85, DataTables columns ~line 193, JS after `change_status`)
- Test: `tests/Feature/AdminContentLibraryColumnTest.php`

**Interfaces:**
- Consumes: `admin.video.approve` / `admin.video.reject` routes from Task 3; `approval_badge` partial from Task 2.
- Produces: Approval column in the admin DataTables JSON and page; `approve_movie(id)` / `reject_movie(id)` JS functions.

- [ ] **Step 1: Write the failing test**

```php
public function test_approval_column_is_rendered_before_status(): void
{
    // ajax request to index() with type_id=1 and a pending movie
    $json = json_decode((new VideoController())->index(Request::create('/', 'GET', [
        'type_id' => 1, 'ajax' => 1, 'draw' => 1, 'start' => 0, 'length' => 10,
    ]))->getContent(), true);
    $columns = array_column($json['columns'], 'data');
    $this->assertSame('approval', $columns[array_search('status', $columns) - 1]);
    $this->assertStringContainsString('Pending', $json['data'][0]['approval']);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AdminContentLibraryColumnTest`
Expected: FAIL — no approval column.

- [ ] **Step 3: Implement the column and UI wiring**

Add `approval` to the select, add `addColumn('approval', ...)` rendering the shared `approval_badge` partial plus Approve/Reject `<button>`s when transition is valid, add `approval` to `rawColumns`. Add `<th>{{ __('label.approval') }}</th>` before the Status `<th>`, the matching DataTables column entry before `status`, and `approve_movie(id)` / `reject_movie(id)` functions that POST with the CSRF token to the Task 3 routes and reload the table on success. Add `label.approval` to `label.php`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AdminContentLibraryColumnTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Admin/VideoController.php resources/views/admin/video/index.blade.php resources/lang/en/label.php tests/Feature/AdminContentLibraryColumnTest.php
git commit -m "feat: show approval column and actions in admin content library"
```

---

### Task 5: Movie Approval permission and Assign Permissions page

**Files:**
- Modify: `config/permissions.php` (line 38), `resources/views/admin/role/add.blade.php` (line 74), `resources/lang/en/label.php`
- Test: `tests/Feature/MovieApprovalPermissionTest.php`

**Interfaces:**
- Consumes: none new.
- Produces: `video.can_approve` capability; checkbox label "Movie Approval" on the Assign Permissions page.

- [ ] **Step 1: Write the failing test**

```php
public function test_video_module_exposes_can_approve_and_route_resolves_to_it(): void
{
    $this->assertContains('can_approve', config('permissions.modules.video'));
    $this->assertSame('video', config('permissions.route_modules.admin.video'));
    $this->assertSame('Movie Approval', __('label.movie_approval'));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=MovieApprovalPermissionTest`
Expected: FAIL — `can_approve` not in video module.

- [ ] **Step 3: Implement the permission wiring**

Add `'can_approve'` to the `video` module array in `config/permissions.php`. In `role/add.blade.php`, wrap the action label in a module/action conditional so `video` + `can_approve` renders `__('label.movie_approval')` while all other actions keep `__('label.' . $action)`. Add `movie_approval => 'Movie Approval'` to `label.php`. Do not rename global `can_approve => 'Approve'` (Reviews/Withdrawals rely on it).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=MovieApprovalPermissionTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add config/permissions.php resources/views/admin/role/add.blade.php resources/lang/en/label.php tests/Feature/MovieApprovalPermissionTest.php
git commit -m "feat: add Movie Approval permission to Assign Permissions"
```

---

### Task 6: Producer in-app notification centre

**Files:**
- Create: `app/Http/Controllers/Producer/NotificationController.php`
- Create: `resources/views/producer/notification/index.blade.php`
- Modify: `routes/producer.php`, `resources/views/producer/layout/sidebar.blade.php`, `resources/views/producer/layout/header.blade.php`, `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/Api/HomeController.php:3661`, `app/Http/Controllers/Admin/NotificationController.php:32`
- Test: `tests/Feature/ProducerNotificationCenterTest.php`

**Interfaces:**
- Consumes: `Notification::forAppUsers()` / `forProducer()` from Task 1; rejection notifications created in Task 3.
- Produces: `producer.notification.index`, `producer.notification.read`, `producer.notification.read-all` routes; `$producerUnreadNotifications` shared with `producer.layout.header`.

- [ ] **Step 1: Write the failing test**

```php
public function test_notifications_are_scoped_to_the_logged_in_producer(): void
{
    // notifications for producer 5 (one unread) and producer 6
    $this->assertSame([1], Notification::forProducer(5)->pluck('id')->all());
    // call read() with producer 5 context on producer 6's notification id -> assert is_read still 0
}

public function test_app_user_notification_query_excludes_producer_rows(): void
{
    // assert Notification::forAppUsers() returns only producer_id=0 row (already in Task 1;
    // here assert HomeController source uses the scope via a source-level or query assertion)
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=ProducerNotificationCenterTest`
Expected: FAIL — controller/routes do not exist.

- [ ] **Step 3: Implement the notification centre and leak fixes**

Add `index()`, `read(int $id)`, `readAll()` to a new `Producer\NotificationController`, all using `Notification::forProducer(Producer_Data()['id'])`; `read`/`readAll` set `is_read = 1` and redirect/JSON back. Add the three routes under the `authproducer` group in `routes/producer.php`. Build `resources/views/producer/notification/index.blade.php` showing title/message/date, unread styling, and Mark as read / Mark all as read actions. Add a Notifications link with unread badge to the producer sidebar and a bell link to the header; register `View::composer('producer.layout.header', ...)` in `AppServiceProvider::boot()` to supply `$producerUnreadNotifications` via `Notification::forProducer(...)->where('is_read', 0)->count()` (guard unauthenticated requests). Change `HomeController::get_notification()` line 3661 to `Notification::forAppUsers()->whereNotIn(...)` and `Admin\NotificationController::index()` line 32 to `Notification::forAppUsers()`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=ProducerNotificationCenterTest`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Producer/NotificationController.php resources/views/producer/notification resources/views/producer/layout routes/producer.php app/Providers/AppServiceProvider.php app/Http/Controllers/Api/HomeController.php app/Http/Controllers/Admin/NotificationController.php tests/Feature/ProducerNotificationCenterTest.php
git commit -m "feat: add producer notification centre and isolate notification lists"
```

---

### Final verification

- [ ] Run the full suite: `php artisan test` — expect all tests PASS.
- [ ] Run `php artisan route:list | grep -E 'video.approve|video.reject|producer.notification'` — expect the new routes present.
- [ ] Manual smoke check: producer uploads a movie → hidden + Pending; admin approves → visible + Approved + producer can toggle; admin rejects → hidden + Rejected + notification appears in producer panel with unread badge; app-user notification API must not include the producer row.
