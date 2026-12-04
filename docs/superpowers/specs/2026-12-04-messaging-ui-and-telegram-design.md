# Design: Chatty-based Admin ↔ Producer messaging UI, producer Telegram ID, and bidirectional Telegram alerts

Date: 2026-12-04
Status: approved (human partner confirmed Option A — numeric chat ID only — and approved this document on 2026-12-04)
Supersedes: parts of `docs/superpowers/specs/2026-12-03-internal-messaging-design.md` and plan Tasks 7 and 9 of `docs/superpowers/plans/2026-12-03-internal-messaging.md`.

## Intent and why

The messaging backend built so far works, but both portals still use plain Blade tables and hand-rolled bubble lists. The human partner wants a modern, conversational chat experience on both sides, a single composer that can attach several files with visible previews, and Telegram copies of every message going to both recipients. The point is that admins and producers actually use the inbox: it must feel like a chat, deliver attachments safely, and notify people off-site without leaking secrets.

## Goals

1. Rebuild `resources/views/admin/message/` and `resources/views/producer/message/` as two-way conversational threads using the locally supplied **Chatty** jQuery plugin as the thread renderer.
2. Integrate the locally supplied **Customizable File Input Button** plugin for multiple file selection, with previews/names shown before sending and downloadable/previewable attachments inside chat bubbles.
3. Add a nullable `telegram_id` to the producer profile, editable at `public/producer/profile`, validated by a FormRequest.
4. Send Telegram copies in both directions: producer → configured admin chat, and admin → producer's saved `telegram_id` when present. Keep the existing producer email copy.
5. Show unread badges/toasts and play `public/assets/sound/message.mp3` on incoming messages via Laravel Echo, with a polling fallback and graceful autoplay handling.
6. Preserve and strengthen the existing security posture: policies, signed attachment URLs, MIME/signature validation, UUID storage, and escaped output.

## Non-goals

- No Vue, Alpine, Vite, or Mix. The project is Blade + jQuery; plugins are vendored as local static assets.
- No change to OTP delivery or the WhatsApp settings removal already planned separately (`#otp` tab work remains its own task).
- No new broadcast transport. Reverb/Echo and `routes/channels.php` stay as built.
- No change to branding, local admin credentials, local SMTP, or the `dt_live` database.

## Anti-goals

- A chat that looks modern but executes message HTML (XSS).
- A Telegram alert that contains the bot token or any secret.
- A producer who can read another producer's thread or attachment by guessing an id.
- A file upload accepted because its extension says `.png` while its bytes are executable.

## Constraints

- Blade + jQuery 3.x, Bootstrap 4, Toastr, DataTables, and CDN Echo/Pusher already loaded in both `page-app.blade.php` layouts.
- Chatty's supplied `chatModule.js` is a scripted chatbot renderer: `Chat.start(context, tags)` clears the context, creates fixed `#chat`, `#ui-options`, `#response-text`, and `#ui-submit` nodes, appends message HTML with jQuery, and uses `Velocity.js` for scroll/fade. It has no notion of "left vs right participant" or arbitrary HTML escaping. These gaps are handled by our adapter, not by forking the plugin.
- Chatty's `addResponse()` inserts `chat-msg` into HTML. Every string passed from server data must be escaped with Blade `e()` / `htmlspecialchars` first. Attachment markup must be built server-side with escaped names and signed URLs.
- The file-input plugin is a styling plugin: it wraps the input, shows selected names, and has a clear button. Multiple selection comes from the native `multiple` attribute. Previews and upload logic are ours.
- Existing tests assert `Bus::assertDispatched(SendAdminTelegramAlert::class)` and `Mail::assertQueued(ProducerMessageMail::class)`. The new Telegram path must not invalidate them.
- Do not touch or commit the many unrelated dirty files already in the worktree. Commit only files belonging to this feature.

## Relationship to the in-flight plan

- Tasks 1–6 of `2026-12-03-internal-messaging.md` are already complete; keep them.
- Task 7 (producer controller/routes) produced working code but not the final UI; this design revises its view layer and makes it use `StoreMessageRequest`.
- Task 8 (`#otp` tab rework + `OtpGatewayService` decrypting token) remains separate and still has to land.
- Task 9 (views, sidebars, Echo/polling JS) is replaced by this design's Chatty/fileinput approach.
- Task 10 (whole-branch verification and docs) still applies.

## Approaches considered

### 1. Chatty as the thread renderer — **chosen**

Vendor `chatModule.js` + `chat-style.css` into `public/assets/plugins/chatty/`, add a small local Velocity shim (or vendor Velocity), and feed Chatty a tag array built from the stored messages. After `Chat.start()`, an adapter corrects bubble alignment (`.user` for the current portal's own messages, `.robot` for the other side), wires our AJAX composer over `#ui-submit`, and injects the file input into Chatty's control area. New Echo/polled messages append to a JS `thread` array and re-render through `Chat.start()`.

- Trade-off: closest to the explicit request; needs an adapter for alignment, submit interception, escaping, and re-render. Worth it because the user asked for Chatty to own the chat thread.

### 2. Hybrid — rejected

Use Chatty only for a one-off greeting/welcome script and render the real thread with our own safe bubbles. More robust and simpler to secure, but Chatty would not render the conversation, which contradicts the request.

### 3. Custom chat only — rejected

Cleanest architecture and best real-time behaviour, but ignores the explicitly requested plugin integration.

## Decisions (the agreed "how")

### Frontend

- Copy plugin assets locally, no CDN for the plugins:
  - `public/assets/plugins/chatty/chatModule.js`, `chat-style.css`
  - `public/assets/plugins/fileinput/fileinput.min.js`, `fileinput.css`
  - `public/assets/js/velocity-shim.js` implementing the two Velocity calls Chatty uses (`scroll`, `fadeIn`) with jQuery, so no extra remote dependency is needed.
- Create `public/assets/js/messaging.js`, loaded after Echo setup in both layouts. It owns:
  - `window.MessagingPolling = { start, stop }`
  - a `thread` array of `{ id, sender_type, body, created_at, attachments }`
  - `renderThread()` → builds Chatty tags with `chat-msg: e(body)`, optional `content` HTML from escaped attachment links, then `Chat.start()` and alignment correction
  - Echo listeners on `private-conversation.{id}` for `.App\Events\MessageSent` and `.MessageRead`
  - polling fallback every 10s when `window.Echo` is absent or disconnected: `unreadCount` plus `poll?after_id=lastId`, deduped by message id
  - unread badge updates via `textContent`, toasts via `toastr` when available
  - audio: `new Audio('/assets/sound/message.mp3')`; prime on first user click/keydown (`play().then(pause)`), play only when unlocked, swallow autoplay errors
- Composer: inject `<form id="reply_form">` into `#ui-control`, containing the file input with `data-messaging-files` and `#file-previews`. Apply `$().fileinput({ showMultipleNames: true, multipleText: '{0} files', ... })` and render preview thumbnails/object URLs on `change`, revoking URLs on change/clear/send.
- Chat bubbles render attachments as: `<img>` for images, `<audio controls>` for audio, `<video controls>` for video, and a labelled download link for anything else. Every URL comes from `$attachment->downloadUrl($portal)`, i.e. a signed URL; every filename is escaped.
- Admin views: index keeps a thread table but adds unread badges and a "New message" link to `admin.message.create`; create keeps producer selection + body + multi-file input; show is the full Chatty thread.
- Producer views: index keeps a thread table, adds unread badges and a compact "New message" form that posts to `producer.message.store`; show is the full Chatty thread.
- Layouts gain `<link>` tags for the two plugin CSS files and `<script>` tags for Velocity shim → `chatModule.js` → `fileinput.min.js` → `messaging.js`, after Echo is initialised and before `@yield('pagescript')`.

### Backend and data

- Migration `2026_12_04_000001_add_telegram_id_to_tbl_producer.php`: nullable `telegram_id` string on `tbl_producer`, with a down that drops it.
- New `app/Http/Requests/Producer/UpdateProfileRequest.php` replaces the inline `Validator::make()` in `Producer\ProfileController::store()`. It keeps the existing unique/user/email/mobile rules and adds `telegram_id => nullable|string|max:20|regex:/^\d{5,15}$/` (numeric chat ID only; see the open question at the end of this document). To preserve the existing AJAX contract, the FormRequest overrides `failedValidation()` to return the same `['status' => 400, 'errors' => array_of_messages]` JSON shape the page already expects, and the controller keeps using `$request->all()` so `id`, `old_image`, and `storage_type` still reach `updateOrCreate()`. The profile page JS does not need to change.
- Producer profile Blade gets a `telegram_id` input using `dl-input`, with EN/AR labels and help text telling the producer to use the numeric chat ID (for example from `@userinfobot`), not an `@username`.
- Both admin and producer message sends use `StoreMessageRequest` (producer currently uses inline validation without signature checks — fix it). The request already enforces MIME type, 20 MB per file, max 10 files, and byte-signature checks.
- `MessageController` (admin) and `MessageController` (producer) keep policy checks on every conversation route and the signed-download route. Producer queries stay scoped through `Conversation::forProducer()`.

### Telegram notifications

- Add `app/Services/Telegram/TelegramChannel.php`: a dedicated service-style channel (not a Laravel `NotificationChannel` interface) that centralises all outgoing Bot API text. It takes a chat id and text, delegates to `TelegramManager::driver()->sendMessage()`, and is the only place outside OTP that calls the Bot API.
  - Reason for service style over a Laravel notification channel: the existing queued jobs and their tests stay valid; the channel is still a single dedicated class, and the human partner explicitly allowed "Channel or Service".
- Keep `SendAdminTelegramAlert` for producer → admin, but route its text through `TelegramChannel`. Extend its text with attachment count and the signed admin thread link (already present).
- Add `SendProducerTelegramAlert` for admin → producer. Dispatch it from `MessageNotificationService` only when `$conversation->producer->telegram_id` is non-empty. Text includes message excerpt, attachment count, and signed producer inbox URL. Keep the existing producer email copy.
- Bot token and chat id continue to come only from `TelegramSettingService`; no secret is ever rendered in Blade or returned by an API.
- Failure containment: `TelegramChannel::send()` catches `TelegramException`, logs a warning, and returns `false`; it never rethrows into a job. Message-alert sends use no retry (`TelegramManager::driver()->sendMessage($chatId, $text, false)`), so `QUEUE_CONNECTION=sync` cannot add ~30s of retry delay or fail the HTTP request. OTP sends keep the existing retry behaviour and are untouched. A failure-path test asserts that a throwing Telegram driver still lets the message POST succeed.

## Builder-check resolutions

- **Profile FormRequest contract (my call):** preserve the current AJAX JSON shape by overriding `failedValidation()` and keeping `$request->all()`; do not rewrite the profile page JS. Cost if wrong: stricter JSON validation consumers would need adjustment, but none exist today.
- **Telegram failure isolation (my call):** contain failures inside `TelegramChannel`, disable retries for message alerts only, and log instead of rethrowing. Cost if wrong: a transient Telegram outage may lose one alert instead of retrying it; the message itself is never lost.

### Security

- Chatty tag strings are escaped server-side; JS never inserts raw user text with `innerHTML`.
- Attachment links are signed and policy-guarded; UUID filenames only.
- `telegram_id` is validated and treated as user-controlled data, never as a secret.
- No change to channel authorization: producers can subscribe only to their own `conversation.{id}`.

## UI sketch

```
+---------------------------------------------------------------+
| Inbox                                        [New message]     |
+-------------------+-------------------------------------------+
| Threads           | Chat with Owner                           |
|  Owner      2     |  [left bubble] producer message           |
|  Producer B       |              [right bubble] admin reply   |
|                   |  [attachment chips: photo.png ▾]           |
|                   |  [ Chat input .......................... ] |
|                   |  [ Browse... 3 files ]  [ Send ]          |
+-------------------+-------------------------------------------+
```

On a new message: unread badge increments, toast appears, `message.mp3` plays if the browser has been unlocked by a user gesture.

## Tests to add or update

- `tests/Feature/MessagingViewTest.php`: both layouts reference the plugin assets and `messaging.js`; admin/producer show views contain `#message-app`, `#chat-context`, Chatty init, fileinput init, and the sound path; a `<script>alert(1)</script>` body renders escaped (`&lt;script&gt;`), never as a raw tag.
- `tests/Feature/ProducerMessagingTest.php`: producer can save `telegram_id` through the FormRequest; invalid ids are rejected; IDOR on foreign conversation/attachment returns 403; producer send uses signature validation; admin-sent message dispatches `SendProducerTelegramAlert` only when the producer has a `telegram_id`.
- `tests/Feature/TelegramChannelTest.php`: channel sends the expected chat id and text through `TelegramManager` with the null driver; producer→admin and admin→producer texts include name/id/email/company where applicable, attachment count, and a signed thread URL; no token appears in the text.
- Update `tests/Feature/MessageNotificationTest.php` if dispatch assertions change; keep all OTP tests green.
- Full suite must stay green.

## What is left to the builder

- Exact CSS overrides to make Chatty's fixed-width bubbles respect dark mode and the existing admin/producer theme.
- Exact toast wording and label keys in EN/AR.
- The polling interval (default 10s) and dedupe window can be tuned without changing the design.
- Whether the Velocity shim is replaced by vendored Velocity if a local copy is already available.

## Resolved question

The human partner chose **Option A**: `telegram_id` is a numeric Telegram chat ID only, validated with `regex:/^\d{5,15}$/`, with help text explaining how to obtain it. No `/start` capture flow is in scope. This is reflected in the FormRequest, profile view, and tests in the implementation plan.
