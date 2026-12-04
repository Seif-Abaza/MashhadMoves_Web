# Client Sign-up + New-Account OTP Verification — Design

## Intent

The Flutter client needs real client registration (sign-up) alongside sign-in.
A brand-new account must prove control of its email or phone before it can be
used: email accounts receive an OTP by email, phone accounts receive an OTP via
Telegram or WhatsApp. Existing verified accounts sign in with password only.

## Decisions (approved by partner)

- **Explicit flag:** `tbl_user.verification_required` (tinyint, default 0).
  Only the new signup endpoint sets it to 1.
- **Legacy accounts are already verified** — the migration backfills 0 for all
  existing rows, so `POST api/register` users and demo-cloned users sign in
  directly.
- **MAIL_\* in `.env` is configured by the partner** and is the delivery path
  for email OTP. Admin `tbl_smtp_setting` remains untouched.
- The partner asked for an end-to-end test account created and exercised from
  Flutter against Laravel.
- Web login pages stay out of scope (as in ADR-011).

## Goals

1. Flutter Sign-in: email-or-phone + password; verified accounts go directly
   into the app, new accounts go to OTP verification.
2. Flutter Sign-up: full name, email-or-phone, password, confirm password;
   phone accounts choose Telegram/WhatsApp from admin-enabled channels.
3. Laravel: signup endpoint creates the user with `verification_required=1`,
   dispatches the correct OTP channel, and exposes verification state.
4. Laravel login returns either a direct user + token or an OTP session.
5. Email OTP uses SMTP; phone OTP reuses `OtpGatewayService`.

## Non-goals

- No changes to admin user management, producer auth, or web login pages.
- No password reset flow.
- No change to the admin OTP Gateways tab beyond an optional read-only note.

## Approach

Additive endpoints next to the existing messaging group, reusing `OtpService`
and `OtpGatewayService`:

- `POST api/client/signup` — validates `full_name`, `identifier`,
  `password`, `password_confirmation`, optional `otp_channel`, device fields.
  Detects email vs phone, creates `tbl_user` with
  `verification_required=1`, issues OTP via `email` or the chosen
  Telegram/WhatsApp gateway, returns session + channel + masked destination.
- `POST api/client/login` — verifies password, then:
  - `verification_required=0` → device sync + user + Sanctum token (`direct`).
  - `verification_required=1` → dispatch OTP and return a session (`otp`).
- `POST api/client/verify` — verifies code, clears
  `verification_required`, returns user + token.
- `POST api/client/resend` and `GET api/client/config` mirror the existing
  messaging endpoints; `config` also reports `email_enabled` (SMTP configured).

Email OTP gets a small dedicated Mailable/view under `resources/views/mail/`.
The code is hashed by `OtpService`; the channel registry is extended with
`email`. `MessagingAuthController` remains unchanged for backwards
compatibility.

## Flutter changes

- New `lib/pages/register.dart` (Sign-up) with the app's existing gold/dark
  styling, reusing `MyText`, `Utils.showSnackbar`, `LoadingOverlay`.
- `loginsocial.dart`: add a "Sign up" link, and branch on the login response
  (`direct` → save creds + redirect; `otp` → `OTPVerify.messaging`).
- `otpverify.dart`: support `channel == 'email'` with an email icon/label and
  the same resend/verify logic.
- `ApiService` + `GeneralProvider`: signup/login/resend/verify wrappers.
- Locale keys mirrored across all `assets/locales/*.json`.

## Constraints / notes

- Keep `API_TOKEN` middleware; inherit the `api` throttle group.
- Never return the OTP code; mask the destination.
- Secrets stay server-side; `general_setting` already filters gateway tokens.
- Tests use `MAIL_MAILER=array` from `phpunit.xml`, so no real mail leaves CI.
