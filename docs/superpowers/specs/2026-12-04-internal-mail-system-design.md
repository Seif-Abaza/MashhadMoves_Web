# Design: Internal Mail System (Gmail-class webmail for Admin ↔ Producer)

Date: 2026-12-04
Status: approved (human partner chose Option A full replacement, and Option A anyone-may-mail-anyone, and approved this document on 2026-12-04)
Supersedes: `docs/superpowers/specs/2026-12-04-messaging-ui-and-telegram-design.md` and `docs/superpowers/specs/2026-12-03-internal-messaging-design.md`. The current messaging PR (#1, branch `feat/internal-messaging-2026-12-04`) is replaced by this design.

## Intent and why

The current Admin↔Producer messaging is a single-pair conversation system: one thread per admin+producer, a chat-style composer, and no mailbox semantics. The human partner wants a real enterprise webmail embedded in both portals — Gmail/Outlook/Yandex-grade folders, threading, compose with To/CC/BCC and WYSIWYG, attachments with previews and ZIP download, real-time delivery, Telegram copies, and a polished bilingual dark/gold UI. The point is that admins and producers treat this as their actual inbox, not a chat widget.

## Goals

1. Replace the messaging views (`resources/views/admin/message`, `resources/views/producer/message`) **and** their backend with a new internal mail system (Option A, chosen by the human partner).
2. Per-user mailbox state on `mail_user_states`: Inbox, Sent, Drafts, Archive, Spam, Trash (with restore + 30-day purge scheduler), Starred/Important flags, Snooze (bonus), and custom color-coded labels.
3. Threaded conversations: reply, reply-all, forward; To/CC/BCC with autocomplete; subject, priority, read receipts; WYSIWYG editor (Quill) with per-user signatures.
4. Multi-file attachments (images, video, audio, documents) with upload progress, previews (lightbox / inline media), single download, and "Download All as ZIP".
5. Real-time: Laravel Echo/Reverb delivery with polling fallback, live typing indicator, browser notifications, toast, and `public/assets/sound/message.mp3` with a mute toggle.
6. Bidirectional Telegram copies through the existing `TelegramChannel`; admin→producer also queues a real email copy.
7. A Vue 3 three-pane client: folder sidebar with unread badges, thread list with bulk actions and search, reading pane, floating minimizable compose window.
8. Bilingual RTL/LTR support, dark cinematic theme (existing `--mm-*` tokens) + light mode, skeleton loaders, empty states, keyboard shortcuts, and ARIA accessibility.
9. Security: HTMLPurifier on rich text, policies scoped to To/CC/BCC participants with BCC hidden, private signed attachment routes, queued jobs for outbound notifications and ZIP generation.

## Non-goals

- No real SMTP send/receive from outside; "mail" is internal. The only outbound email is the existing admin→producer notification copy.
- No mobile apps; responsive web only.
- No multi-tenant separation — one company, admins + producers, extensible to app users later.
- No full-text search engine (MySQL LIKE-based search for now; FTS is a future upgrade).
- No translation of mail content; only UI strings are bilingual.

## Anti-goals

- A mail UI that executes un-purified HTML (stored XSS).
- A user reading or downloading a thread where they are not To/CC/BCC, or seeing BCC recipients.
- Trash/archive/star on one user's side destroying another user's copy.
- A synchronous network side-effect (Telegram, email, ZIP build) blocking the HTTP response.
- Losing the existing messages: they must be migrated into `mail_threads` before the legacy tables are dropped.

## Constraints

- Laravel 10.50.2 / PHP 8.5 / MySQL `dt_live`. `zip`, `gd`, `fileinfo` extensions available.
- Blade + jQuery today; **this design introduces Vue 3 via CDN global build** (no Vite/Mix pipeline changes). Quill 2 via CDN. No new npm build step.
- Keep and reuse: `TelegramManager`/`TelegramChannel`/`TelegramSettingService`, Reverb/Echo wiring in both layouts, `public/assets/sound/message.mp3`, `fileinput` plugin, `themes.css` tokens + `theme-manager.js`, producer `telegram_id`, encrypted Telegram token, `StoreMessageRequest`-style signature validation concepts.
- Remove and do not keep: Chatty plugin, `velocity-shim.js`, `public/assets/js/messaging.js`, legacy conversation models/controllers/routes/policies/events/services/views/tests.
- Branding stays `MASHHAD MOVES`; local admin `admin@admin.com` / `admin`; local SMTP; DB `dt_live`.
- Work continues on top of the current branch HEAD (`417c269`) to keep the shared infrastructure above. PR #1 is superseded and will be closed once this work lands in its own PR.

## Approaches considered

### A. Full replacement — **chosen**

Delete the legacy messaging backend and views, migrate legacy data into the new `mail_*` schema, and build the mail system fresh. Trade-off: one-time data migration and legacy test removal, in exchange for a clean single mail model with no dead code.

### B. Views-only removal — rejected by the human partner

Keep the legacy backend until the new system ships. Two parallel systems, duplicated permissions and signed routes, and permanent ambiguity about which inbox is real.

### C. Reuse legacy conversation tables as the mail store — rejected

The conversation schema (one pair per admin+producer, no To/CC/BCC, no per-user folders) cannot express the mailbox model without contortions.

## Decisions (the agreed "how")

### Data model

- `mail_threads`: `id`, `subject` (nullable for drafts), `created_by_type`, `created_by_id`, `last_message_at`, `message_count` (maintained on send), timestamps.
- `mails`: `id`, `thread_id`, `sender_type`, `sender_id`, `subject`, `body_html` (purified), `body_text` (plain fallback for snippets/search), `priority` (high|normal|low), `status` (draft|sent), `read_receipt_requested` bool, timestamps.
- `mail_recipients`: `id`, `mail_id`, `kind` (to|cc|bcc), `recipient_type` (admin|producer|user), `recipient_id`, `recipient_name` (snapshot), `read_at` nullable. Unique `(mail_id, kind, recipient_type, recipient_id)`.
- `mail_user_states`: `id`, `user_type`, `user_id`, `mail_id`, `folder` (inbox|sent|draft|archived|trash|spam), `unread` bool, `starred` bool, `important` bool, `snoozed_until` nullable datetime, `trashed_at` nullable datetime. Unique `(user_type, user_id, mail_id)`.
  - **Every participant gets one row at send time**: sender `folder=sent`, each To/CC/BCC recipient `folder=inbox` with `unread=1`; drafts get a `folder=draft` row for the sender. Sent and Drafts are therefore ordinary folder queries, not derivations, so starring/archiving/trashing your own sent mail or discarding a draft works uniformly through the bulk endpoint.
- `mail_labels`: `id`, `user_type`, `user_id`, `name`, `color`, `sort_order`. Unique `(user_type, user_id, name)`.
- `mail_label_assignments`: `id`, `label_id`, `mail_id`. Unique `(label_id, mail_id)`.
- `mail_attachments`: `id`, `mail_id` (nullable while pending), `uuid`, `original_name`, `mime`, `size`, `disk`, `path`. Stored under `storage/app/private/mail_attachments/`.

### Recipients and identity

- A `MailUser` value object `{ type: 'admin'|'producer'|'user', id }` resolved per request from whichever guard is authenticated. Controllers are shared between portals; the admin route group adds the `permission` middleware, the producer group does not.
- Recipient autocomplete searches active admins and producers by name/user_name, with no same-type restriction (human partner chose Option A: anyone may mail anyone). `recipient_type` is a string so `user` can be added later without schema change.
- BCC is never returned in recipient lists except to the sender or the BCC recipient themselves.

### Sending and threading

- Compose creates a thread + first mail. Reply/reply-all/forward create a new mail in the existing thread (`Re:`/`Fwd:` subject prefixes; reply-all includes previous To/CC minus the replier; forward carries original attachments by reference to new `mail_attachments` rows copying path).
- On send: every participant gets a `mail_user_states` row (sender `sent`, recipients `inbox`, recipients `unread=1`). `last_message_at` and `message_count` updated.
- Drafts: autosave via `POST /mail/drafts` every ~5s while typing (debounced client-side), storing recipients/subject/body and attaching already-uploaded files to the draft mail. Discard moves the draft's state row to trash so the purge can reach abandoned drafts.
- Read receipts: per-recipient `read_at` on `mail_recipients`; sender sees "Seen at [timestamp]" in the thread view.
- Snooze (bonus): set `snoozed_until`; listings exclude snoozed inbox mails until due, then clear and resurface.

### Folders, labels, bulk actions, search

- API returns per-folder unread counts (inbox unread + draft count + label counts) in one `GET /mail/folders` payload.
- Bulk endpoint applies mark read/unread, archive, trash, restore, spam/unspam, star/unstar, label add/remove to a list of thread ids, writing only the caller's `mail_user_states` rows.
- Search/filter: `q` (subject, sender snapshot, body_text), `folder`, `label`, `unread`, `starred`, `important`, `has_attachment`, `from_type/from_id`, `since/until`. MySQL `LIKE` for now.
- Trash: `folder=trash` + `trashed_at`. "Empty trash" and the scheduled `mail:purge-trash` command delete the **caller's own trashed state rows** older than 30 days; a mail row (and its attachments, then the empty thread) is hard-deleted only when **no user has any remaining state row** for it. This means one user's trash can never remove another user's inbox or sent copy.

### Attachments

- Upload happens immediately when files are picked (XHR with progress) → pending `mail_attachments` rows owned by the uploader; on send/draft-save the ids are attached. Orphans (no mail after 24h) removed by `mail:purge-orphans`.
- MIME + extension + size (20 MB each, 10 per mail) + magic-byte signature validation, same spirit as the current `StoreMessageRequest`.
- Preview types derived from mime: image lightbox, inline `<audio>`/`<video>`, download link otherwise.
- Single download via signed, policy-guarded route. "Download All as ZIP" via queued `BuildThreadZip` job → zip under `storage/app/private/mail_zips/`, client polls a status endpoint then receives a signed zip URL; old zips purged by the orphan command.

### Real-time, sound, notifications

- Broadcast `MailReceived` on private channel `mail.{user_type}.{user_id}` (payload: thread_id, mail_id, sender name, subject, snippet, has_attachments). Channel auth in `routes/channels.php`.
- Typing: `POST /mail/threads/{thread}/typing` (authorized participant) broadcasts `MailTyping` on private `mail-thread.{threadId}`; Vue shows "X is typing…" for ~4s.
- Polling fallback: same pattern as today — `echoConnected()` check, 10s poll of folder counts and the open thread (`?after_id=`), dedupe by mail id.
- Sound `message.mp3` with mute toggle persisted in `localStorage`; browser autoplay priming on first gesture; Web Notifications API for new mail with focus-granted fallback to toastr.
- Telegram: reuse `TelegramChannel`. Producer→admin: queued job sends to admin `telegram_user_id` with sender details, subject, snippet, attachment summary, and signed deep link to the admin thread. Admin→producer: queued job to the producer's `telegram_id` plus a queued `NewMailMessage` mailable to the producer's email. Same-type sends (admin→admin, producer→producer) fire no Telegram or email copy — in-app only. All jobs catch-and-log like the current alerts; failures never fail the send request.
- Settings: remove remaining WhatsApp code from `OtpGatewayService`, `config/otp.php` defaults, and label keys; keep the Telegram-only `#otp` tab as it is.

### Frontend (Vue 3 + jQuery hybrid)

- One shared Blade partial (`resources/views/partials/mail/app.blade.php`) with the `#mail-app` root and `<template id="...">` blocks; admin and producer mail pages extend their own layouts and include it.
- Vue 3 CDN `vue.global.prod.js` loaded only on mail pages; Quill 2 CDN for the composer; `fileinput.min.js` initialized inside the ComposeModal `onMounted` hook for the styled button, while drag-and-drop + progress are native Vue/XHR.
- Components: `MailSidebar` (folders + labels + compose CTA), `MailThreadList` (search bar, bulk toolbar, paginated list, avatar/star/snippet/clip icon, hover quick actions), `MailThreadView` (mails, recipients, read receipts, attachment previews, reply bar), `MailCompose` (floating minimizable window, To/CC/BCC autocomplete, subject, priority, Quill, signatures, attachments), `MailAttachmentPreviewer` (lightbox/inline players/download-all), `MailToast`.
- State: one root Vue app with a small store (reactive object); polling/Echo listeners update store; badge updates also drive the portal sidebar unread badge via a lightweight jQuery poller on non-mail pages.
- Signatures: per-user setting stored on `mail_user_states`-like `mail_settings`? No — store in `tbl_general_setting` keys `admin_mail_signature` / `producer_mail_signature_{id}`? Simpler: `mail_user_settings` table `{user_type, user_id, signature, muted}`. Include this small table in the schema list.
- Keyboard: `C` compose, `R` reply, `/` focus search, `Esc` close compose/lightbox; ARIA labels and roles for the tree, list, dialog, and buttons; 44×44px touch targets.

### Theming, RTL, states

- Reuse `--mm-*` tokens from `themes.css`; new `public/assets/css/mail.css` uses logical properties (`margin-inline`, `padding-inline`, `inset-inline-*`) so one stylesheet works for both directions.
- Container gets `dir="rtl"` when the active locale is Arabic, `dir="ltr"` otherwise (mirrors via CSS, not asset duplication).
- Skeleton shimmer rows while threads load; empty states per folder/search with icon + prompt; error toast with retry.

### Security

- HTMLPurifier via `ezyang/htmlpurifier` wrapped in `App\Services\HtmlSanitizer` with an allowlist (p, br, strong, em, u, s, a[href|target|rel], ul/ol/li, blockquote, h1-h3, code, pre, span, hr, table basics if needed). Store purified HTML + generated plain text.
- Policies: `MailThreadPolicy` (view = sender or To/CC/BCC participant of any mail in the thread; BCC participation counts only for the BCC recipient), `MailLabelPolicy` (label owner only). Registered for `MailThread`/`MailLabel`; methods accept `Admin|Producer $user` union and are extended to `User` later.
- Attachments and ZIPs served only through signed, authorized routes; files live outside `public/`.
- All outbound Telegram/email/ZIP work is queued; `QUEUE_CONNECTION` stays `sync` locally, so each job handles its own failures (catch-and-log pattern already proven in `TelegramChannel`).

### Removal of the legacy system (Option A)

- Remove: admin/producer message views, `Admin\MessageController`, `Producer\MessageController`, `Conversation`/`Message`/`MessageAttachment` models, `ConversationPolicy`/`MessagePolicy`, `StoreMessageRequest`/`StoreConversationRequest`, `MessageSent`/`MessageRead` events, `MessageNotificationService`/`MessageBroadcastService`, `SendAdminTelegramAlert`/`SendProducerTelegramAlert` jobs, message routes in `routes/admin.php`/`routes/producer.php`, `messaging.js`, chatty plugin + `velocity-shim.js`, `messages` permission module, and their tests.
- Migration order in one release: create `mail_*` tables → data migration from `tbl_conversation`/`tbl_message`/`tbl_message_attachment` into threads/mails/recipients/states/attachments (legacy "Conversation" threads get a generated subject from the first message excerpt) → drop legacy tables (forward-only migration; documented as irreversible).
- Sidebar: admin "Messages & Ticketing" becomes **Internal Mail** under the existing **Engagement** partition (route `admin.mail.index`, permission module `mails` with `can_view/can_create/can_edit`, seeded for active custom roles). Producer sidebar "Inbox" becomes **Mail** (route `producer.mail.index`).

### Milestones for the implementation plan

1. Mail schema + models + `MailUser` resolver + policies + HTMLPurifier service (TDD).
2. Folder/label/state APIs + bulk actions + search + counts (TDD).
3. Compose/send/reply/reply-all/forward + recipients search + drafts autosave (TDD).
4. Attachments upload/preview/download/ZIP + purge commands (TDD).
5. Real-time events/channels/typing + Telegram jobs + email copies + WhatsApp removal from OTP (TDD).
6. Vue mail client (all components, Quill, fileinput integration, sound, shortcuts, skeleton/empty states) (view/static tests + manual smoke).
7. RTL/bilingual/theme/a11y polish + sidebar menus + permissions seed.
8. Legacy data migration + legacy removal + scheduler + full verification + docs.

## Builder-check resolutions

- **Per-user state model (my call):** every participant (sender included) gets a `mail_user_states` row at send time — sender `sent`, recipients `inbox`, drafts `draft` — and trash purge deletes only trashed state rows older than 30 days, hard-deleting the shared mail row only when no user has any state row left. This matches Gmail's per-user trash semantics and lets senders star/archive/trash their own sent mail. Cost if wrong: none obvious; it is strictly more consistent than deriving Sent, at the price of one extra row per recipient per mail.

## Resolved question

The human partner chose **Option A**: anyone may mail anyone — admins may mail admins and producers, producers may mail admins and producers, and `user` recipients can join later. Cross-type sends keep the Telegram/email rules above (admin→producer: email + Telegram; producer→admin: Telegram); same-type sends are in-app only (no Telegram, no email copy).

## What is left to the builder

- Exact Blade template splits, component names, and reactive store shape.
- Exact validation rules/messages and the HTMLPurifier allowlist details.
- Quill toolbar configuration and signature merge behavior (top vs bottom of reply).
- Snooze UI placement and whether snooze ships in the first release or as a fast-follow (schema ships either way).
- The precise polling interval and typing indicator decay are tunable without changing the design.
- Test names and step granularity are the plan's job, not this document's.
