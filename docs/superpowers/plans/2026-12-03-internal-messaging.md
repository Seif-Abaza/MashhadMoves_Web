# Internal Admin ↔ Producer Messaging Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a policy-isolated threaded inbox between admins and producers with Reverb real-time delivery, polling fallback, media attachments, queued producer email, and Telegram admin alerts, plus rework the `#otp` settings tab.

**Architecture:** Four new tables (conversation/message/attachment/settings), Eloquent policies for producer isolation, controllers on both portals calling one `MessageNotificationService` that broadcasts `ShouldBroadcast` events and dispatches a queued Mailable and a queued Telegram job. External Telegram access goes through a Manager-pattern service with a null driver for tests. Blade + jQuery frontend loads Echo from CDN, with a polling fallback.

**Tech Stack:** Laravel 10 / PHP 8.5 / MySQL, laravel/reverb, pusher/pusher-php-server, laravel-echo + pusher-js via CDN, PHPUnit 10, jQuery 3.5.1, Bootstrap 4.

**Spec:** `docs/superpowers/specs/2026-12-03-internal-messaging-design.md`

## Global Constraints

- Guards: `admin`, `producer`, `web`. Admin identity: `Auth()->guard('admin')->id()`; producer identity: `Producer_Data()`.
- Frontend is Blade + jQuery; **no** Vue, Alpine, Vite, or Mix bundle in layouts. Echo/pusher-js via CDN only.
- `QUEUE_CONNECTION` stays `sync`; mailables/jobs still implement `ShouldQueue`.
- One persistent `Conversation` per `(admin_id, producer_id)` pair with a **hard unique index**; `status=0` = archived, any reply reopens it.
- Seed `messages` `can_view`/`can_create`/`can_edit` for every active custom admin role; system/legacy admins already bypass `CheckPermission`.
- Remove WhatsApp **settings UI and validation only**; keep `OtpGatewayService` WhatsApp delivery code and all existing OTP tests green.
- `telegram_bot_token` encrypted at rest with `Crypt`; never rendered in plain text and never in any API response. `OtpGatewayService` must read it through `TelegramSettingService` (legacy plain + new encrypted).
- Attachments: validate MIME via `finfo` + signature, store under `storage/app/private/message-attachments/` with UUID names, serve only via signed policy-guarded routes.
- All existing tests (128 tests / 840 assertions) must stay green. Use `Tests\Support\CreatesMinimalContentSchema` for scratch tables.
- Branding stays `MASHHAD MOVES`; local admin `admin@admin.com` / `admin`, SMTP local, DB `dt_live`.

## Review Focus

- **Message body XSS** — a body containing `<script>` must render as text, never execute. Test: `InternalMessagingTest::test_message_body_is_escaped_in_thread_view`.
- **Producer IDOR** — a producer guessing another producer's conversation or attachment ID must get 403/404. Test: `InternalMessagingTest::test_producer_cannot_read_or_download_another_producers_thread`.
- **Disguised executable upload** — a `.php` file renamed `.png` must be rejected by signature check, not accepted by extension/MIME header. Test: `InternalMessagingTest::test_upload_with_mismatched_signature_is_rejected`.
- **Encrypted token breaking phone OTP** — after `saveMessaging()` encrypts the token, `OtpGatewayService::sendTelegram()` must still send a valid Bot API request. Test: `MessagingSettingsTest::test_otp_telegram_uses_decrypted_token`.
- **Unauthorized channel subscription** — a producer must not be authorized on another producer's private conversation channel. Test: `InternalMessagingTest::test_broadcast_channel_authorization_scopes_producers`.

---

### Task 1: Broadcasting transport (Reverb)

**Files:**
- Modify: `composer.json`, `config/broadcasting.php`, `config/app.php:177`, `routes/channels.php`, `.env.example`
- Create: `config/reverb.php` (published by package; confirm values)
- Test: `tests/Feature/BroadcastConfigTest.php`

**Interfaces:**
- Consumes: nothing new.
- Produces: `BROADCAST_DRIVER=reverb`, Echo client config keys `MIX_REVERB_APP_KEY`, `MIX_REVERB_HOST`, `MIX_REVERB_PORT`, `MIX_REVERB_SCHEME`; channel name pattern `private-conversation.{conversationId}` authorized in `routes/channels.php`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/BroadcastConfigTest.php` asserts `config('broadcasting.default') === 'reverb'`, that `config('broadcasting.connections.reverb')` exists, that `Broadcast::routes()` is registered (route `broadcasting/auth`), that `.env.example` contains `REVERB_APP_ID` and `MIX_REVERB_APP_KEY`, and — the Review Focus IDOR-on-channel case — that a producer authenticated as producer id 2 gets 403 from `POST /broadcasting/auth` for `channel_name=private-conversation.1` (a thread owned by producer 1), while producer 1 gets 200.

- [ ] **Step 2: Run it to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/BroadcastConfigTest.php`
Expected: FAIL on the first assertion.

- [ ] **Step 3: Install and configure**

`composer require laravel/reverb pusher/pusher-php-server`. Uncomment `App\Providers\BroadcastServiceProvider::class` in `config/app.php`. Add a `reverb` connection to `config/broadcasting.php` using `REVERB_APP_ID/KEY/SECRET/HOST/PORT/SCHEME`. Set `BROADCAST_DRIVER=reverb`, `QUEUE_CONNECTION=sync` (unchanged) and add placeholder Reverb keys (no real secrets) to `.env.example`. Register channel authorization in `routes/channels.php` for `private-conversation.{id}` using `Conversation::find(id)`, allowing admins unconditionally and producers only when `producer_id === $user->id`.

- [ ] **Step 4: Run the test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/BroadcastConfigTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS; full suite still 128+ tests green.

- [ ] **Step 5: Commit**

`git add composer.json composer.lock config/broadcasting.php config/app.php routes/channels.php .env.example tests/Feature/BroadcastConfigTest.php && git commit -m "feat(messaging): configure Reverb broadcasting and channel auth"`

---

### Task 2: Message schema and models

**Files:**
- Create: `database/migrations/2026_12_03_000001_create_messages_tables.php`, `app/Models/Conversation.php`, `app/Models/Message.php`, `app/Models/MessageAttachment.php`
- Modify: `tests/Support/CreatesMinimalContentSchema.php`
- Test: `tests/Feature/MessageSchemaTest.php`

**Interfaces:**
- Consumes: nothing new.
- Produces:
  - `Conversation` — `$table='tbl_conversation'`; casts `admin_id`/`producer_id`/`status` int, `last_message_at` datetime; relations `messages(): HasMany`, `admin(): BelongsTo`, `producer(): BelongsTo`, `attachments(): HasManyThrough`; scopes `forProducer(int $id)`, `forAdmin(int $id)`.
  - `Message` — casts `is_read` bool, `read_at` datetime; relations `conversation(): BelongsTo`, `attachments(): HasMany`.
  - `MessageAttachment` — casts `size` int; relation `message(): BelongsTo`; `downloadUrl(string $portal = 'admin'): string` builds `{admin|producer}.message.attachment.download` signed URL.
  - Table names: `tbl_conversation`, `tbl_message`, `tbl_message_attachment`.

- [ ] **Step 1: Write the failing test**

`MessageSchemaTest` asserts: tables exist with expected columns; inserting a duplicate `(admin_id=1, producer_id=2)` throws a unique constraint violation; `Conversation::create(...)->messages()->create([...])` creates a related message; `MessageAttachment::downloadUrl('admin')` and `downloadUrl('producer')` each return a URL containing `/attachment/` and `signature=` with the correct route prefix.

- [ ] **Step 2: Run it to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessageSchemaTest.php`
Expected: FAIL (classes/tables missing).

- [ ] **Step 3: Implement migration and models**

Migration creates the three tables per spec, with `unique(['admin_id','producer_id'])` on `tbl_conversation`, index `(conversation_id,id)` on messages, and FK-ish indexes on attachments. Add the three tables to `CreatesMinimalContentSchema` so tests can use them. Models follow the casts/relations in Interfaces; `downloadUrl()` uses `URL::signedRoute('admin.message.attachment.download', ['attachment' => $this->id])`.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessageSchemaTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS, 129+ tests green.

- [ ] **Step 5: Commit**

`git add database/migrations/2026_12_03_000001_create_messages_tables.php app/Models/Conversation.php app/Models/Message.php app/Models/MessageAttachment.php tests/Support/CreatesMinimalContentSchema.php tests/Feature/MessageSchemaTest.php && git commit -m "feat(messaging): add conversation, message and attachment schema"`

---

### Task 3: Authorization policies

**Files:**
- Create: `app/Policies/ConversationPolicy.php`, `app/Policies/MessagePolicy.php`, `tests/Feature/MessagePolicyTest.php`
- Modify: `app/Providers/AuthServiceProvider.php`

**Interfaces:**
- Consumes: `Conversation`, `Message` from Task 2.
- Produces: `ConversationPolicy::view/admin|producer`, `ConversationPolicy::reply`; `MessagePolicy::view`; registered in `AuthServiceProvider::$policies`. Controllers will call `$this->authorize('view', $conversation)`.

- [ ] **Step 1: Write the failing tests**

`MessagePolicyTest` asserts: admin guard `can('view', $conversation)` is true; producer whose id matches `can('view')` and `can('reply')` true; producer with different id `can('view')` false; `Gate::forUser($producer)->denies('view', $foreignConversation)`.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagePolicyTest.php`
Expected: FAIL (policy not registered).

- [ ] **Step 3: Implement policies**

Policy methods accept `(Admin|Producer $user, Conversation $conversation)`, return true for `Admin`, and for `Producer` compare `$conversation->producer_id === $user->id`. Register both models in `AuthServiceProvider::$policies`.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagePolicyTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add app/Policies app/Providers/AuthServiceProvider.php tests/Feature/MessagePolicyTest.php && git commit -m "feat(messaging): add conversation and message authorization policies"`

---

### Task 4: Telegram service layer

**Files:**
- Create: `config/telegram.php`, `app/Services/Telegram/Contracts/TelegramDriver.php`, `app/Services/Telegram/TelegramManager.php`, `app/Services/Telegram/Drivers/ApiDriver.php`, `app/Services/Telegram/Drivers/NullDriver.php`, `app/Services/Telegram/TelegramSettingService.php`, `app/Services/Telegram/Exceptions/TelegramException.php`, `tests/Feature/TelegramServiceTest.php`
- Modify: `config/app.php` (provider alias if used) — only if manual registration chosen.

**Interfaces:**
- Consumes: `Setting_Data($key)` helper, `Crypt` facade, `Http` facade.
- Produces:
  - `TelegramManager::driver(?string $name = null): TelegramDriver` with drivers `api` and `null`; default from `config('telegram.default')` (`api` unless `TELEGRAM_DRIVER=null`).
  - `TelegramDriver::sendMessage(string $chatId, string $text): bool`.
  - `TelegramSettingService::token(): string`, `::apiUrl(): string`, `::chatId(): string`, `::botName(): string`, `::maskedToken(): string` — decrypts when `telegram_token_encrypted=1`, falls back to raw legacy value.
  - Config keys `telegram.default`, `telegram.api_url_key`, `telegram.token_key`, `telegram.chat_id_key`, `telegram.bot_name_key` (key names only — no secrets).

- [ ] **Step 1: Write the failing tests**

`TelegramServiceTest` asserts: `TelegramSettingService::token()` returns plain input for legacy rows and decrypted input for encrypted rows; `maskedToken()` never contains the raw token; `TelegramManager::driver('null')->sendMessage(...)` returns true with no HTTP; `ApiDriver` posts to the configured URL with `Http::fake()` and returns true on 200, throws `TelegramException` on 500.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/TelegramServiceTest.php`
Expected: FAIL (classes missing).

- [ ] **Step 3: Implement service classes**

Manager extends `Illuminate\Support\Manager` with `getDefaultDriver()`, `createApiDriver()`, `createNullDriver()`. `ApiDriver` uses `Http::timeout(10)->retry(2, 500)` and `throw()`, and HTML-escapes via `e($text)`. `TelegramSettingService` reads `Setting_Data()` for `telegram_bot_token`, `telegram_api_url`, `telegram_user_id`, `telegram_bot_name` plus the `telegram_token_encrypted` flag.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/TelegramServiceTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add config/telegram.php app/Services/Telegram tests/Feature/TelegramServiceTest.php && git commit -m "feat(messaging): add Telegram manager service with null driver"`

---

### Task 5: Broadcast events and notification orchestration

**Files:**
- Create: `app/Events/MessageSent.php`, `app/Events/MessageRead.php`, `app/Mail/ProducerMessageMail.php`, `app/Jobs/SendAdminTelegramAlert.php`, `app/Services/MessageNotificationService.php`, `resources/views/mail/producer-message.blade.php`, `tests/Feature/MessageNotificationTest.php`

**Interfaces:**
- Consumes: `Message`, `Conversation`, `TelegramManager` (Task 4), `Notification` (legacy push) optional.
- Produces:
  - `MessageSent implements ShouldBroadcast` — constructor `(Message $message)`; `broadcastOn(): PrivateChannel` returning `private-conversation.{$message->conversation_id}`; `broadcastWith(): array` = `message_id`, `conversation_id`, `sender_type`, `sender_name`, `body_excerpt`, `attachment_count`, `created_at`.
  - `MessageRead implements ShouldBroadcast` — constructor `(Message $message, string $readerType)`; same channel; payload `message_id`, `read_at`, `reader_type`.
  - `ProducerMessageMail implements ShouldQueue` — constructor `(Conversation $conversation, Message $message)`; `build()` uses `resources/views/mail/producer-message.blade.php`, subject from `App_Name()`.
  - `SendAdminTelegramAlert implements ShouldQueue` — constructor `(Conversation $conversation, Message $message)`; `handle(TelegramManager $telegram, TelegramSettingService $settings)`.
  - `MessageNotificationService::notify(Message $message): void` — broadcasts `MessageSent`, and when sender is `admin` queues the producer email, when sender is `producer` dispatches the Telegram job. Skips email if producer has no email; skips Telegram if no chat id configured.

- [ ] **Step 1: Write the failing tests**

`MessageNotificationTest` asserts: `MessageSent::broadcastOn()->name === 'private-conversation.1'`; `broadcastWith()` has exactly the keys listed above and no `email`/`token`; admin-sent message queues `ProducerMessageMail` (`Mail::fake()` + `Mail::assertQueued()`); producer-sent message dispatches `SendAdminTelegramAlert` (`Bus::fake()` + `Bus::assertDispatched()`); no email queued when producer email empty; no Telegram job when chat id empty.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessageNotificationTest.php`
Expected: FAIL (classes missing).

- [ ] **Step 3: Implement events, mailable, job and service**

Events implement `ShouldBroadcast` (add `Illuminate\Broadcasting\PrivateChannel`, `InteractsWithSockets`, `SerializesModels`). Mailable uses `Queueable`, `SerializesModels`, `ShouldQueue`. Job uses `Dispatchable`, `InteractsWithQueue`, `Queueable`, `SerializesModels`, `ShouldQueue`. Service is final, constructor-injects nothing that needs runtime state, and uses facades `Mail`/`Bus` to mirror existing app style. Telegram alert text includes producer name/id/email/company, body excerpt, attachment indicator, and signed admin URL via `URL::signedRoute('admin.message.show', ...)`.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessageNotificationTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add app/Events app/Mail/ProducerMessageMail.php app/Jobs/SendAdminTelegramAlert.php app/Services/MessageNotificationService.php resources/views/mail/producer-message.blade.php tests/Feature/MessageNotificationTest.php && git commit -m "feat(messaging): add broadcast events and queued notifications"`

---

### Task 6: Admin inbox controller, requests and permissions

**Files:**
- Create: `app/Http/Controllers/Admin/MessageController.php`, `app/Http/Requests/StoreMessageRequest.php`, `app/Http/Requests/StoreConversationRequest.php`, `tests/Feature/AdminMessagingTest.php`
- Modify: `routes/admin.php`, `config/permissions.php`, `resources/lang/en/label.php`, `resources/lang/ar/label.php`
- Test: `tests/Feature/AdminMessagingTest.php`

**Interfaces:**
- Consumes: `Conversation`, `Message`, `MessageAttachment`, `ConversationPolicy`, `MessageNotificationService`, `StoreMessageRequest`/`StoreConversationRequest`.
- Produces:
  - `MessageController::index()`, `create()`, `store(StoreConversationRequest $request)`, `show(Conversation $conversation)`, `reply(Conversation $conversation, StoreMessageRequest $request)`, `markRead(Conversation $conversation)`, `poll(Conversation $conversation, Request $request)`, `unreadCount()`, `download(MessageAttachment $attachment)`.
  - Routes: `admin.message.index|create|store|show|reply|markRead|poll|unreadCount|attachment.download` (use `Route::resource(...)->only([...])` plus explicit custom routes).
  - `config('permissions.modules.messages') = ['can_view','can_create','can_edit']`; `route_modules['admin.message'] = 'messages'`.
  - Labels: `message`, `messages_and_ticketing`, `module_messages`, `set_as_cast`-style new keys in EN+AR.
  - Migration seeding from Task 2 must add `AdminRolePermission` rows per Global Constraints — add it to the Task 2 migration now if not present.

- [ ] **Step 1: Write the failing tests**

`AdminMessagingTest` asserts: authenticated full-access admin can GET index/create/show; admin can reply and a `Message` row is created with `sender_type='admin'`; admin `store` with an existing producer reuses the one conversation (no duplicate row); `poll?after_id=N` returns only messages after N; `unreadCount` returns `status=200, unread=<int>`; `download` on an attachment from another conversation is rejected by policy; posting a `.php` renamed `.png` returns validation errors.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/AdminMessagingTest.php`
Expected: FAIL (controller/routes missing).

- [ ] **Step 3: Implement requests, controller and routes**

Requests: `StoreConversationRequest` validates `producer_id|required|exists:tbl_producer,id`, `body|required_without:files|string|max:5000`, `files.*|file|mimes:jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg|max:20480`. `StoreMessageRequest` validates `body` and `files.*` the same way. Controller uses `Auth()->guard('admin')->id()`, calls `$this->authorize('view', $conversation)` on every conversation route, stores attachments via `Storage::disk('local')->putFileAs('private/message-attachments', $file, Str::uuid().'.'.$file->extension())` only after a `finfo` MIME + signature check, calls `MessageNotificationService::notify($message)`, and fires `MessageRead` in `markRead()`. Add routes inside the `authadmin, permission` group and move `download` into the `checkadmin` subgroup.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/AdminMessagingTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add app/Http/Controllers/Admin/MessageController.php app/Http/Requests routes/admin.php config/permissions.php resources/lang/en/label.php resources/lang/ar/label.php database/migrations/2026_12_03_000001_create_messages_tables.php tests/Feature/AdminMessagingTest.php && git commit -m "feat(messaging): add admin inbox controller and routes"`

---

### Task 7: Producer inbox controller and routes

**Files:**
- Create: `app/Http/Controllers/Producer/MessageController.php`, `tests/Feature/ProducerMessagingTest.php`
- Modify: `routes/producer.php`, `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/ProducerMessagingTest.php`

**Interfaces:**
- Consumes: same models/policy/service as Task 6, `Producer_Data()`.
- Produces:
  - `Producer\MessageController::index()`, `show(Conversation $conversation)`, `reply(Conversation $conversation, StoreMessageRequest $request)`, `markRead`, `poll`, `unreadCount`, `download`.
  - Routes `producer.message.index|show|reply|markRead|poll|unreadCount|attachment.download`.
  - View composer passes `$producerUnreadMessages` and `$adminUnreadMessages` to the relevant layouts.

- [ ] **Step 1: Write the failing tests** (includes the Review Focus IDOR test)

`ProducerMessagingTest` asserts: producer can list and show only their own conversation; guessing a foreign conversation id returns 403; foreign attachment download returns 403; producer reply creates `sender_type='producer'` and dispatches the Telegram job; `unreadCount` is scoped to their own threads; the view composer exposes `$producerUnreadMessages`.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/ProducerMessagingTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement controller, routes and composer data**

Mirror Task 6, replacing admin identity with `Producer_Data()` and scoping every query through `Conversation::forProducer($id)`. Call `$this->authorize('view', $conversation)` before any access. Extend the existing view composer in `AppServiceProvider` to add unread counts (use `withCount`/`whereHas` to avoid N+1).

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/ProducerMessagingTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add app/Http/Controllers/Producer/MessageController.php routes/producer.php app/Providers/AppServiceProvider.php tests/Feature/ProducerMessagingTest.php && git commit -m "feat(messaging): add producer inbox controller and routes"`

---

### Task 8: Settings tab rework and OTP token integration

**Files:**
- Modify: `resources/views/admin/app_setting/index.blade.php:738–807`, `app/Http/Controllers/Admin/AppSettingController.php:253–293` and `:47–52`, `app/Services/OtpGatewayService.php:92–115`, `config/otp.php:17–18`, `resources/lang/en/label.php`, `resources/lang/ar/label.php`, `app/Http/Controllers/Api/HomeController.php:82–89`
- Create: `database/migrations/2026_12_03_000002_add_messaging_settings.php`, `tests/Feature/MessagingSettingsTest.php`

**Interfaces:**
- Consumes: `TelegramSettingService` (Task 4), `IpfsConfigService` pattern.
- Produces: new `tbl_general_setting` keys `telegram_user_id`, `telegram_bot_name`, `telegram_token_encrypted`; `saveMessaging()` validates and encrypts; `#otp` tab has no WhatsApp card/fields and has Telegram User ID + Bot Name inputs; `OtpGatewayService` reads Telegram credentials via `TelegramSettingService`.

- [ ] **Step 1: Write the failing tests** (includes Review Focus encrypted-token test)

`MessagingSettingsTest` asserts: POST to `admin.appsetting.messaging` with `telegram_bot_token=abc` stores a `Crypt`-decryptable value and `telegram_token_encrypted=1`; posting `whatsapp_token` no longer persists it; `default_otp_channel=whatsapp` is rejected; the Blade no longer contains `name="whatsapp_token"` or `id="whatsapp"` and does contain `name="telegram_user_id"` and `@mashhad_movies_bot`; `OtpGatewayService::sendTelegram()` with an encrypted stored token hits the `Http::fake()` Telegram URL with the decoded token in the path.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingSettingsTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement migration, controller, view and gateway change**

Migration seeds new keys and resets `default_otp_channel` from `whatsapp` to `telegram` idempotently. `saveMessaging()` drops all four WhatsApp validation rules + `whatsapp` from `in:`, adds the two new fields, encrypts the token, sets the flag, and masks in demo mode in `index()`. Remove the WhatsApp card from the Blade and the `whatsapp` option from the channel select; add Telegram User ID and Bot Name fields; update the tab label but keep the `#otp` id and deep-link script. Change `OtpGatewayService::sendTelegram()` line 94 to use `TelegramSettingService::token()`/`apiUrl()`. Add `telegram_user_id` to the secret-exclusion list in `HomeController::general_setting()` only if it is later treated as sensitive (it is not by default).

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingSettingsTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS, including all OTP tests.

- [ ] **Step 5: Commit**

`git add resources/views/admin/app_setting/index.blade.php app/Http/Controllers/Admin/AppSettingController.php app/Services/OtpGatewayService.php config/otp.php resources/lang/en/label.php resources/lang/ar/label.php app/Http/Controllers/Api/HomeController.php database/migrations/2026_12_03_000002_add_messaging_settings.php tests/Feature/MessagingSettingsTest.php && git commit -m "feat(settings): rework #otp tab for alerts and encrypt Telegram token"`

---

### Task 9: Blade views, sidebars and real-time frontend

**Files:**
- Create: `resources/views/admin/message/index.blade.php`, `resources/views/admin/message/create.blade.php`, `resources/views/producer/message/index.blade.php`, `public/assets/js/messaging.js`
- Modify: `resources/views/admin/layout/sidebar.blade.php:~360`, `resources/views/producer/layout/sidebar.blade.php:~29`, `resources/views/admin/layout/page-app.blade.php`, `resources/views/producer/layout/page-app.blade.php`
- Test: `tests/Feature/MessagingViewTest.php`

**Interfaces:**
- Consumes: all routes from Tasks 6–7, `$adminUnreadMessages` / `$producerUnreadMessages` from Task 7.
- Produces: `<div id="message-app" data-channel="private-conversation.{id}">`; JS globals `window.MessagingPolling` with `start()/stop()`; Echo listeners on `.MessageSent` and `.MessageRead`.

- [ ] **Step 1: Write the failing tests** (includes Review Focus XSS test)

`MessagingViewTest` asserts: admin sidebar contains `Messages & Ticketing` and `route('admin.message.index')`; producer sidebar contains `route('producer.message.index')` and the unread badge; both layouts include `messaging.js` and the Echo CDN script; rendering a message whose body is `<script>alert(1)</script>` produces escaped text in the HTML (`&lt;script&gt;`), not a raw script tag.

- [ ] **Step 2: Run to see it fail**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement views and JS**

Blade uses existing `card custom-border-card`, DataTables, Toastr and `dl-input` conventions with a thread list pane and chat pane. `messaging.js` (vanilla + jQuery): if `window.Echo` exists, subscribe to `private-conversation.{id}` and listen for `.MessageSent`/`.MessageRead`, updating badges via `textContent` and appending nodes with `textContent` (never `innerHTML` for message bodies); otherwise start a 10s poll of `unreadCount` and, for open threads, `poll?after_id=N` with message-ID diffing. Add file input with image/video/audio preview via `URL.createObjectURL`, and revoke URLs on change. Add Echo + pusher-js CDN script tags with `MIX_REVERB_*` values before `messaging.js` in both layouts.

- [ ] **Step 4: Run test and full suite**

Run: `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingViewTest.php && php vendor/bin/phpunit --no-coverage`
Expected: PASS.

- [ ] **Step 5: Commit**

`git add resources/views/admin/message resources/views/producer/message public/assets/js/messaging.js resources/views/admin/layout resources/views/producer/layout tests/Feature/MessagingViewTest.php && git commit -m "feat(messaging): add admin and producer chat UIs with Echo and polling"`

---

### Task 10: Whole-branch verification

**Files:** none (verification only)

**Interfaces:** Consumes everything above.

- [ ] **Step 1: Run migrations on the working database**

Run: `php artisan migrate --force`
Expected: the four migrations run cleanly and are recorded by `migrate:status`.

- [ ] **Step 2: Run the full suite**

Run: `php vendor/bin/phpunit --no-coverage`
Expected: all tests pass (new tests from Tasks 1–9 plus the original 128).

- [ ] **Step 3: Verify routes and config**

Run: `php artisan route:list | grep -E 'message|broadcast'` and `php artisan config:cache && php artisan config:clear`
Expected: admin/producer message routes and `broadcasting/auth` present; config caches cleanly.

- [ ] **Step 4: Verify no secrets leaked**

Run: `curl -s -H "Api-Token: $API_TOKEN" <base>/public/api/general_setting | grep -E 'telegram_bot_token|whatsapp_token'`
Expected: no matches.

- [ ] **Step 5: Document operator steps**

Add a short section to `studio/README.md` or `docs/` describing: install deps, set Reverb env keys, run `php artisan reverb:start` under Supervisor, set Telegram User ID and Bot Name in `/admin/app-setting#otp`, and the polling fallback behaviour.

- [ ] **Step 6: Commit**

`git add docs studio/README.md && git commit -m "docs(messaging): document Reverb and Telegram setup"`
