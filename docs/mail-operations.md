# Internal Mail Operations

The internal mail system replaces the old conversation/message module in both
the Admin Panel and the Producer Portal. It is a self-contained webmail client
(folders, threads, drafts, labels, attachments) backed by the `mail_*` tables.

## Feature overview

- Three-pane mailbox: folder tree, conversation list, conversation reader.
- Folders: Inbox, Starred, Important, Snoozed, Sent, Drafts, Archive, Spam,
  Trash. Trash is restorable and purged after 30 days.
- Composing: To/CC/BCC autocomplete, subject, priority, read receipts,
  rich text (Quill 2), signatures, multi-file attachments with upload progress.
- Replies, reply-all and forwarding keep one thread.
- Thread attachments can be downloaded individually or as one ZIP built by a
  queued job.
- Anyone may mail anyone. Admin↔producer mail also fans out to Telegram (and
  queued email for producers); admin↔admin and producer↔producer stay in-app.

## Front-end assets

The mail client is intentionally CDN-only so no Vite/Mix build step is needed:

- Vue 3 global build (`https://cdn.jsdelivr.net/npm/vue@3/dist/vue.global.prod.js`)
- Quill 2 (`https://cdn.jsdelivr.net/npm/quill@2/dist/quill.js`)
- `public/assets/js/mail-app.js`
- `public/assets/css/mail.css`

The shared markup lives in `resources/views/partials/mail/app.blade.php` and is
included by `resources/views/admin/mail/index.blade.php` and
`resources/views/producer/mail/index.blade.php`. Both layouts must keep loading
jQuery (for the fileinput plugin) and Laravel Echo.

## Real-time (Reverb) and polling fallback

The layouts start Laravel Echo against Reverb:

- WebSocket host/port: `REVERB_HOST` / `REVERB_PORT` (local default `8081`).
- Start the server with `php artisan reverb:start`.
- Private channels:
  - `mail.{type}.{id}` — new-mail notifications for a signed-in account.
  - `mail-thread.{threadId}` — typing indicators for thread participants.
- Broadcast authentication is defined in `routes/channels.php`; only thread
  participants may listen to a thread channel.

When Reverb is down the client silently falls back to polling every 10 seconds
(unread count and conversation refresh) so the mailbox stays usable. Typing
indicators are best-effort and never block sending.

### Queue

Telegram alerts, email notifications, ZIP builds and attachment processing are
queued. Run a worker in production:

```bash
php artisan queue:work --tries=3
```

## Telegram and email

Admin settings (`/admin/app-setting#otp`) configure:

- `telegram_enabled`
- `telegram_bot_token` (encrypted at rest)
- `telegram_api_url`
- the admin `telegram_id` that receives producer mail

Producer profiles keep a validated numeric `telegram_id`. When an admin mails a
producer, the system queues a Telegram alert (if the producer has an id) and an
email (if the producer has an address). Producer→admin mail alerts the admin
`telegram_id` once per message.

The old WhatsApp OTP channel has been removed. OTP delivery now supports email
and Telegram only.

## Retention commands

Both commands are registered on the scheduler (`app/Console/Kernel.php`) and can
be run manually:

```bash
# Permanently delete the caller's Trash rows older than 30 days.
php artisan mail:purge-trash

# Remove attachments and ZIPs that are no longer referenced by any mail.
php artisan mail:purge-orphans
```

`mail:purge-trashed` only deletes per-user state rows; a mail row is hard-deleted
once no state rows remain.

## Bilingual and theme support

- `resources/lang/en/label.php` and `resources/lang/ar/label.php` carry all mail
  labels (`internal_mail`, `compose`, `drafts`, `seen_at`, …).
- The partial sets `dir="rtl"` when the locale is Arabic and the stylesheet uses
  logical properties (`margin-inline`, `padding-inline`, `inset-inline`) so the
  layout mirrors automatically.
- Colours come from the shared `--mm-*` tokens, so dark and light themes work
  without a separate stylesheet.

## Rebuilding after a deploy

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan queue:restart
php artisan reverb:start   # or supervise it with systemd/supervisor
```

The mail migrations are `2026_12_04_200001_create_mail_tables.php`,
`2026_12_04_200002_migrate_legacy_messages_to_mail.php` and
`2026_12_04_200003_drop_legacy_messaging_tables.php`. The legacy tables are
dropped after their data is copied into the mail schema; this step is
forward-only.
