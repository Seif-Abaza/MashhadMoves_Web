# Internal Mail System Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the legacy Admin↔Producer messaging with a Gmail-class internal webmail (folders, labels, threading, To/CC/BCC, WYSIWYG, attachments, real-time, Telegram) in both portals.

**Architecture:** A new `mail_*` schema with per-user state rows for every participant; shared JSON controllers resolve the current `MailUser` from whichever guard is authenticated; a Vue 3 (CDN) three-pane client with Quill 2, fileinput, Echo/Reverb + polling, sound, and Telegram copies reusing the existing Telegram service layer. Legacy conversation tables are migrated and then dropped.

**Tech Stack:** Laravel 10.50.2 / PHP 8.5 / MySQL `dt_live`, Vue 3 (CDN global build), Quill 2 (CDN), jQuery 3, Laravel Echo + Reverb, `ezyang/htmlpurifier`, PHPUnit 10.

**Spec:** `docs/superpowers/specs/2026-12-04-internal-mail-system-design.md`

## Global Constraints

- Laravel 10.50.2 / PHP 8.5 / MySQL `dt_live`; `zip`, `gd`, `fileinfo` extensions available.
- Vue 3 via CDN global build; Quill 2 via CDN; **no** Vite/Mix pipeline changes; jQuery stays for layout/fileinput plugins.
- Keep and reuse: `TelegramManager`/`TelegramChannel`/`TelegramSettingService`, Reverb/Echo layout wiring, `public/assets/sound/message.mp3`, `public/assets/plugins/fileinput/*`, `themes.css` `--mm-*` tokens, `theme-manager.js`, producer `telegram_id`, encrypted Telegram token.
- Remove: Chatty plugin, `velocity-shim.js`, `public/assets/js/messaging.js`, legacy conversation controllers/models/routes/policies/events/services/views/tests, and the `messages` permission module.
- Option A full replacement: migrate `tbl_conversation`/`tbl_message`/`tbl_message_attachment` into `mail_*`, then drop the legacy tables (forward-only migration, documented irreversible).
- Anyone may mail anyone (Option A); cross-type sends fire Telegram/email, same-type sends are in-app only.
- Every participant (sender included) gets a `mail_user_states` row; trash purge deletes only trashed rows older than 30 days and hard-deletes a mail only when no user has a state row left.
- HTMLPurifier (`ezyang/htmlpurifier`) purifies `body_html` before storage; `body_text` generated for snippets/search.
- Policies scope every read to To/CC/BCC participants; BCC is hidden from everyone except the sender and the BCC recipient.
- Attachments and ZIPs are private (`storage/app/private/mail_attachments`, `mail_zips`) and served only via signed, authorized routes.
- Telegram/email/ZIP work is queued (`ShouldQueue`); failures are caught and logged, never failing the send request.
- Branding stays `MASHHAD MOVES`; local admin `admin@admin.com` / `admin`; local SMTP; `dt_live`.
- Commit only files belonging to this plan. Work continues on top of `417c269`; PR #1 is superseded.

## Review Focus

- **Stored XSS via rich text** — a body containing `<script>` or `onerror=` must be stored purified and rendered inert. Test: `MailSendTest::test_rich_text_body_is_purified_before_storage` (Task 3).
- **BCC privacy** — a non-BCC recipient viewing a thread must never see BCC recipients. Test: `MailFoldersTest::test_bcc_recipients_are_hidden_from_non_bcc_viewers` (Task 2).
- **Per-user trash isolation** — one user trashing a mail must not change another user's copy, and the purge must never delete a mail another user still holds. Tests: `MailBulkActionsTest::test_trash_does_not_touch_other_users_state` (Task 2) and `MailPurgeTest::test_purge_deletes_only_trashed_states_and_keeps_shared_mails` (Task 4).
- **Unauthorized attachment access** — a guessed or unsigned attachment/ZIP URL must return 403/404. Test: `MailAttachmentTest::test_foreign_user_cannot_download_attachment` (Task 4).
- **Broadcast outage failing a send** — a throwing broadcaster must not fail the send POST. Test: `MailSendTest::test_send_succeeds_when_broadcast_fails` (Task 3).

---

### Task 1: Mail schema, models, MailUser resolver, and HTML sanitizer

**Files:**
- Modify: `composer.json`, `composer.lock` (via `composer require ezyang/htmlpurifier`), `tests/Support/CreatesMinimalContentSchema.php`, `config/permissions.php`
- Create: `database/migrations/2026_12_04_200001_create_mail_tables.php`
- Create: `app/Models/MailThread.php`, `app/Models/Mail.php`, `app/Models/MailRecipient.php`, `app/Models/MailUserState.php`, `app/Models/MailLabel.php`, `app/Models/MailLabelAssignment.php`, `app/Models/MailAttachment.php`, `app/Models/MailUserSettings.php`
- Create: `app/Support/MailUser.php`, `app/Services/MailUserResolver.php`, `app/Services/HtmlSanitizer.php`
- Test: `tests/Feature/MailSchemaTest.php`, `tests/Unit/HtmlSanitizerTest.php`

**Interfaces:**
- Consumes: nothing new.
- Produces:
  - `MailUser` value object: `__construct(string $type, int $id)`, `type(): string`, `id(): int`, constants `TYPE_ADMIN='admin'`, `TYPE_PRODUCER='producer'`, `TYPE_USER='user'`.
  - `MailUserResolver::resolve(): MailUser` — returns the authenticated admin or producer identity; throws `RuntimeException` when neither guard is authenticated.
  - `HtmlSanitizer::clean(string $html): string`, `HtmlSanitizer::toText(string $html): string`.
  - Tables with exact names: `mail_threads`, `mails`, `mail_recipients`, `mail_user_states`, `mail_labels`, `mail_label_assignments`, `mail_attachments`, `mail_user_settings`.
  - `MailUserState` casts: `unread`/`starred`/`important` bool, `snoozed_until`/`trashed_at` datetime, `folder` string; unique `(user_type, user_id, mail_id)`.
  - `MailAttachment` columns include `owner_type`/`owner_id` (the uploader) so pending uploads are attributable; unique `uuid`.
  - `MailUserSettings`: `id`, `user_type`, `user_id`, `signature` (text nullable), `muted` (bool default false); unique `(user_type, user_id)`.
  - `Mail` relations: `thread()`, `recipients(): HasMany`, `attachments(): HasMany`, `sender(): MorphTo` (via `sender_type`/`sender_id`), `states(): HasMany`.
  - `MailThread` relations: `mails(): HasMany`, `attachments(): HasManyThrough`, `recipients(): HasManyThrough`; `lastMail()`.
  - `config('permissions.modules.mails') = ['can_view','can_create','can_edit']` and `route_modules['admin.mail'] = 'mails'`; migration seeds the `mails` module (`can_view/can_create/can_edit` = 1) for every active custom admin role.

- [ ] **Step 1: Write the failing tests**

`MailSchemaTest` asserts: the eight tables exist with the columns from the spec (check `mail_user_states` unique index, `mail_recipients` unique `(mail_id, kind, recipient_type, recipient_id)`, `mail_labels` unique `(user_type, user_id, name)`); `Mail::create([...])->recipients()->create([...])` and `->states()->create([...])` persist; inserting a duplicate `(user_type, user_id, mail_id)` state throws a unique-constraint violation; `config('permissions.modules.mails')` equals `['can_view','can_create','can_edit']`.

`HtmlSanitizerTest` asserts: `<script>alert(1)</script>` and `onerror=` attributes are removed; `<p>`, `<strong>`, `<a href target rel>`, `<ul><li>` survive; `toText()` returns the plain text of the same HTML without tags.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailSchemaTest.php tests/Unit/HtmlSanitizerTest.php`
Expected: FAIL (classes/tables missing).

- [ ] **Step 3: Add the dependency and migration**

`composer require ezyang/htmlpurifier`. Create `2026_12_04_200001_create_mail_tables.php` with the eight tables per the spec (FKs to `tbl_admin`/`tbl_producer` omitted; plain indexed columns like the existing codebase), the unique indexes above, and the `AdminRolePermission` seeding for module `mails`. Add the eight tables to `tests/Support/CreatesMinimalContentSchema.php` (drop-if-exists + create) so tests can rebuild them. Run `php artisan migrate --force`.

- [ ] **Step 4: Implement models, value object, resolver, and sanitizer**

Create the eight models in `app/Models/` using `protected $table`, `$guarded = []`, and the casts/relations from Interfaces. `MailThread::lastMail()` returns the latest mail ordered by id desc. Create `MailUser`, `MailUserResolver` (checks `Auth::guard('admin')` then `Auth::guard('producer')`), and `HtmlSanitizer` (HTMLPurifier with the allowlist from the spec; `toText()` via `strip_tags` + whitespace collapse).

- [ ] **Step 5: Wire the permissions module**

Update `config/permissions.php`: add `'mails' => ['can_view', 'can_create', 'can_edit']` to `modules` and `'admin.mail' => 'mails'` to `route_modules`.

- [ ] **Step 6: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailSchemaTest.php tests/Unit/HtmlSanitizerTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add composer.json composer.lock config/permissions.php database/migrations/2026_12_04_200001_create_mail_tables.php app/Models/MailThread.php app/Models/Mail.php app/Models/MailRecipient.php app/Models/MailUserState.php app/Models/MailLabel.php app/Models/MailLabelAssignment.php app/Models/MailAttachment.php app/Models/MailUserSettings.php app/Support/MailUser.php app/Services/MailUserResolver.php app/Services/HtmlSanitizer.php tests/Support/CreatesMinimalContentSchema.php tests/Feature/MailSchemaTest.php tests/Unit/HtmlSanitizerTest.php
git commit -m "feat(mail): add mail schema, models, MailUser resolver and HTML sanitizer"
```

---

### Task 2: Folders, labels, thread listing, search, counts, and bulk actions

**Files:**
- Create: `app/Http/Controllers/Mail/MailboxController.php`
- Create: `app/Http/Requests/BulkMailRequest.php`, `app/Http/Requests/StoreMailLabelRequest.php`
- Create: `app/Services/MailFolderService.php`, `app/Services/MailStateService.php`
- Modify: `routes/admin.php`, `routes/producer.php`
- Test: `tests/Feature/MailFoldersTest.php`, `tests/Feature/MailBulkActionsTest.php`

**Interfaces:**
- Consumes: Task 1 models/resolver; `MailThreadPolicy` does not exist yet — policy checks in this task are inline `abort_unless` guards that Task 3's `MailSendTest` will later back with real policies, or add `app/Policies/MailThreadPolicy.php`/`MailLabelPolicy.php` here (see Step 3; the plan adds them in this task so every later task can call `$this->authorize()`).
- Produces:
  - `MailStateService::apply(MailUser $user, array $threadIds, string $action, array $options = []): void` — actions: `mark_read`, `mark_unread`, `archive`, `trash`, `restore`, `spam`, `unspam`, `star`, `unstar`, `important`, `unimportant`, `snooze` (options `until` datetime, sets `snoozed_until` and leaves folder `inbox`), `unsnooze` (clears `snoozed_until`), `label_add` (options `label_id`), `label_remove` (options `label_id`). Every action writes only the caller's own `mail_user_states` rows (create-if-missing with defaults), never another user's.
  - `MailFolderService::counts(MailUser $user): array` — keys `inbox`, `starred`, `important`, `sent`, `drafts`, `archive`, `spam`, `trash`, `unread`, `labels` (array of `{id,name,color,count}`).
  - `MailFolderService::threads(MailUser $user, array $filters, int $page): array` — returns `{threads, page, has_more}` with 25 threads per page; filters: `folder`, `label_id`, `q`, `unread`, `starred`, `important`, `has_attachment`, `from_type`, `from_id`, `since`, `until`. `q` matches subject, `mail_recipients.recipient_name`, or `mails.body_text` via `LIKE`. Inbox listing excludes the caller's states where `snoozed_until > now()` and clears an expired `snoozed_until` when it is encountered (resurfacing).
  - `MailboxController`: `index()` (view), `folders()`, `threads(Request)`, `thread(MailThread)` (thread JSON with mails and recipients; BCC filtered per the rule in Review Focus; viewing marks the viewer's own `mail_recipients.read_at = now()` and their state `unread = 0` — this powers read receipts), `bulk(BulkMailRequest)`, `labels()`, `storeLabel(StoreMailLabelRequest)`, `updateLabel(MailLabel, StoreMailLabelRequest)`, `destroyLabel(MailLabel)`, `settings()` (returns the caller's `MailUserSettings` row, creating it with defaults on first read), `updateSettings(Request)` (saves `signature` and `muted`), `unreadCount()` (integer for the portal sidebar badge).
  - Routes: `admin.mail.index|folders|threads|thread|bulk|labels|labels.store|labels.update|labels.destroy|settings|settings.update|unreadCount` and the same under `producer.mail.*` (both groups point at `Mail\MailboxController`; admin group keeps the `permission` middleware).

- [ ] **Step 1: Write the failing tests**

`MailFoldersTest` seeds two mails between an admin and two producers, asserts: `folders()` returns correct inbox/unread/sent counts per user; `threads({folder:'inbox'})` lists only the viewer's inbox threads with unread styling fields; search `q` matches subject and sender name; `has_attachment=1` filters; `test_bcc_recipients_are_hidden_from_non_bcc_viewers` seeds a mail with a BCC recipient and asserts the BCC entry is absent for the To recipient's thread JSON but present for the BCC recipient and the sender.

`MailBulkActionsTest` seeds mails for admin 1 and producer 1/2, then asserts: `bulk(['threads'=>[t], 'action'=>'trash'])` by producer 1 changes only producer 1's state (`test_trash_does_not_touch_other_users_state`); `restore` moves it back; `mark_read`/`mark_unread`/`star`/`unstar`/`archive`/`spam` each update only the caller's row; `snooze` with `until` sets `snoozed_until` and an inbox listing hides the thread until the time passes; `label_add` with a foreign label id is rejected 403; `settings()` returns defaults on first read and `updateSettings` persists `signature`/`muted`; `thread()` viewing sets the viewer's `read_at` and `unread=0` (read receipt).

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailFoldersTest.php tests/Feature/MailBulkActionsTest.php`
Expected: FAIL (routes/controllers missing).

- [ ] **Step 3: Implement services, policies, requests, and controller**

Create `MailStateService` (folder/flag transitions per Interface; `trash` sets `trashed_at=now()`, `restore` clears it and returns to `inbox`; `label_add`/`label_remove` upsert/delete `mail_label_assignments` only for labels owned by the caller). Create `MailFolderService` (counts and threads queries; inbox excludes `folder != inbox`; sent = `folder=sent`; drafts = `folder=draft`; starred/important/archive/spam/trash filter on the caller's state columns). Create `BulkMailRequest` (validate `threads` array of ints and `action` in the allowed list; authorize label actions via the label owner check) and `StoreMailLabelRequest` (name required max 60 unique per user, color hex). Create `app/Policies/MailThreadPolicy.php` and `app/Policies/MailLabelPolicy.php` and register both in `app/Providers/AuthServiceProvider.php`: `view(MailThread)` = the user is sender or a To/CC/BCC recipient of any mail in the thread; label policy = label owner. Create `MailboxController` with the methods from Interfaces, calling `$this->authorize('view', $thread)` on `thread()`.

- [ ] **Step 4: Add routes**

In `routes/admin.php` inside the `authadmin, permission` group add the `mail` routes from Interfaces; in `routes/producer.php` inside the `authproducer` group add the same names under `producer.mail.*`. Route parameter for the thread: `{thread}` bound to `MailThread`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailFoldersTest.php tests/Feature/MailBulkActionsTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Mail/MailboxController.php app/Http/Requests/BulkMailRequest.php app/Http/Requests/StoreMailLabelRequest.php app/Services/MailFolderService.php app/Services/MailStateService.php app/Policies/MailThreadPolicy.php app/Policies/MailLabelPolicy.php app/Providers/AuthServiceProvider.php routes/admin.php routes/producer.php tests/Feature/MailFoldersTest.php tests/Feature/MailBulkActionsTest.php
git commit -m "feat(mail): add folders, labels, thread listing, search and bulk actions"
```

---

### Task 3: Compose, send, reply/reply-all/forward, drafts, recipients search, and notifications

**Files:**
- Create: `app/Http/Controllers/Mail/ComposeController.php`
- Create: `app/Http/Requests/SendMailRequest.php`, `app/Http/Requests/ReplyMailRequest.php`, `app/Http/Requests/DraftMailRequest.php`
- Create: `app/Services/MailComposer.php`, `app/Services/MailNotificationService.php`
- Create: `app/Events/MailReceived.php`, `app/Jobs/SendAdminMailTelegramAlert.php`, `app/Jobs/SendProducerMailTelegramAlert.php`, `app/Mail/NewMailMessage.php`, `resources/views/mail/new-mail.blade.php`
- Modify: `routes/admin.php`, `routes/producer.php`, `routes/channels.php`
- Test: `tests/Feature/MailSendTest.php`, `tests/Feature/MailRecipientSearchTest.php`, `tests/Feature/MailDraftTest.php`, `tests/Feature/MailNotificationTest.php`

**Interfaces:**
- Consumes: Task 1 models/resolver/sanitizer, Task 2 policies and state service.
- Produces:
  - `MailComposer::send(MailUser $from, SendMailRequest $request): MailThread`, `MailComposer::reply(MailUser $from, MailThread $thread, ReplyMailRequest $request): Mail`, `MailComposer::saveDraft(MailUser $from, DraftMailRequest $request): Mail`.
  - `SendMailRequest` validation: `to` required array min 1, each `{type in:admin,producer,user, id}` with `id` existing in the matching table (`tbl_admin`/`tbl_producer`/`tbl_user`); `cc`/`bcc` optional same shape; `subject` required string max 255 for send (nullable for drafts); `body_html` required string; `priority` in:high,normal,low default normal; `read_receipt` boolean; `attachment_ids` array of ints existing in `mail_attachments` (owned by sender or pending).
  - `MailComposer` stores `body_html = HtmlSanitizer::clean(...)`, `body_text = HtmlSanitizer::toText(...)`, creates recipient rows (to/cc/bcc), state rows for every participant (sender `sent` unread 0; recipients `inbox` unread 1), bumps thread `last_message_at`/`message_count`, and for replies copies original attachments by creating new `mail_attachments` rows with the same path when `include_attachments` is set.
  - `MailNotificationService::notify(Mail $mail): void` — broadcast `MailReceived` to each To/CC recipient channel; dispatch `SendAdminMailTelegramAlert` when a producer sends to an admin whose `telegram_user_id` is set; dispatch `SendProducerMailTelegramAlert` and queue `NewMailMessage` when an admin sends to a producer (Telegram only if `telegram_id` set, email if `email` set); same-type sends dispatch nothing.
  - `MailReceived implements ShouldBroadcast` — `broadcastOn(): array` of `PrivateChannel('mail.{recipient_type}.{recipient_id}')` (to/cc only); `broadcastWith(): array` = `thread_id, mail_id, sender_type, sender_id, sender_name, subject, snippet (160 chars of body_text), has_attachments, sent_at`.
  - `ComposeController`: `recipients(Request $request)` (searches active admins and producers by `full_name`/`user_name`, returns `{type,id,name}` list capped at 20), `store(SendMailRequest)`, `reply(MailThread, ReplyMailRequest)`, `draftStore(DraftMailRequest)`, `draftUpdate(Mail, DraftMailRequest)`.
  - `routes/channels.php`: `Broadcast::channel('mail.{type}.{id}', ...)` authorizing admins on `mail.admin.{adminId}` and producers on `mail.producer.{producerId}` with `['guards' => ['admin','producer']]` (same pattern as the existing `conversation.{id}` registration).

- [ ] **Step 1: Write the failing tests**

`MailSendTest` asserts: an admin can send to a producer (`to` with type/id) and the thread, mail, recipient, and state rows are created with the sender `folder=sent` and recipient `folder=inbox, unread=1`; a producer can send to an admin; `priority`/`read_receipt` persist; `test_rich_text_body_is_purified_before_storage` posts `<script>alert(1)</script><p>Hi</p>` and asserts stored `body_html` has no script and `body_text` equals `Hi`; `test_send_succeeds_when_broadcast_fails` uses `Broadcast::shouldReceive('event')->andThrow(new BroadcastException('down'))` and asserts the POST still succeeds with the mail persisted; `test_send_rejects_unknown_recipient` asserts validation errors for a missing recipient id.

`MailRecipientSearchTest` asserts the search returns admins and producers for an admin viewer and for a producer viewer (Option A, no same-type restriction), case-insensitive, capped at 20.

`MailDraftTest` asserts: `draftStore` creates a draft mail with `status=draft` and a `folder=draft` state row for the sender; `draftUpdate` updates the same mail instead of creating a new one; sending a draft flips it to `status=sent` and moves the sender state to `folder=sent`.

`MailNotificationTest` asserts: producer→admin dispatch of `SendAdminMailTelegramAlert` only when the admin chat id is set; admin→producer dispatch of `SendProducerMailTelegramAlert` (only with `telegram_id`) and `Mail::assertQueued(NewMailMessage::class)` (only with producer email); same-type sends dispatch neither; `MailReceived::broadcastOn()` names are `private-mail.admin.1` etc. and the payload keys match the Interface.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailSendTest.php tests/Feature/MailRecipientSearchTest.php tests/Feature/MailDraftTest.php tests/Feature/MailNotificationTest.php`
Expected: FAIL (classes/routes missing).

- [ ] **Step 3: Implement requests, composer, event, jobs, mailable, and controller**

Implement the three Form Requests with the exact rules above. `MailComposer` uses `HtmlSanitizer` and `MailStateService`-style state creation; replies set `subject` to the original subject (no prefix duplication) and reuse `thread_id`; reply-all adds all previous to/cc recipients except the sender; forward sets subject `Fwd: {subject}` and copies attachment rows. `MailNotificationService::notify()` uses `MailReceived` broadcast wrapped in the same catch-and-log pattern as the old `MessageBroadcastService` (log `mail_broadcast_failed` without secrets) and dispatches jobs per the Interface. Jobs reuse `TelegramChannel::send()` with the same text shape as the legacy alerts (sender name/id/email, subject, snippet, attachment summary, signed deep link to `admin.mail.thread`/`producer.mail.thread`). `NewMailMessage` is a queued Mailable using `resources/views/mail/new-mail.blade.php`. Create `ComposeController` with constructor-injected `MailComposer`/`MailNotificationService`.

- [ ] **Step 4: Add routes and channel auth**

Add `admin.mail.compose.store|threads.reply|drafts.store|drafts.update|recipients.search` and the same under `producer.mail.*` to `routes/admin.php` and `routes/producer.php`. Add the `mail.{type}.{id}` channel registration to `routes/channels.php`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailSendTest.php tests/Feature/MailRecipientSearchTest.php tests/Feature/MailDraftTest.php tests/Feature/MailNotificationTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Mail/ComposeController.php app/Http/Requests/SendMailRequest.php app/Http/Requests/ReplyMailRequest.php app/Http/Requests/DraftMailRequest.php app/Services/MailComposer.php app/Services/MailNotificationService.php app/Events/MailReceived.php app/Jobs/SendAdminMailTelegramAlert.php app/Jobs/SendProducerMailTelegramAlert.php app/Mail/NewMailMessage.php resources/views/mail/new-mail.blade.php routes/admin.php routes/producer.php routes/channels.php tests/Feature/MailSendTest.php tests/Feature/MailRecipientSearchTest.php tests/Feature/MailDraftTest.php tests/Feature/MailNotificationTest.php
git commit -m "feat(mail): add compose, send, reply, drafts, recipients search and notifications"
```

---

### Task 4: Attachments, previews, ZIP download, and purge commands

**Files:**
- Create: `app/Http/Controllers/Mail/AttachmentController.php`
- Create: `app/Http/Requests/StoreMailAttachmentRequest.php`
- Create: `app/Jobs/BuildThreadZip.php`
- Create: `app/Console/Commands/PurgeTrashedMail.php`, `app/Console/Commands/PurgeOrphanMailAssets.php`
- Modify: `routes/admin.php`, `routes/producer.php`, `app/Console/Kernel.php`
- Test: `tests/Feature/MailAttachmentTest.php`, `tests/Feature/MailZipTest.php`, `tests/Feature/MailPurgeTest.php`

**Interfaces:**
- Consumes: Task 1 models, Task 2 policies, Task 3 send flow.
- Produces:
  - `StoreMailAttachmentRequest`: `files` required array max 10, `files.*` `file|mimes:jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg,pdf,docx,xlsx,zip|max:20480` plus the magic-byte signature check pattern from the legacy `StoreMessageRequest` (extended with `pdf` `%PDF`, `zip` `PK\x03\x04`).
  - `AttachmentController::store(StoreMailAttachmentRequest)` — stores each file under `private/mail_attachments` with a UUID name, creates pending `MailAttachment` rows (`mail_id` null) owned by the current user, returns `{status:200, attachments:[{id, original_name, mime, size}]}`.
  - `AttachmentController::download(MailAttachment $attachment)` — signed + policy-guarded (`view` on the attachment's mail thread), streams via `Storage::disk('local')->download(...)`.
  - `AttachmentController::zipStatus(MailThread $thread, string $token)` and `downloadZip(MailThread $thread, string $token)` — token from `BuildThreadZip::tokenFor(MailThread): string`; the job writes `storage/app/private/mail_zips/{threadId}/{token}.zip` and `zipStatus` returns `{ready:bool, url?:string}` with a signed URL; `downloadZip` streams the zip (signed + authorized).
  - Commands: `mail:purge-trash` — delete state rows where `folder=trash` and `trashed_at < now()-30 days`; afterwards hard-delete any mail with zero remaining state rows (delete its attachments and recipient rows, then empty threads). `mail:purge-orphans` — delete pending attachments (`mail_id` null, older than 24h) and `mail_zips` files older than 24h. Both registered in `App\Console\Kernel` to run daily.

- [ ] **Step 1: Write the failing tests**

`MailAttachmentTest` asserts: `store` accepts a real PNG (via `UploadedFile::fake()->image`) and returns attachment ids; a disguised `.png` with non-PNG bytes is rejected (`files.0`); `test_foreign_user_cannot_download_attachment` asserts a producer who is not a recipient gets 403 on the signed download route for an admin's attachment, and an unsigned URL is rejected.

`MailZipTest` asserts: `BuildThreadZip::tokenFor` is deterministic per thread; with the queue faked, requesting the zip dispatches the job and `zipStatus` returns `ready=false`; after the job runs against a real temp zip (write one file), `zipStatus` returns `ready=true` with a signed URL; a foreign user cannot download the zip.

`MailPurgeTest` asserts: a trashed state older than 30 days is deleted by the command while a fresh one stays; `test_purge_deletes_only_trashed_states_and_keeps_shared_mails` — one user's trashed state is removed but the other user's inbox state keeps the mail row alive; a mail whose last state is purged is hard-deleted together with its attachments and its emptied thread.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailAttachmentTest.php tests/Feature/MailZipTest.php tests/Feature/MailPurgeTest.php`
Expected: FAIL (classes/routes/commands missing).

- [ ] **Step 3: Implement request, controller, job, and commands**

Implement `StoreMailAttachmentRequest` with the signature map from Interfaces (reuse the legacy pattern in a shared trait or copy it). Implement `AttachmentController` with constructor-injected `Zip` path helpers; the zip endpoints use `signed` middleware in the route definitions and call `$this->authorize('view', $thread)`. `BuildThreadZip` collects the thread's attachments, builds the zip with PHP `ZipArchive`, stores it at the private path, and is `ShouldQueue`. Implement the two commands and register them daily in `App\Console\Kernel::schedule()`.

- [ ] **Step 4: Add routes**

In `routes/admin.php` and `routes/producer.php` add `mail/attachments` POST, `mail/attachments/{attachment}/download` GET `->middleware('signed')`, `mail/threads/{thread}/zip/{token}` GET and `.../zip-status` GET (both signed). Put the attachment routes before `mail/threads/{thread}` so they are not shadowed.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailAttachmentTest.php tests/Feature/MailZipTest.php tests/Feature/MailPurgeTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Mail/AttachmentController.php app/Http/Requests/StoreMailAttachmentRequest.php app/Jobs/BuildThreadZip.php app/Console/Commands/PurgeTrashedMail.php app/Console/Commands/PurgeOrphanMailAssets.php app/Console/Kernel.php routes/admin.php routes/producer.php tests/Feature/MailAttachmentTest.php tests/Feature/MailZipTest.php tests/Feature/MailPurgeTest.php
git commit -m "feat(mail): add attachments, ZIP download and purge commands"
```

---

### Task 5: Real-time engine, typing indicator, and WhatsApp removal

**Files:**
- Create: `app/Events/MailTyping.php`, `app/Http/Controllers/Mail/RealtimeController.php`
- Modify: `routes/admin.php`, `routes/producer.php`, `routes/channels.php`, `app/Services/OtpGatewayService.php`, `config/otp.php`, `resources/lang/en/label.php`, `resources/lang/ar/label.php`
- Test: `tests/Feature/MailTypingTest.php`, plus updates to `tests/Feature/MessagingSettingsTest.php` and `tests/Feature/MessagingOtpAuthTest.php`

**Interfaces:**
- Consumes: Task 1 resolver, Task 2 policy, Task 3 `MailReceived`.
- Produces:
  - `MailTyping implements ShouldBroadcast` — `PrivateChannel('mail-thread.{thread_id}')`, `broadcastWith(): array` = `thread_id, user_type, user_id, user_name`.
  - `RealtimeController::typing(MailThread $thread)` — `$this->authorize('view', $thread)` then broadcasts `MailTyping` for the resolved `MailUser`.
  - `routes/channels.php`: `Broadcast::channel('mail-thread.{threadId}', ...)` authorized for thread participants (sender or To/CC/BCC), guards `['admin','producer']`.
  - `OtpGatewayService`: remove `whatsapp` from `enabledChannels()`, `defaultChannel()` fallback becomes `telegram`, and `sendWhatsApp()` is deleted; `config('otp.default_channel')` default becomes `telegram`; WhatsApp label keys removed from EN/AR.

- [ ] **Step 1: Write the failing tests**

`MailTypingTest` asserts: `typing` by a thread participant returns 200 and broadcasts `MailTyping` on `private-mail-thread.{id}` (assert with `Broadcast::shouldReceive` or a null broadcaster swap); a non-participant gets 403; `MailTyping::broadcastOn()->name === 'private-mail-thread.1'`.

Update `MessagingSettingsTest`/`MessagingOtpAuthTest`: assert `OtpGatewayService::enabledChannels()` no longer contains `whatsapp` even when `whatsapp_enabled=1`; `defaultChannel()` with `default_otp_channel=whatsapp` returns `telegram`; the OTP public config advertises only telegram/email.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailTypingTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessagingOtpAuthTest.php`
Expected: FAIL (typing classes missing; whatsapp still present).

- [ ] **Step 3: Implement event, controller, and channel auth**

Create `MailTyping`, `RealtimeController`, and the `mail-thread.{threadId}` channel registration; add `admin.mail.threads.typing`/`producer.mail.threads.typing` POST routes.

- [ ] **Step 4: Remove WhatsApp from OTP**

Edit `OtpGatewayService` (remove whatsapp branches), `config/otp.php` (default `telegram`), and delete the `whatsapp_otp`/`otp_channel_whatsapp`/`otp_channel_user_choice`/`default_otp_channel` keys from both label files. Do not touch the `#otp` Blade (already Telegram-only).

- [ ] **Step 5: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailTypingTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessagingOtpAuthTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Events/MailTyping.php app/Http/Controllers/Mail/RealtimeController.php routes/admin.php routes/producer.php routes/channels.php app/Services/OtpGatewayService.php config/otp.php resources/lang/en/label.php resources/lang/ar/label.php tests/Feature/MailTypingTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessagingOtpAuthTest.php
git commit -m "feat(mail): add typing realtime and remove WhatsApp from OTP"
```

---

### Task 6: Vue 3 three-pane mail client (jQuery + Vue hybrid)

**Files:**
- Create: `public/assets/js/mail-app.js`, `public/assets/css/mail.css`
- Create: `resources/views/partials/mail/app.blade.php`
- Create: `resources/views/admin/mail/index.blade.php`, `resources/views/producer/mail/index.blade.php`
- Modify: `resources/views/admin/layout/page-app.blade.php`, `resources/views/producer/layout/page-app.blade.php` (only if needed for a portal badge poller; the mail partial loads Vue/Quill itself)
- Test: `tests/Feature/MailViewTest.php`

**Interfaces:**
- Consumes: all routes from Tasks 2–5 and `window.Echo` from the layouts.
- Produces:
  - `public/assets/js/mail-app.js` registers `window.MailApp` with components `mail-sidebar`, `mail-thread-list`, `mail-thread-view`, `mail-compose`, `mail-attachment-previewer`; a reactive store `{folders, labels, threads, page, hasMore, activeThread, selection, filters, compose:{open,minimized,draftId}, mute}`.
  - The shared partial `resources/views/partials/mail/app.blade.php` renders `<div id="mail-app">` plus `<template id="tpl-mail-*">` blocks for each component, `<script src>` for Vue 3 CDN and Quill 2 CDN (before `mail-app.js`), and a JSON bootstrap with `window.MailConfig = {portal, endpoints:{folders, threads, compose, reply, drafts, recipients, bulk, labels, attachments, zip, typing}, locale, dir}`.
  - `mail-app.js` requirements: `echoConnected()` + 10s polling fallback (`unreadCount` + open thread refresh), XHR upload progress for attachments, `message.mp3` playback with a `mute` toggle persisted to `mail/settings.update`, Web Notifications API with toastr fallback, keyboard shortcuts `C`/`R`/`/`/`Esc`, fileinput initialized inside the ComposeModal `onMounted` hook via `$('#compose-file-input').fileinput({title, multipleText, showMultipleNames})`, and the compose window loads the caller's signature from `GET mail/settings` and appends it above the reply.
  - Admin/producer mail pages extend their portal layout and `@include('partials.mail.app')`.

- [ ] **Step 1: Write the failing tests**

`MailViewTest` asserts, by rendering both mail pages and reading `public/assets/js/mail-app.js`/`public/assets/css/mail.css`: the partial contains `id="mail-app"`, all five `tpl-mail-*` template ids, the Vue and Quill CDN script tags, `fileinput(` inside a component `onMounted`, `message.mp3`, `mail/settings`, `Notification`, the key codes for `C`/`R`/`/`/`Esc`, skeleton classes (`mail-skeleton`), ARIA roles (`tree`, `list`, `dialog`), and `dir` bound from `MailConfig.dir`; `mail.css` uses `margin-inline` or `padding-inline`; the admin page renders under the admin layout and the producer page under the producer layout.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailViewTest.php`
Expected: FAIL (files/partials missing).

- [ ] **Step 3: Implement the partial, pages, CSS, and JS**

Build the partial with the template blocks (each `<template>` contains the component markup using `--mm-*` tokens and `mail-*` classes), then `public/assets/js/mail-app.js` implementing the store, components, polling/Echo listeners, compose autosave (5s debounce to `drafts.update`), Quill init on compose open, attachment upload with progress, previews (lightbox/inline media), ZIP button with status polling, sound + notifications + shortcuts, and fileinput wrapping. `public/assets/css/mail.css` implements the three-pane layout, skeleton shimmer, empty states, floating compose window, and responsive breakpoints using logical properties.

- [ ] **Step 4: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailViewTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add public/assets/js/mail-app.js public/assets/css/mail.css resources/views/partials/mail/app.blade.php resources/views/admin/mail/index.blade.php resources/views/producer/mail/index.blade.php resources/views/admin/layout/page-app.blade.php resources/views/producer/layout/page-app.blade.php tests/Feature/MailViewTest.php
git commit -m "feat(mail): add Vue three-pane webmail client"
```

---

### Task 7: RTL/bilingual, theme, a11y polish, and sidebar menus

**Files:**
- Modify: `public/assets/css/mail.css`, `resources/views/partials/mail/app.blade.php`, `resources/views/admin/layout/sidebar.blade.php`, `resources/views/producer/layout/sidebar.blade.php`, `resources/lang/en/label.php`, `resources/lang/ar/label.php`
- Test: `tests/Feature/MailPolishTest.php`

**Interfaces:**
- Consumes: Task 6 partial; `label.php` keys.
- Produces:
  - Admin sidebar: replace the "Messages & Ticketing" partition with an **Internal Mail** entry inside the existing **Engagement** partition (`route('admin.mail.index')`, active when `request()->routeIs('admin.mail*')`).
  - Producer sidebar: top inbox item points to `route('producer.mail.index')` with the unread badge (`data-message-unread`-style span fed by `producer.mail.unreadCount`).
  - New EN/AR label keys: `internal_mail`, `mail`, `compose`, `inbox`, `sent`, `drafts`, `archive`, `spam`, `trash`, `starred`, `important`, `snoozed`, `empty_inbox`, `empty_search`, `download_all`, `reply`, `reply_all`, `forward`, `to`, `cc`, `bcc`, `subject`, `priority_high`, `priority_normal`, `priority_low`, `read_receipt`, `mute`, `unmute`, `search_mail_placeholder`, `seen_at`.
  - `mail.css` logical properties and dark/light via `--mm-*`; the partial sets `dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}"` on `#mail-app`.

- [ ] **Step 1: Write the failing tests**

`MailPolishTest` asserts: both sidebars contain the new route (`admin.mail.index` under the `engagement` partition; `producer.mail.index` for the producer); rendering the mail page with locale `ar` yields `dir="rtl"` on `#mail-app` and `dir="ltr"` with locale `en`; every key in the Produces list exists in both `resources/lang/en/label.php` and `resources/lang/ar/label.php`; `mail.css` contains `margin-inline` and `padding-inline`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailPolishTest.php`
Expected: FAIL (menus/keys/dir missing).

- [ ] **Step 3: Implement menus, labels, dir, and CSS polish**

Update both sidebars per Interfaces, add the label keys to EN/AR, add the `dir` binding and ARIA labels to the partial, and finalize the RTL/theme polish in `mail.css` (skeleton shimmer, empty states, 44px tap targets).

- [ ] **Step 4: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailPolishTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add public/assets/css/mail.css resources/views/partials/mail/app.blade.php resources/views/admin/layout/sidebar.blade.php resources/views/producer/layout/sidebar.blade.php resources/lang/en/label.php resources/lang/ar/label.php tests/Feature/MailPolishTest.php
git commit -m "feat(mail): RTL bilingual polish and sidebar menus"
```

---

### Task 8: Legacy migration, legacy removal, scheduler wiring, and verification

**Files:**
- Create: `database/migrations/2026_12_04_200002_migrate_legacy_messages_to_mail.php`, `database/migrations/2026_12_04_200003_drop_legacy_messaging_tables.php`
- Create: `tests/Feature/MailMigrationTest.php`
- Delete: `resources/views/admin/message/`, `resources/views/producer/message/`, `app/Http/Controllers/Admin/MessageController.php`, `app/Http/Controllers/Producer/MessageController.php`, `app/Models/Conversation.php`, `app/Models/Message.php`, `app/Models/MessageAttachment.php`, `app/Policies/ConversationPolicy.php`, `app/Policies/MessagePolicy.php`, `app/Http/Requests/StoreMessageRequest.php`, `app/Http/Requests/StoreConversationRequest.php`, `app/Events/MessageSent.php`, `app/Events/MessageRead.php`, `app/Services/MessageNotificationService.php`, `app/Services/MessageBroadcastService.php`, `app/Jobs/SendAdminTelegramAlert.php`, `app/Jobs/SendProducerTelegramAlert.php`, `public/assets/js/messaging.js`, `public/assets/js/velocity-shim.js`, `public/assets/plugins/chatty/`, `resources/views/mail/producer-message.blade.php`
- Modify: `routes/admin.php`, `routes/producer.php` (remove message routes), `config/permissions.php` (remove `messages` module and `admin.message` map), `tests/Support/CreatesMinimalContentSchema.php` (drop legacy message tables), delete legacy tests `tests/Feature/AdminMessagingTest.php`, `tests/Feature/ProducerMessagingTest.php`, `tests/Feature/MessagingSecurityTest.php`, `tests/Feature/MessagingViewTest.php`, `tests/Feature/MessagingReviewFixesTest.php`, `tests/Feature/MessagingBroadcastFailureTest.php`, `tests/Feature/ProducerMessageCreateTest.php`, `tests/Feature/MessageSchemaTest.php`, `tests/Feature/MessagePolicyTest.php`, `tests/Feature/MessageNotificationTest.php`
- Modify: `docs/messaging-operations.md` → replace with `docs/mail-operations.md`

**Interfaces:**
- Consumes: everything above.
- Produces: legacy tables gone; all legacy message code gone; only the mail system remains; `docs/mail-operations.md` documents Reverb/Telegram/mail setup, the purge commands, and the polling fallback.

- [ ] **Step 1: Write the failing test**

`MailMigrationTest` seeds legacy `tbl_conversation`/`tbl_message`/`tbl_message_attachment` rows, runs the migration's `up()` in-process (like existing migration tests do), and asserts: one `mail_threads` row per legacy conversation, `mails` rows matching legacy messages (sender/body carried over, subject generated from the first message excerpt), `mail_recipients` for the other party, `mail_user_states` (`inbox`/`sent`) matching legacy `is_read`, and attachments remapped into `mail_attachments`; after the drop migration, `Schema::hasTable('tbl_conversation')`/`tbl_message`/`tbl_message_attachment` are false.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MailMigrationTest.php`
Expected: FAIL (migration missing).

- [ ] **Step 3: Implement the migration pair**

`200002` migrates data per Interfaces using the model-independent query builder or the new models; `200003` drops `tbl_message_attachment`, `tbl_message`, `tbl_conversation` (forward-only; `down()` recreates empty tables, documented as irreversible data loss).

- [ ] **Step 4: Delete the legacy system**

Delete the files and views listed above; remove message routes from both route files and the `messages` module/map from `config/permissions.php`; remove the legacy tables from `CreatesMinimalContentSchema`; delete the legacy tests. Keep `TelegramChannel`, `TelegramManager`, `TelegramSettingService`, `TelegramChannelTest`, `MessagingSettingsTest`, `ProducerTelegramIdTest`, and `docs/messaging-operations.md` content until Step 6.

- [ ] **Step 5: Run migrations and the full suite**

Run: `php artisan migrate --force && php artisan migrate:status | grep 2026_12_04` then `php vendor/bin/phpunit --no-coverage`
Expected: both mail migrations and the two legacy migrations recorded; all tests pass (mail tests + all surviving original tests), 0 failures.

- [ ] **Step 6: Write operator docs and commit**

Create `docs/mail-operations.md` (setup, Vue/Quill CDN note, Reverb on 8081, Telegram settings, purge commands, polling fallback, RTL note) and delete `docs/messaging-operations.md`.

```bash
git rm -r resources/views/admin/message resources/views/producer/message app/Http/Controllers/Admin/MessageController.php app/Http/Controllers/Producer/MessageController.php app/Models/Conversation.php app/Models/Message.php app/Models/MessageAttachment.php app/Policies/ConversationPolicy.php app/Policies/MessagePolicy.php app/Http/Requests/StoreMessageRequest.php app/Http/Requests/StoreConversationRequest.php app/Events/MessageSent.php app/Events/MessageRead.php app/Services/MessageNotificationService.php app/Services/MessageBroadcastService.php app/Jobs/SendAdminTelegramAlert.php app/Jobs/SendProducerTelegramAlert.php public/assets/js/messaging.js public/assets/js/velocity-shim.js public/assets/plugins/chatty tests/Feature/AdminMessagingTest.php tests/Feature/ProducerMessagingTest.php tests/Feature/MessagingSecurityTest.php tests/Feature/MessagingViewTest.php tests/Feature/MessagingReviewFixesTest.php tests/Feature/MessagingBroadcastFailureTest.php tests/Feature/ProducerMessageCreateTest.php tests/Feature/MessageSchemaTest.php tests/Feature/MessagePolicyTest.php tests/Feature/MessageNotificationTest.php docs/messaging-operations.md resources/views/mail/producer-message.blade.php
git add database/migrations/2026_12_04_200002_migrate_legacy_messages_to_mail.php database/migrations/2026_12_04_200003_drop_legacy_messaging_tables.php tests/Feature/MailMigrationTest.php docs/mail-operations.md tests/Support/CreatesMinimalContentSchema.php config/permissions.php routes/admin.php routes/producer.php
git commit -m "feat(mail): migrate legacy messages, remove messaging system, and document mail operations"
```

