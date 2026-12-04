# ADR-011: Email/Phone + Password login with Telegram/WhatsApp OTP

- Status: Accepted
- Date: 2026-11-27

## Context

The mobile app only offered a phone number field backed by client-side Firebase
SMS OTP. The admin had no control over OTP delivery, no way to choose a
messaging channel, and no server-side verification of a password credential.

## Decision

Add an additive server-side auth flow alongside the existing Firebase and
social login paths:

1. Admin settings (`App Setting → OTP Gateways`) store Telegram and WhatsApp
   credentials plus per-channel enable flags and a default delivery method:
   `telegram`, `whatsapp`, or `user_choice`.
2. `POST api/messaging/login` accepts `login` (email **or** phone), `password`
   and optional `otp_channel`. It verifies the password, creates a hashed OTP
   record with expiry, dispatches through the selected gateway and returns only
   a session handle, the channel and a masked destination. The OTP is never
   returned to the client.
3. `POST api/messaging/verify` verifies the code (attempt-limited,
   replay-protected, expiring), writes the device sync row, and returns the
   user record plus a Sanctum personal access token.
4. `POST api/messaging/resend` rotates the session after a server-enforced
   cooldown. `GET api/messaging/config` is public (within the existing
   Api-Token middleware group) so the app can render only enabled channels.
5. Gateway credentials are filtered out of `api/general_setting`; admin demo
   mode masks them in the settings form.

## Gateway destination semantics

The gateway receives the login identifier as the destination. For WhatsApp
Cloud API this is the phone number in E.164 form; for a raw Telegram Bot API
integration it must be a Telegram chat ID. Deployments using email logins with
Telegram must either map the account to a chat ID in their gateway adapter or
configure a messaging provider that accepts phone/email as an alias.

## Consequences

- No secrets or OTP values leave the server; brute force is bounded by code
  attempts, resend cooldown and per-identifier rate limiting.
- Existing Firebase phone login and Google/Apple sign-in remain untouched.
- Web login pages (`lib/webpages/webloginsocial.dart`,
  `webotpverify.dart`) still use the original flow; they were not in scope.
- A per-user Sanctum token is now issued on messaging OTP success and stored
  by `Utils.saveUserCreds`, enabling v2 device endpoints without the shared
  global `API_TOKEN`.
