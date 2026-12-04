# Chatty Messaging UI and Bidirectional Telegram Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild the admin and producer messaging views with the Chatty jQuery thread renderer and multi-file input plugin, add a producer Telegram ID, and deliver Telegram copies of messages in both directions with sound/badge alerts.

**Architecture:** Local static plugins are vendored into `public/assets/plugins/`; a shared `public/assets/js/messaging.js` adapts Chatty into a two-party thread, wires the file-input plugin, Echo listeners, polling fallback, badges, and sound. Backend notification traffic passes through one `TelegramChannel` service used by queued jobs; producer Telegram IDs live on `tbl_producer` and are validated by a FormRequest.

**Tech Stack:** Laravel 10 / PHP 8.5 / MySQL, Blade + jQuery 3, Bootstrap 4, Toastr, DataTables, Laravel Echo + Reverb, PHPUnit 10. Plugins are the two local zips in `jquery/`.

**Spec:** `docs/superpowers/specs/2026-12-04-messaging-ui-and-telegram-design.md`

## Global Constraints

- Blade + jQuery only. No Vue, Alpine, Vite, or Mix.
- Vendor plugin assets locally; no new CDN dependency for the plugins. Echo/Pusher CDN tags already exist in both `page-app.blade.php` layouts and stay.
- Chatty tag strings must be escaped server-side with Blade `e()` before being passed to `Chat.start()`; JS must use `textContent`, never `innerHTML`, for user-controlled text.
- Attachment URLs must come from `MessageAttachment::downloadUrl('admin'|'producer')` (signed), and every conversation route must call the policy before access.
- `telegram_id` is numeric only: `nullable|string|max:20|regex:/^\d{5,15}$/`.
- The profile FormRequest must preserve the existing AJAX contract: a validation failure returns `['status' => 400, 'errors' => array_of_messages]`, and the controller keeps `$request->all()`.
- Telegram message-alert sends must not retry and must not rethrow; OTP sends keep their existing retry behaviour.
- Bot token, chat id, and producer `telegram_id` are never rendered in Blade or returned by an API.
- Commit only files belonging to this plan. The worktree contains many unrelated pre-existing uncommitted files; do not stage them.
- Keep branding `MASHHAD MOVES`, local admin `admin@admin.com` / `admin`, local SMTP, DB `dt_live`.

## Review Focus

- **Message body XSS** — a body containing `<script>alert(1)</script>` must render as text in both threads. Test: `MessagingViewTest::test_message_body_is_escaped_in_thread_view` (Task 4, Task 5).
- **Producer IDOR** — a producer guessing another producer's conversation or attachment id must get 403. Test: `ProducerMessagingTest::test_producer_cannot_read_or_download_another_producers_thread` (Task 6).
- **Disguised executable upload** — a `.php` file renamed `.png` must be rejected by byte signature on both portals. Test: `MessagingSecurityTest::test_upload_with_mismatched_signature_is_rejected_on_both_portals` (Task 6).
- **Encrypted token breaking OTP** — after the token is encrypted at rest, OTP Telegram sends must still hit the Bot API with the decrypted token; message-alert sends must use the same source. Tests: `MessagingSettingsTest::test_otp_telegram_uses_decrypted_token` and `TelegramChannelTest::test_channel_uses_decrypted_token_from_settings` (Task 3).
- **Telegram outage failing a message POST under sync queue** — a throwing Telegram driver must not break message creation. Test: `TelegramChannelTest::test_failed_telegram_send_does_not_rethrow` (Task 3).

---

### Task 1: Vendor plugins, layout assets, and shared messaging JavaScript

**Files:**
- Create: `public/assets/plugins/chatty/chatModule.js`, `public/assets/plugins/chatty/chat-style.css`
- Create: `public/assets/plugins/fileinput/fileinput.min.js`, `public/assets/plugins/fileinput/fileinput.css`
- Create: `public/assets/js/velocity-shim.js`
- Create: `public/assets/js/messaging.js`
- Modify: `resources/views/admin/layout/page-app.blade.php`, `resources/views/producer/layout/page-app.blade.php`
- Test: `tests/Feature/MessagingViewTest.php`

**Interfaces:**
- Consumes: nothing new from this plan.
- Produces:
  - Global `window.MessagingPolling = { start(): void, stop(): void }`.
  - Global `window.MessagingApp = { init(options: { portal: 'admin'|'producer', conversationId: number, channel: string, currentUserId: number }): void, renderThread(): void, send(form: HTMLFormElement): void }`.
  - Views must render: `#message-app` with `data-conversation-id`, `data-channel`, `data-portal`, `data-current-user-id`; `#chat-context` (Chatty target); `#file-previews`; and `window.MessagingSeed` as an array of `{ id, sender_type, body, created_at, is_read, attachments: [{ id, original_name, mime, download_url, preview_type }] }`.
  - `TelegramDriver::sendMessage(string $chatId, string $text, bool $retry = true): bool` is introduced here as the shared signature Task 3 consumes.

- [ ] **Step 1: Write the failing test**

In `tests/Feature/MessagingViewTest.php`, assert: both `page-app.blade.php` layouts contain `assets/plugins/chatty/chatModule.js`, `assets/plugins/chatty/chat-style.css`, `assets/plugins/fileinput/fileinput.min.js`, `assets/plugins/fileinput/fileinput.css`, `assets/js/velocity-shim.js`, and `assets/js/messaging.js`; each layout includes `messaging.js` after the Echo initialisation script. Assert the four vendored plugin files and `public/assets/sound/message.mp3` exist on disk. Assert `messaging.js` contains `MessageSent`, `MessageRead`, `MessagingPolling`, `message.mp3`, and `textContent`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: FAIL on the first missing asset/layout assertion.

- [ ] **Step 3: Extract the plugin assets**

Unzip `jquery/engage-audience-conversational-chatty.zip` and `jquery/Customizable-File-Input-Button.zip` into the exact `public/assets/plugins/` paths above, keeping only the runtime files listed in Files. Do not commit the zip files.

- [ ] **Step 4: Implement `velocity-shim.js` and `messaging.js`**

`velocity-shim.js` defines `$.fn.velocity` supporting the two calls Chatty makes: `velocity('scroll', { container, duration })` and `velocity('fadeIn', { duration, complete })`. The shim must set `opacity: 1` so Chatty's `.chat-response { opacity: 0 }` bubbles become visible.

`messaging.js` implements the `MessagingApp`/`MessagingPolling` globals from Interfaces. Rules:
  - `renderThread()` maps `MessagingSeed` to Chatty tags with `chat-msg` already HTML-escaped server-side; after `Chat.start($('#chat-context'), tags)`, add/remove `.user` / `.robot` on each `.chat-response` so the current portal's own messages align right.
  - The composer is injected into `#ui-control` after `Chat.start()`; override the `#ui-submit` click and Enter key to call `send()` instead of Chatty's `submitInput`.
  - `send()` builds `FormData`, POSTs to the portal's reply/store route read from the form's `action`, then pushes the returned message into `MessagingSeed` and calls `renderThread()`.
  - `$(document).on('change', 'input[data-messaging-files]', ...)` applies `$().fileinput({ showMultipleNames: true, multipleText: '{0} files', ... })` and renders `#file-previews` with `URL.createObjectURL`; revoke URLs on change/clear/send.
  - Echo branch: `Echo.private(channel).listen('.App\\Events\\MessageSent', ...)` and `.MessageRead`; dedupe by message id and call `renderThread()`.
  - Polling branch: `MessagingPolling.start()` runs every 10s, calls the `unreadCount` endpoint and `poll?after_id=lastId`, dedupes, updates badges with `textContent`, then stops when Echo is connected again.
  - Audio: `new Audio('/assets/sound/message.mp3')`; prime on first user click/keydown with `play().then(() => audio.pause())`; play only when unlocked; swallow autoplay rejections.
  - Toast via `toastr` when available. Never use `innerHTML` with user text.

- [ ] **Step 5: Add asset tags to both layouts**

In each `page-app.blade.php`, add the four plugin CSS/JS tags plus `velocity-shim.js` before `chatModule.js`, and `messaging.js` immediately after the Echo initialisation `<script>` and before `@yield('pagescript')`.

- [ ] **Step 6: Update `TelegramDriver` signature**

Change `app/Services/Telegram/Contracts/TelegramDriver.php` to `sendMessage(string $chatId, string $text, bool $retry = true): bool`; update `ApiDriver` and `NullDriver` to match. `ApiDriver` uses the third argument to decide whether to keep `retry(2, 500)`; OTP callers passing no third argument keep today's behaviour.

- [ ] **Step 7: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add public/assets/plugins public/assets/js/velocity-shim.js public/assets/js/messaging.js resources/views/admin/layout/page-app.blade.php resources/views/producer/layout/page-app.blade.php app/Services/Telegram/Contracts/TelegramDriver.php app/Services/Telegram/Drivers/ApiDriver.php app/Services/Telegram/Drivers/NullDriver.php tests/Feature/MessagingViewTest.php
git commit -m "feat(messaging): vendor Chatty/fileinput plugins and shared chat JS"
```

---

### Task 2: Producer Telegram ID profile field

**Files:**
- Create: `database/migrations/2026_12_04_000001_add_telegram_id_to_tbl_producer.php`
- Create: `app/Http/Requests/Producer/UpdateProfileRequest.php`
- Modify: `app/Http/Controllers/Producer/ProfileController.php`, `resources/views/producer/profile/index.blade.php`, `resources/lang/en/label.php`, `resources/lang/ar/label.php`
- Test: `tests/Feature/ProducerTelegramIdTest.php`

**Interfaces:**
- Consumes: `Producer_Data()`, `Producer::updateOrCreate()`.
- Produces:
  - `UpdateProfileRequest::rules(): array` including `telegram_id => nullable|string|max:20|regex:/^\d{5,15}$/`.
  - `UpdateProfileRequest::failedValidation(Validator $validator)` (protected, no return type, matching Laravel's parent) returning JSON `['status' => 400, 'errors' => $validator->errors()->all()]`.
  - Producer model exposes `telegram_id` as a normal attribute (model uses `$guarded = []`).

- [ ] **Step 1: Write the failing test**

`ProducerTelegramIdTest` asserts: an authenticated producer can POST a valid numeric `telegram_id` to `producer.profile.store` and the column is updated; an `@username` returns `status=400` with an `errors` array (not a 422 object); an invalid submission still preserves the existing `status`/`errors` AJAX shape.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/ProducerTelegramIdTest.php`
Expected: FAIL (column/FormRequest missing).

- [ ] **Step 3: Add the migration**

`2026_12_04_000001_add_telegram_id_to_tbl_producer.php` adds nullable `telegram_id` string to `tbl_producer`; `down()` drops it. Run `php artisan migrate --force`.

- [ ] **Step 4: Implement `UpdateProfileRequest`**

Move the existing `user_name`, `full_name`, `type`, `email`, `mobile_number`, `image` rules from `ProfileController::store()` into `rules()`, keeping the `unique:...,id` logic, and add the `telegram_id` rule from Interfaces. Override `failedValidation()` to abort with `response()->json(['status' => 400, 'errors' => $validator->errors()->all()], 400)`.

- [ ] **Step 5: Use the FormRequest**

Change `ProfileController::store(Request $request)` to `store(UpdateProfileRequest $request)` and delete the inline `Validator::make()` block. Keep `$requestData = $request->all()` unchanged so `id`, `old_image`, and `storage_type` still flow into `updateOrCreate()`.

- [ ] **Step 6: Add the Blade input and labels**

Add a `telegram_id` text input with class `dl-input` to `resources/views/producer/profile/index.blade.php` beside `mobile_number`, with a help line explaining numeric chat ID. Add `telegram_id` and `telegram_id_help` keys to EN and AR `label.php`.

- [ ] **Step 7: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/ProducerTelegramIdTest.php`
Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add database/migrations/2026_12_04_000001_add_telegram_id_to_tbl_producer.php app/Http/Requests/Producer/UpdateProfileRequest.php app/Http/Controllers/Producer/ProfileController.php resources/views/producer/profile/index.blade.php resources/lang/en/label.php resources/lang/ar/label.php tests/Feature/ProducerTelegramIdTest.php
git commit -m "feat(producer): add numeric Telegram ID to profile"
```

---

### Task 3: Telegram channel, producer alerts, failure containment, and OTP token compatibility

**Files:**
- Create: `app/Services/Telegram/TelegramChannel.php`
- Create: `app/Jobs/SendProducerTelegramAlert.php`
- Modify: `app/Services/MessageNotificationService.php`, `app/Jobs/SendAdminTelegramAlert.php`, `app/Services/OtpGatewayService.php`
- Test: `tests/Feature/TelegramChannelTest.php`, `tests/Feature/MessagingSettingsTest.php`, `tests/Feature/MessageNotificationTest.php`

**Interfaces:**
- Consumes: `TelegramManager::driver(?string $name = null): TelegramDriver` (Task 1 signature), `TelegramSettingService::token()/apiUrl()/chatId()/botName()`.
- Produces:
  - `TelegramChannel::send(string $chatId, string $text, bool $retry = false): bool`.
  - `SendProducerTelegramAlert implements ShouldQueue`, constructor `(Conversation $conversation, Message $message)`, `handle(TelegramManager $telegram, TelegramSettingService $settings): void`.
  - `MessageNotificationService::notify(Message $message): void` dispatches `SendProducerTelegramAlert` when `sender_type === 'admin'` and the producer's `telegram_id` is non-empty, in addition to the existing email.

- [ ] **Step 1: Write the failing tests**

`TelegramChannelTest` asserts: `send()` forwards chat id and text to the null driver and returns true; a throwing driver is caught, logged, and returns false; `token()` is used from `TelegramSettingService` (encrypted row decrypts) when building the API URL; neither chat id nor token appears in alert text.

`MessagingSettingsTest::test_otp_telegram_uses_decrypted_token` asserts `OtpGatewayService::sendTelegram()` hits the `Http::fake()` Bot URL with the decrypted token in the path after `telegram_token_encrypted=1`.

`MessageNotificationTest` asserts an admin-sent message dispatches `SendProducerTelegramAlert` only when the producer has a `telegram_id`, while the existing `ProducerMessageMail` assertion still holds.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/TelegramChannelTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessageNotificationTest.php`
Expected: FAIL (classes/dispatches missing).

- [ ] **Step 3: Implement `TelegramChannel`**

`send()` resolves `TelegramManager`, calls `driver()->sendMessage($chatId, $text, $retry)`, catches `TelegramException` and any `Throwable`, logs `Log::warning('telegram_alert_failed', [...])` without secrets, and returns `false`. Default `$retry = false`.

- [ ] **Step 4: Add `SendProducerTelegramAlert`**

`handle()` builds text with the producer's name/id/email, message excerpt via `Str::limit(strip_tags($body), 500)`, `Attachments: Yes|No`, and `URL::signedRoute('producer.message.show', ['conversation' => $conversation->id])`. It obtains the chat id from `$conversation->producer->telegram_id` and calls `TelegramChannel::send($chatId, $text)`.

- [ ] **Step 5: Wire dispatch and keep admin alert behaviour**

In `MessageNotificationService::notify()`, after the producer email branch, dispatch `SendProducerTelegramAlert` when `telegram_id` is non-empty. Change `SendAdminTelegramAlert::handle()` to use `TelegramChannel::send()` instead of calling `TelegramManager` directly; keep its existing text fields and signed admin URL.

- [ ] **Step 6: Make OTP token-safe**

Change `OtpGatewayService::sendTelegram()` to read the token and API URL through `TelegramSettingService::token()` and `::apiUrl()` instead of the raw `Setting_Data()` values. Do not change OTP retry behaviour or any WhatsApp delivery code.

- [ ] **Step 7: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/TelegramChannelTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessageNotificationTest.php`
Expected: PASS.

- [ ] **Step 8: Commit**

```bash
git add app/Services/Telegram/TelegramChannel.php app/Jobs/SendProducerTelegramAlert.php app/Services/MessageNotificationService.php app/Jobs/SendAdminTelegramAlert.php app/Services/OtpGatewayService.php tests/Feature/TelegramChannelTest.php tests/Feature/MessagingSettingsTest.php tests/Feature/MessageNotificationTest.php
git commit -m "feat(messaging): add bidirectional Telegram channel alerts"
```

---

### Task 4: Admin Chatty thread views

**Files:**
- Modify: `resources/views/admin/message/index.blade.php`, `resources/views/admin/message/create.blade.php`, `resources/views/admin/message/show.blade.php`
- Test: `tests/Feature/MessagingViewTest.php`

**Interfaces:**
- Consumes: `window.MessagingApp` / `window.MessagingSeed` / `window.MessagingPolling` from Task 1; `MessageAttachment::downloadUrl('admin')`; `StoreMessageRequest`.
- Produces: admin show view renders `#message-app` with `data-portal="admin"` and a seeded message array; composer form `action` is `route('admin.message.reply', $conversation)`.

- [ ] **Step 1: Write the failing test**

`MessagingViewTest::test_admin_thread_view_renders_chatty_composer_and_escaped_body` asserts: admin show contains `id="message-app"`, `data-portal="admin"`, `id="chat-context"`, `id="file-previews"`, `Chat.start`, `fileinput(`, `MessagingApp.init`, and the reply route; a message body `<script>alert(1)</script>` appears escaped as `&lt;script&gt;` and no raw `<script>alert(1)</script>` exists. `MessagingViewTest::test_message_body_is_escaped_in_thread_view` covers the same XSS case for the producer view in Task 5.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: FAIL on admin view assertions.

- [ ] **Step 3: Rebuild `show.blade.php`**

Create the `#message-app` structure from Task 1 Interfaces. Build `window.MessagingSeed` with `@json($messages->map(...))`, escaping each `body` with `e()` and each attachment `original_name` with `e()`, and setting `download_url` to `$attachment->downloadUrl('admin')` plus `preview_type` derived from mime (`image`, `audio`, `video`, `file`). Add the reply form with `action="{{ route('admin.message.reply', $conversation) }}"`, `enctype="multipart/form-data"`, CSRF field, a hidden `body` input mirrored from Chatty's `#response-text`, and `<input type="file" name="files[]" multiple data-messaging-files>`.

- [ ] **Step 4: Rebuild `index.blade.php` and `create.blade.php`**

Index keeps the thread table, adds `data-message-unread` badges and a "New message" link to `admin.message.create`. Create keeps producer selection and body textarea but uses `data-messaging-files` and `fileinput(` so the plugin applies; it still posts to `admin.message.store` and redirects to the show view.

- [ ] **Step 5: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: PASS for the admin assertions.

- [ ] **Step 6: Commit**

```bash
git add resources/views/admin/message/index.blade.php resources/views/admin/message/create.blade.php resources/views/admin/message/show.blade.php tests/Feature/MessagingViewTest.php
git commit -m "feat(messaging): rebuild admin inbox with Chatty thread UI"
```

---

### Task 5: Producer Chatty thread views

**Files:**
- Modify: `resources/views/producer/message/index.blade.php`, `resources/views/producer/message/show.blade.php`
- Test: `tests/Feature/MessagingViewTest.php`

**Interfaces:**
- Consumes: same globals from Task 1; `MessageAttachment::downloadUrl('producer')`.
- Produces: producer show view renders `#message-app` with `data-portal="producer"`; composer `action` is `route('producer.message.store')`; index carries a new-message form posting to the same route.

- [ ] **Step 1: Write the failing test**

`MessagingViewTest::test_producer_thread_view_renders_chatty_composer_and_escaped_body` asserts producer show contains `id="message-app"`, `data-portal="producer"`, `id="chat-context"`, `id="file-previews"`, `Chat.start`, `fileinput(`, `MessagingApp.init`, and `producer.message.store`; `test_message_body_is_escaped_in_thread_view` asserts `<script>alert(1)</script>` is escaped in the producer view.

- [ ] **Step 2: Run test to verify it fails**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: FAIL on producer view assertions.

- [ ] **Step 3: Rebuild producer `show.blade.php`**

Mirror Task 4 Step 3 with `data-portal="producer"`, `downloadUrl('producer')`, and form action `route('producer.message.store')`.

- [ ] **Step 4: Rebuild producer `index.blade.php`**

Keep the thread table, add `data-message-unread` badges and a compact new-message form (`body` + `files[]` with `data-messaging-files`) posting to `producer.message.store`. This is how a producer initiates a thread.

- [ ] **Step 5: Run test to verify it passes**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/views/producer/message/index.blade.php resources/views/producer/message/show.blade.php tests/Feature/MessagingViewTest.php
git commit -m "feat(messaging): rebuild producer inbox with Chatty thread UI"
```

---

### Task 6: Security hardening and integration tests

**Files:**
- Modify: `app/Http/Controllers/Producer/MessageController.php`
- Create: `tests/Feature/MessagingSecurityTest.php`
- Modify: `tests/Feature/ProducerMessagingTest.php`
- Test: `tests/Feature/MessagingSecurityTest.php`, `tests/Feature/ProducerMessagingTest.php`

**Interfaces:**
- Consumes: `StoreMessageRequest` (Task 6 of the original plan, already present), `ConversationPolicy`, `producer.message.*` routes.
- Produces: producer send uses `StoreMessageRequest` instead of inline validation.

- [ ] **Step 1: Write the failing tests**

`MessagingSecurityTest::test_upload_with_mismatched_signature_is_rejected_on_both_portals` posts a `UploadedFile::fake()->create('evil.png', 1, 'application/x-php')` to both `admin.message.reply` and `producer.message.store` and asserts validation errors on `files.0`.

`ProducerMessagingTest::test_producer_cannot_read_or_download_another_producers_thread` creates thread `(admin 1, producer 1)`, authenticates producer 2, and asserts 403 on `producer.message.show`, `markRead`, `poll`, and the signed attachment download route.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingSecurityTest.php tests/Feature/ProducerMessagingTest.php`
Expected: FAIL on the producer signature case.

- [ ] **Step 3: Use `StoreMessageRequest` in the producer controller**

Replace the inline `$request->validate([...])` block in `Producer\MessageController::store()` with a `StoreMessageRequest $request` parameter. Keep the existing conversation creation, UUID attachment storage, notification call, and JSON response unchanged.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingSecurityTest.php tests/Feature/ProducerMessagingTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Producer/MessageController.php tests/Feature/MessagingSecurityTest.php tests/Feature/ProducerMessagingTest.php
git commit -m "test(messaging): pin signature validation and producer IDOR isolation"
```

---

### Task 7: Whole-feature verification and operator docs

**Files:**
- Create: `docs/messaging-operations.md`
- Test: full suite only

**Interfaces:**
- Consumes: everything above plus the original plan's Tasks 1–6 and 8.

- [ ] **Step 1: Run migrations**

Run: `php artisan migrate --force && php artisan migrate:status | grep 2026_12`
Expected: both `2026_12_03_000001` and `2026_12_04_000001` recorded.

- [ ] **Step 2: Run the full suite**

Run: `php vendor/bin/phpunit --no-coverage`
Expected: all tests pass, including the original 128 and every new test from this plan and the original messaging plan.

- [ ] **Step 3: Verify routes**

Run: `php artisan route:list | grep -E 'message|broadcast'`
Expected: admin/producer message routes, unread-count, poll, markRead, attachment download, and `broadcasting/auth` present.

- [ ] **Step 4: Verify no secrets in API output**

Run: `curl -s -H "Api-Token: $API_TOKEN" <base>/public/api/general_setting | grep -E 'telegram_bot_token|telegram_user_id|telegram_id'`
Expected: no matches.

- [ ] **Step 5: Write operator docs**

`docs/messaging-operations.md` documents: install deps, set `REVERB_*` env keys, run `php artisan reverb:start` under Supervisor, set Admin Telegram User ID and Bot Name at `/admin/app-setting#otp`, producers set numeric Telegram ID at their profile, message alerts do not retry and failures are logged, and the 10s polling fallback when Echo is unavailable.

- [ ] **Step 6: Commit**

```bash
git add docs/messaging-operations.md
git commit -m "docs(messaging): document Chatty UI and Telegram operations"
```
