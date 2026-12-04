# Client Sign-up & New-Account Verification Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add Flutter client sign-up/sign-in where only new accounts verify OTP (email OTP for email, Telegram/WhatsApp for phone), with Laravel endpoints, tests, and a live end-to-end account check.

**Architecture:** Add an explicit `verification_required` flag to `tbl_user` (default 0, so legacy accounts are pre-verified). New `api/client/*` endpoints reuse `OtpService` for hashing/expiry and extend delivery with an email channel via SMTP. Flutter gains a register page and branches login on a server-provided `flow` (`direct` vs `otp`).

**Tech Stack:** Laravel 10 / PHP 8.3+, MySQL, Sanctum, `Mail::` with `.env MAIL_*`; Flutter 3 (Dio, Provider, flutter_locales).

**Spec:** `docs/superpowers/specs/2026-11-28-client-signup-verification-design.md`

## Global Constraints

- Keep `MASHHAD MOVES` branding and local admin credentials untouched.
- All new API routes keep `api.baseurl`, `apipurchasecode`, `apiauthtoken` middleware.
- Never return the OTP code; mask the destination in every response.
- Existing verified/legacy accounts sign in directly with password.
- Web login pages remain out of scope.
- Nothing is committed or pushed unless explicitly asked.

## Review Focus

- Duplicate email/phone during signup → 400 before any user row or OTP is created.
- Wrong password on `/client/login` → 400, no OTP dispatched, no token issued.
- Expired / replayed / over-attempted OTP → rejected with distinct reason strings.
- Unverified account attempting direct login → always OTP flow, never a token.
- Email delivery failure → 400 with `email_delivery_failed`, no false success.

---

### Task 1: Verification flag in the user model

**Files:**
- Create: `database/migrations/2026_11_28_000001_add_verification_required_to_user.php`
- Modify: `app/Models/User.php`
- Modify: `tests/Support/CreatesOtpSchema.php`, `tests/Support/CreatesDeviceSchema.php`

**Interfaces:**
- Produces: `User->verification_required` (int), DB column `tbl_user.verification_required` tinyint default 0.

- [ ] **Step 1: Write the migration**
  `Schema::table('tbl_user', fn($t) => $t->unsignedTinyInteger('verification_required')->default(0));`
  Down drops the column. Run `php artisan migrate --force`; assert existing rows have 0.

- [ ] **Step 2: Add the cast and update test schemas**
  Add `'verification_required' => 'integer'` to `User::$casts`; add the column to both test schema traits with default 0.

- [ ] **Step 3: Verify**
  Run `php vendor/bin/phpunit --no-coverage tests/Feature/MessagingOtpAuthTest.php` → PASS.

### Task 2: Email OTP delivery

**Files:**
- Modify: `config/otp.php` (add `email` to channels)
- Create: `app/Mail/OtpMail.php`, `resources/views/mail/otp.blade.php`
- Modify: `app/Services/OtpGatewayService.php`

**Interfaces:**
- Produces: `OtpGatewayService::send('email', $destination, $code): array{ok:bool,error?:string}`; `emailEnabled(): bool`.

- [ ] **Step 1: Write failing test** in `tests/Feature/ClientAuthTest.php`: with `MAIL_MAILER=array`, `send('email', ...)` yields `['ok'=>true]` and `Mail::assertSent(OtpMail::class)` and the mail body contains the code. Run → FAIL (class missing).

- [ ] **Step 2: Implement** the Mailable (subject from `App_Name()`, view `mail.otp` with `code` + expiry minutes), the view, and the `email` branch using `Mail::to($to)->send(...)`, with no raw secrets in logs.

- [ ] **Step 3: Run test → PASS.**

### Task 3: Client auth API

**Files:**
- Create: `app/Http/Controllers/Api/ClientAuthController.php`
- Modify: `routes/api.php`

**Interfaces:**
- Consumes: `OtpService::begin/verify/resend/throttle`, `OtpGatewayService::send/resolveChannel/emailEnabled`, `User->verification_required`.
- Produces:
  - `GET api/client/config` → `{status, telegram_enabled, whatsapp_enabled, email_enabled, default_otp_channel}`
  - `POST api/client/signup` params `full_name, identifier, password, password_confirmation, otp_channel?, device_name?, device_type?, device_token?, device_id?` → `{status, message, result:{flow:'otp', session, channel, masked_destination, expires_in}}`
  - `POST api/client/login` params `login, password, otp_channel?, device_*` → `{status, flow:'direct'|'otp', result:[user...] | {session,...}}`
  - `POST api/client/resend` params `session` → session envelope
  - `POST api/client/verify` params `session, otp, device_*` → `{status, result:[user with access_token]}`

- [ ] **Step 1: Write failing tests** in `tests/Feature/ClientAuthTest.php` covering: signup with email sets flag and dispatches email OTP; signup with phone dispatches Telegram; duplicate identifier rejected; login of verified user returns direct token with no OTP; login of unverified user returns OTP session; verify clears flag and returns token; replay rejected.
- [ ] **Step 2: Run → FAIL (route/controller missing).**
- [ ] **Step 3: Implement the controller and routes**, reusing `Common::API_Response` shapes and `Device_Sync::firstOrCreate`. Set `verification_required=1` only in signup; clear it in verify.
- [ ] **Step 4: Run → PASS.**

### Task 4: Flutter API + provider

**Files:**
- Modify: `lib/webservice/apiservices.dart`, `lib/provider/generalprovider.dart`, `lib/model/messagingotpmodel.dart`

**Interfaces:**
- Produces: `ApiService.clientConfig()`, `clientSignup(...)`, `clientLogin(...)`, `clientResend(session)`, `clientVerify(...)`; provider `clientConfigModel`, `clientSignupModel`, `clientLoginModel`, `clientVerifyModel`, `clientResendModel` with `loadingClientAuth` flag. `MessagingOtpSession` gains `flow` (`direct`/`otp`).

- [ ] **Step 1: Write failing Dart test** in `test/messaging_otp_test.dart` asserting `MessagingOtpSession.fromJson({'result':{'flow':'direct'}}).isDirect` is true and `isSuccess` remains false without a session. Run → FAIL.
- [ ] **Step 2: Add model fields and API/provider wrappers** following existing `messaging*` patterns; `optHeaders` unchanged.
- [ ] **Step 3: Run `flutter test test/messaging_otp_test.dart` → PASS.**

### Task 5: Flutter Sign-up page

**Files:** Create `lib/pages/register.dart`; modify `assets/locales/*.json` (all 16).

**Interfaces:**
- Produces: `Register` widget with full name, email-or-phone, password, confirm password, channel chips for phone, Sign-in link; calls `generalProvider.clientSignup(...)` and navigates to `OTPVerify.messaging(...)`.

- [ ] **Step 1: Add locale keys** (`signup_title`, `confirm_password`, `password_mismatch`, `account_created_verify`, `send_code_to_email`, etc.) to every locale file.
- [ ] **Step 2: Build the page** reusing `MyText`, `Utils.setGradLTRBGWithBorder`, `edtShadowColor`, `LoadingOverlay`, `Utils.showSnackbar`.
- [ ] **Step 3: Verify `flutter analyze` has no errors in the new file and `flutter test` passes.**

### Task 6: Flutter Sign-in branching + email OTP UI

**Files:** Modify `lib/pages/loginsocial.dart`, `lib/pages/otpverify.dart`

- [ ] **Step 1: In `_handlePasswordLogin`, call `clientLogin`**; if `flow=='direct'`, `saveUserCreds` with returned user/access_token and `Utils.redirectToMainPage`; if `flow=='otp'`, navigate to `OTPVerify.messaging`. Add a Sign-up link near the login button.
- [ ] **Step 2: In `otpverify.dart`, handle `channel=='email'`** with `Icons.mail_outline`, locale label `otp_via_email`, and no Telegram/WhatsApp badge.
- [ ] **Step 3: Verify `flutter analyze` clean for touched files; `flutter test` PASS.**

### Task 7: End-to-end live verification

- [ ] **Step 1: Run the full suites**: `php vendor/bin/phpunit --no-coverage` and `flutter test`.
- [ ] **Step 2: Create a real test account through the new Flutter signup path against the local API** (curl with the same payloads), capture the OTP, verify it, then sign in with the same credentials and confirm the direct flow. Check Laravel logs for errors.
- [ ] **Step 3: Clean up only the test account and OTP rows created for the check.**
