# Messaging operations (Admin ↔ Producer)

## Runtime components

- Laravel app (PHP 8.5 / Laravel 10 / MySQL `dt_live`).
- Laravel Reverb for WebSockets, consumed by Laravel Echo + pusher-js in both admin and producer layouts.
- Telegram Bot API for bidirectional message copies.
- Local static plugins: `public/assets/plugins/chatty/` and `public/assets/plugins/fileinput/`, plus `public/assets/js/messaging.js` and `velocity-shim.js`. No build step or CDN is needed for the plugins.

## First-time setup

1. Install dependencies: `composer install` (Reverb and pusher packages are already in `composer.lock`).
2. Set these keys in `.env` (placeholder values are in `.env.example`):

   ```
   BROADCAST_DRIVER=reverb
   REVERB_APP_ID=...
   REVERB_APP_KEY=...
   REVERB_APP_SECRET=...
   REVERB_HOST=127.0.0.1
   REVERB_PORT=8081
   REVERB_SERVER_PORT=8081
   REVERB_SCHEME=http
   REVERB_TIMEOUT=2
   REVERB_CONNECT_TIMEOUT=1
   MIX_REVERB_APP_KEY="${REVERB_APP_KEY}"
   MIX_REVERB_HOST="${REVERB_HOST}"
   MIX_REVERB_PORT="${REVERB_PORT}"
   MIX_REVERB_SCHEME="${REVERB_SCHEME}"
   ```

3. Run `php artisan migrate --force`. This creates `tbl_conversation`, `tbl_message`, `tbl_message_attachment`, and adds `tbl_producer.telegram_id`.
4. Run `php artisan config:clear && php artisan view:clear`.
5. Start Reverb under Supervisor, for example:
   `php artisan reverb:start --host=127.0.0.1 --port=8081` (match `REVERB_SERVER_PORT`). The Supervisor program should restart on failure and write stdout/stderr to a log file.
6. Ensure the web server can read `public/assets/sound/message.mp3`. Browsers require one user click/keydown before the sound can play; `messaging.js` primes the audio on the first gesture.

## Telegram configuration

1. In `/admin/app-setting#otp`, set **Telegram Bot Token**, **Telegram User ID** (the numeric admin chat ID), **Bot Name** (default `@mashhad_movies_bot`), and the Bot API base URL. `saveMessaging()` encrypts the token at rest and sets `telegram_token_encrypted=1`.
2. A producer sets their own numeric **Telegram ID** at their profile page. It must be the numeric chat ID from a bot such as `@userinfobot`; `@username` values are rejected because the Bot API cannot DM an arbitrary username.
3. Producer → admin messages send a Telegram alert to the configured admin chat with the producer name/id/email, message excerpt, attachment count, and a signed admin thread link.
4. Admin → producer messages keep the queued producer email and, when `telegram_id` is set, also send a Telegram copy with the message excerpt, attachment count, and a signed producer inbox link.
5. Telegram message-alert sends do **not** retry and never rethrow into the HTTP request. Failures are logged as `telegram_alert_failed` without secrets. OTP Telegram delivery keeps its own retry behaviour and reads the token through `TelegramSettingService`, so encrypted tokens still work.

## Real-time and fallback

- Both portals subscribe to `private-conversation.{id}` when `window.Echo` is available. New messages update the Chatty thread, unread badges (`data-message-unread`), a Toastr notification, and the sound alert.
- `window.MessagingPolling.start()` runs every 10 seconds. It always refreshes unread counts; when Echo is not connected it also calls `poll?after_id=<lastId>` on the active thread and appends new messages.
- Duplicate messages are ignored by message id, so Echo and polling can overlap safely.
- If the Reverb server is down, message creation and read receipts still succeed. `MessageBroadcastService` catches `BroadcastException`, logs `message_broadcast_failed` without secrets, and lets the 10s polling fallback deliver new messages. Pusher connects with a 1s `connect_timeout` and 2s request `timeout` so a dead server fails fast. For a local setup without WebSockets, set `BROADCAST_DRIVER=log`; polling still works.

## Attachments and security

- Multiple files are styled with the local file-input plugin. Previews use `URL.createObjectURL` and are revoked on change, clear, or send.
- Uploads are validated by MIME, extension, size (20 MB each, 10 files), and byte signature. A `.php` payload renamed `.png` is rejected.
- Files are stored as UUID names under `storage/app/private/message-attachments/` and served only through signed, policy-guarded download routes. Conversation and message policies prevent producers from reading other producers' threads or attachments.
- Message bodies are escaped before being handed to Chatty; live Echo/poll text uses `textContent`, never `innerHTML`.
