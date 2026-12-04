# Internal Admin ↔ Producer Messaging — Design

Date: 2026-12-03
Status: Draft for approval

## Intent and why

Admins and producers need a private, threaded, near-instant way to talk inside the
existing DTLive / Mashhad Moves admin panel, with off-platform fallbacks (email for
producers, Telegram for admins) so a message is never missed. Today there is no
messaging at all — only a broadcast `tbl_notification` table used for app push
notifications. The new module must not weaken the existing OTP phone-login flow or
expose credentials to app clients.

## Goals

- Threaded conversations between one admin and one producer, with multiple messages
  and media attachments per thread, in both the admin and producer portals.
- Real-time delivery, read receipts, and badge/toast alerts using Laravel Echo over
  Laravel Reverb, with a polling fallback when the socket server is unavailable.
- Queued email to the producer's registered address when an admin replies; instant
  Telegram message to a configured admin chat when a producer replies.
- Admin settings at `/admin/app-setting#otp` reworked as general alert settings:
  WhatsApp UI/validation removed; Telegram bot token, API URL, Bot Name
  (`@mashhad_movies_bot`) and new Telegram User ID field; token encrypted at rest.
- Producers can only read/reply to their own threads (policy enforced, IDOR-safe).
- All messages and uploaded media validated, escaped, and stored outside the public web root.

## Non-goals

- No changes to the Flutter app's OTP signup/login flows.
- No removal of the WhatsApp *delivery* code in `OtpGatewayService` — only its
  settings UI and validation. Legacy phone OTP accounts and existing tests rely on it.
- No new npm/Vite/Mix build step. No Vue or Alpine.
- No full rewrite of the existing notification bell; messages get their own badge.
- No change to `QUEUE_CONNECTION` (stays `sync`); queued mail is still structurally
  queued and will run inline until the operator switches the driver.

## Anti-goals (what would make this a failure)

- A producer being able to guess another producer's conversation ID and read it.
- Bot tokens or OTP secrets appearing in any API response or Blade source.
- Attachments stored under `public/` with executable extensions.
- A WebSocket outage taking the inbox down completely.

## Constraints and existing project facts

- Laravel 10, PHP 8.5, MySQL. Guards: `admin`, `producer`, `web` (`config/auth.php:39–50`).
- Frontend: Blade partials + jQuery 3.5.1 + Bootstrap 4 (plus a Bootstrap 5 CDN),
  DataTables, Toastr, SweetAlert2, FontAwesome. `resources/js/app.js` exists but is
  **not** included in layouts; no Mix bundle is loaded. Echo will be loaded via CDN.
- `BROADCAST_DRIVER=log`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=smtp`, Pusher keys blank.
  No `laravel/reverb`, `pusher/pusher-php-server`, `laravel-echo`, or `pusher-js` installed.
- Admin sidebar: nested `<li class="dropdown">` + `<ul class="dropdown-menu side-submenu">`
  pattern at `resources/views/admin/layout/sidebar.blade.php:30–68`. Authorization is
  via `permission` middleware + `config/permissions.php` `route_modules`, not `@can`.
- Producer sidebar: flat `<li class="side_line">` with unread badge pattern at
  `resources/views/producer/layout/sidebar.blade.php:21–29`; unread count injected by
  the view composer at `app/Providers/AppServiceProvider.php:76–84`.
- Current user: `Auth()->guard('admin')->id()` for admins; `Producer_Data()` for
  producers (`app/Helpers/functions.php:167–181`).
- Settings live in `tbl_general_setting` via `Setting_Data($key)`; credentials are
  currently plain strings (`telegram_bot_token`, `whatsapp_token`, etc.).
  `AppSettingController@saveMessaging` (lines 253–293) writes them; `index()` lines
  47–52 masks them in demo mode. `HomeController@general_setting` lines 82–89 excludes
  secrets from client responses. No `Crypt::` usage exists yet.
- Tests: PHPUnit with `Tests\Support\CreatesMinimalContentSchema` creating a scratch
  `movie_approval_test` DB; 128 tests / 840 assertions currently green.

## Approaches considered

1. **Laravel Reverb + polling fallback (chosen).** Self-hosted WebSockets, no external
   account. Adds `laravel/reverb`, `pusher/pusher-php-server`, CDN `laravel-echo` +
   `pusher-js`. Requires a `php artisan reverb:start` process; polling keeps the inbox
   usable when it is down. Best fit because Pusher credentials are blank and we cannot
   depend on an external vendor for an internal tool.
2. **Pusher hosted.** No server process, but needs credentials the user has not supplied
   and introduces an external dependency/cost. Rejected.
3. **Polling only.** No new packages and works today, but ~5s latency and no true
   real-time read receipts. Rejected as the primary path, kept as the fallback.

## The design (decided parts)

### Data model — four migrations

- `2026_12_03_000001_create_messages_tables.php` creates:
  - `tbl_conversation`: `id`, `subject` (nullable string), `admin_id`, `producer_id`,
    `last_message_at` (timestamp, indexed), `status` (tinyint default 1), timestamps.
    **Hard unique index on `(admin_id, producer_id)` — one persistent thread per pair.**
    `create` reuses an existing thread for the same pair instead of inserting a duplicate.
    `status = 0` means archived/closed; any new reply (from either side) sets it back to `1`.
    No separate close/reopen UI is required for v1; replies handle reopening.
  - `tbl_message`: `id`, `conversation_id` (indexed FK), `sender_type` enum-like string
    (`admin`|`producer`), `sender_id`, `body` (text), `is_read` (tinyint default 0),
    `read_at` nullable, timestamps. Index on `(conversation_id, id)`.
  - `tbl_message_attachment`: `id`, `message_id` (indexed FK), `uuid`, `disk`, `path`,
    `original_name`, `mime`, `size`, timestamps.
- Migration seeding for permissions (decided): seed `AdminRolePermission` rows for
  **every active custom admin role** with `can_view`, `can_create`, `can_edit` for the
  `messages` module (system/legacy admins already bypass the permission middleware).
  Admins can tighten access later in the role matrix. This goes in the messaging
  migration so new installs get it too.
- `2026_12_03_000002_add_messaging_settings.php` seeds new `tbl_general_setting` keys:
  `telegram_user_id` (empty), `telegram_bot_name` (`@mashhad_movies_bot`), and
  `telegram_token_encrypted` = `0`. The existing plain `telegram_bot_token` row is left
  untouched and usable. When `saveMessaging()` writes a new token it stores
  `Crypt::encryptString(...)` and sets `telegram_token_encrypted` to `1`. The migration
  does **not** backfill/encrypt legacy tokens (the runtime service handles both forms).
  It resets `default_otp_channel` to `telegram` only when the stored value is `whatsapp`.
  Idempotent; does not delete existing WhatsApp rows (legacy OTP delivery still reads them).

### Models and relationships

- `App\Models\Conversation` — `$table = 'tbl_conversation'`, casts, `messages()`
  hasMany, `admin()` belongsTo `Admin`, `producer()` belongsTo `Producer`,
  `latestMessage()` hasOne. Scope `forProducer(int $id)`.
- `App\Models\Message` — `conversation()` belongsTo, `attachments()` hasMany,
  casts (`is_read` bool, `read_at` datetime). Scope `unreadFor(string $guard, int $id)`.
- `App\Models\MessageAttachment` — `message()` belongsTo; `downloadUrl()` accessor
  generating a signed route.
- Policies: `ConversationPolicy` and `MessagePolicy` in `app/Policies/`, registered in
  `AuthServiceProvider::$policies`. `view`/`reply` return true for admin guard; for
  producers require `conversation.producer_id === $producer->id`. Controllers call
  `authorize()` before any read/write; no reliance on route guessing.

### Controllers, requests, routes

- `app/Http/Controllers/Admin/MessageController.php`:
  `index` (thread list), `show(Conversation $conversation)`, `store` (reply/new thread),
  `create` (start a thread, producer picker), `markRead`, `downloadAttachment`.
- `app/Http/Controllers/Producer/MessageController.php`: same read/reply/markRead/download
  surface, scoped through the policy and `Producer_Data()`.
- Form requests: `StoreConversationRequest`, `StoreMessageRequest` —
  `body|required_without:files|string|max:5000` and
  `files.*|file|mimes:jpg,jpeg,png,webp,mp4,webm,mp3,wav,ogg|max:20480`.
- Routes:
  - `routes/admin.php` inside the `authadmin, permission` group:
    `Route::resource('message', MessageController::class)->only(['index','show','store','create'])`
    plus `post message/{conversation}/read` and `get attachment/{attachment}/download`.
    Add `'admin.message' => 'messages'` to `config/permissions.php::route_modules` and
    `'messages' => ['can_view','can_create','can_edit']` to `modules`.
  - `routes/producer.php` inside `authproducer` group: analogous `producer.message.*`.
  - Enable `App\Providers\BroadcastServiceProvider` in `config/app.php`, and add a
    private channel authorization in `routes/channels.php`:
    `private-conversation.{conversation}` → admin guard always allowed; producer guard
    allowed only when `Conversation::find(id)->producer_id === $user->id`.
- Unread counts: extend the `AppServiceProvider` view composer to pass
  `$producerUnreadMessages` and `$adminUnreadMessages` into both sidebars/headers.

### Real-time events and broadcasting

- `app/Events/MessageSent.php` implements `ShouldBroadcast`, on channel
  `private-conversation.{conversation_id}`, payload: message id, conversation id,
  sender type/name, body excerpt, created_at, attachment count. No tokens or emails
  in the payload. Broadcast after commit.
- `app/Events/MessageRead.php` implements `ShouldBroadcast`, same channel, payload with
  `read_at` and reader type, so the other side gets live read receipts.
- `BROADCAST_DRIVER` changes to `reverb`; `config/broadcasting.php` gets a `reverb`
  connection using `REVERB_APP_ID/KEY/SECRET/HOST/PORT`. `.env.example` updated with
  placeholders only.
- **Polling fallback scope (builder call):** polling is not badge-only. The JS polls
  `GET {admin|producer}/message/unread-count` every 10s for the badge, and when a thread
  is open also polls `GET {admin|producer}/message/{conversation}/poll?after_id=N` to
  append new messages and refresh read receipts, using message-ID diffing. Both endpoints
  are policy-scoped and throttled `throttle:60,1`. Polling is suspended while the Echo
  socket is connected and resumes on disconnect.

### Notifications (following the services/manager pattern)

- `app/Services/Telegram/TelegramManager.php` extends `Illuminate\Support\Manager`:
  `getDefaultDriver()` reads `config('telegram.default')`; drivers:
  - `ApiDriver` — `Http::timeout(10)->retry(2, 500)->post(...)` to Telegram Bot API,
    throws `TelegramException` on failure, sends HTML-escaped text.
  - `NullDriver` — no-op for tests and when unconfigured.
  - Contract `TelegramDriver` in `app/Services/Telegram/Contracts/`.
  - `config/telegram.php` holds default driver and the `general_setting` key names only
    (no secrets).
- `app/Services/Telegram/TelegramSettingService.php`: reads `telegram_bot_token`
  (decrypt when it looks encrypted, fall back to raw for legacy rows), `telegram_api_url`,
  `telegram_bot_name`, `telegram_user_id`. Masks the token in the settings view.
  **Mandatory integration:** `OtpGatewayService::sendTelegram()` (currently reads the raw
  value via `Setting_Data()` at line 94) must be changed to obtain the token and API URL
  from this service, so phone OTP delivery keeps working with both legacy plain and new
  encrypted tokens. This is an explicit fix, not optional cleanup.
- `App\Mail\ProducerMessageMail implements ShouldQueue` — subject, greeting, excerpt,
  signed direct link to `route('producer.message.show', $conversation)`, plain-text view.
  Dispatched with `Mail::to($producer->email)->queue(...)`, preceded by a check that the
  producer has an email.
- `app/Jobs/SendAdminTelegramAlert.php` — queued job that calls the Telegram manager;
  payload contains producer name/id/email/company, text excerpt, attachment indicator,
  and the signed admin conversation URL. Hidden from app APIs.
- `app/Services/MessageNotificationService.php` orchestrates: broadcast event +
  email (admin→producer) + Telegram job (producer→admin). Single call site in each
  controller's `store()`.
- `Crypt::encryptString()` used when saving `telegram_bot_token` in `saveMessaging()`;
  `TelegramSettingService` decrypts transparently with a legacy raw fallback. The API
  `general_setting` exclusion list already hides the token; add `telegram_user_id` there
  only if it becomes sensitive (it is not by itself).

### Settings view changes (`#otp`)

- Remove the entire WhatsApp card (Blade lines 768–807) and the `whatsapp` option from
  the default-channel select (lines 796–797); default becomes `telegram`.
- Keep the Telegram card; add `Telegram User ID` (name `telegram_user_id`) and
  `Bot Name` (name `telegram_bot_name`, default `@mashhad_movies_bot`) inputs; keep
  Bot Token and API URL, rendering a masked placeholder in demo mode rather than the
  stored value.
- `saveMessaging()` validation: drop all four `whatsapp_*` rules and the `whatsapp`
  value from `default_otp_channel` `in:`; add `telegram_user_id|nullable|string|max:64`
  and `telegram_bot_name|nullable|string|max:100`; encrypt the token before upsert.
- Rename the tab label from `otp_gateways` to a general "Messages & Alerts" label while
  keeping the `#otp` hash ID so existing deep links work.
- Add EN/AR label keys for the new fields and the menu items; remove now-unused
  WhatsApp label keys from both files.

### Frontend

- Admin: new `resources/views/admin/message/index.blade.php` (two-pane thread list +
  chat) and `create.blade.php`; Producer: `resources/views/producer/message/index.blade.php`.
  Both use existing DataTables/Toastr conventions and `dl-input` inputs (already the
  project standard after the recent class replacement).
- `public/assets/js/messaging.js` (vanilla + jQuery) handles: Echo subscription with
  `window.Echo.private('private-conversation.' + id)`, listener for `.MessageSent` and
  `.MessageRead`, toast + badge updates, multipart upload with preview (image/video/audio),
  polling fallback when `window.Echo` is absent or connection fails, and XSS-safe DOM
  insertion (`textContent`, never `innerHTML` with message bodies).
- Echo and pusher-js loaded from CDN in `admin/layout/page-app.blade.php` and
  `producer/layout/page-app.blade.php`, using `MIX_PUSHER_*` values for the Reverb app
  key/host/port. No npm build.
- Sidebar entries: admin `<p class="partition">{{ __('label.messages_and_ticketing') }}</p>`
  + dropdown `Messages & Ticketing → Messages` with `fa-comment-dots`; producer flat
  `Messages` item with unread badge after Notifications.

### Security specifics

- Message bodies stored raw but rendered with `{{ }}`/`textContent`; `strip_tags()` on
  input; no raw SQL.
- Uploads: validate MIME via `finfo_file()` + file signature, not extension alone;
  store under `storage/app/private/message-attachments/{uuid}` (not public); download
  only through signed routes guarded by the policy; random UUID filenames.
- CSRF on all POST forms/AJAX; `throttle:60,1` on unread-count endpoints.
- Broadcast channel authorization rejects unauthorized producers (IDOR).
- `MessageSent` payload carries no email/token/PII beyond display name and excerpt.
- Telegram token encrypted at rest; never rendered in plain text or sent to clients.

### Tests

- `tests/Feature/InternalMessagingTest.php`: producer cannot view another producer's
  thread; admin↔producer reply flow; read receipt broadcast; upload MIME rejection;
  attachment download authorization; settings save removes whatsapp keys and encrypts
  the token; Telegram `NullDriver` used so no network calls occur.
- Keep the full suite green; use the existing in-memory scratch schema trait, adding
  the three new tables there.

## What is left to the builder

- Exact migration column types/index syntax and seeder details.
- File storage disk name (`local` private disk) and signed-route TTL.
- Whether to add a `jobs` table migration if the operator later switches to the
  `database` queue driver (not required for `sync`).
- Polling interval (design says 10s) and CDN versions for Echo/pusher-js.
- All wording of labels/buttons and precise Blade markup.
