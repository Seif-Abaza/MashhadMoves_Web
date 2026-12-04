# ADR-012: Client sign-up with new-account OTP verification

- Status: Accepted
- Date: 2026-11-28

## Context

The Flutter client had sign-in but no sign-up screen. `POST api/register`
existed but created immediately usable accounts and sent no verification. The
partner wants new clients to prove control of their email or phone before the
account can be used.

## Decision

- Add `tbl_user.verification_required` (tinyint, default 0). All pre-existing
  accounts are treated as verified by the migration backfill.
- New `api/client/*` endpoints:
  - `signup` creates an account with `verification_required=1` and sends an
    email OTP (SMTP, `MAIL_*` in `.env`) for email identifiers, or a
    Telegram/WhatsApp OTP for phone identifiers.
  - `login` returns `{flow:'direct'}` + Sanctum token for verified accounts,
    `{flow:'otp'}` + session for new ones.
  - `verify` validates the code, clears the flag and returns the user + token.
  - `resend` and `config` mirror the earlier messaging endpoints.
- `OtpService` hashes codes; delivery failures roll back the newly created
  account so the user can retry signup.
- Flutter gains `lib/pages/register.dart`, login branching, and an email
  variant of the OTP screen.

## Consequences

- Existing users are unaffected and continue to log in with password only.
- Email OTP depends on SMTP being configured; `client/config` only advertises
  the email channel when a real host and from-address are present.
- Response errors use HTTP 200 with a JSON `status` field, matching the
  legacy API envelope used throughout this app.
- Web login pages remain on the original Firebase flow.

## Rate limiting follow-up (2026-11-28)

An HTTP 429 observed during Flutter sign-up came from the route-level
`throttle:5` middleware on `client/signup`, not from the OTP service (which
returns HTTP 200 with a JSON `status`). The per-route throttles on
`client/signup`, `client/login` and `client/resend` were removed; abuse is now
bounded by the global `api` throttle (60/min) and `OtpService`'s per-identifier
limiter. `/client/verify` keeps a 15/min throttle so its per-code attempt
limit is still observable. Flutter maps any remaining HTTP 429 to the
localised `too_many_requests` message instead of dumping a DioException.

## UI placement follow-up (2026-11-28)

The Telegram/WhatsApp selector was removed from the login screen entirely.
Sign-in sends no `otp_channel`; Laravel resolves the admin's default gateway.
The selector exists only on the sign-up screen, and only while the identifier
starts with `+` (international phone format). Email sign-ups always use the
email OTP channel. The rule is implemented as the pure helper
`requiresMessagingChannel()` in `lib/utils/login_identifier.dart`.

## Email-only sign-up / Pinput fix (2026-11-28)

Sign-up now accepts an email address only and always sends the verification
code by email. The Telegram/WhatsApp selector was removed from both screens;
`isSignupEmail()` in `lib/utils/login_identifier.dart` enforces the rule, and
the OTP screen shows only the email channel.

The "No Material widget found" debug error on the OTP screen was caused by
`pinput 7.0.0`, which imports the third-party `material_ui` fork; its
`debugCheckHasMaterial` looks for `material_ui.Material` while the app uses
Flutter's `Material` from `Scaffold`. Pinned `pinput` to `6.0.2`, which uses
`package:flutter/material.dart`; a widget test reproduces the original
failure and now passes.
