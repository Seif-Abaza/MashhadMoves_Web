# Email/Phone + Password Login with Telegram/WhatsApp OTP

## Backend
1. Migration: `tbl_general_setting` rows for telegram_bot_token, telegram_api_url,
   telegram_enabled, whatsapp_api_url, whatsapp_token, whatsapp_phone_number_id,
   whatsapp_enabled, default_otp_channel. Plus `tbl_user_otp` (code hash, expiry,
   attempts, channel, session token) and `tbl_user` OTP session columns if needed.
2. `config/otp.php` — channel registry, OTP length/TTL/attempts/rate limits.
3. `App\Models\UserOtp` model + `OtpService` (generate/hash/verify/consume),
   `TelegramOtpGateway` + `WhatsAppOtpGateway` via `Http::` with timeouts.
4. `Api\AuthOtpController` — login (email|phone + password + optional otp_channel),
   send/verify/resend, public config endpoint. Routes under legacy middleware group.
5. `AppSettingController::saveMessaging()` + route + admin tab and fields; mask
   secrets in demo; filter secrets from `general_setting` API response.
6. Feature tests with Http::fake.

## Flutter
1. `ApiService` methods: loginWithPasswordOtp, sendOtp, verifyOtp, resendOtp,
   otpChannels; `GeneralProvider` wrappers.
2. `loginsocial.dart`: email/phone + password form, mode detection, channel
   selector reusing `_buildMethodOption` pattern; navigate to OTPVerify with
   identifier/channel/session.
3. `otpverify.dart`: channel-aware UI, server verify/resend with countdown,
   saveUserCreds + redirect.
4. Locale keys in en/ar; web mirrors optional (report if not done).

## Constraints
Preserve existing Firebase OTP flow and social login; new endpoints are additive.
No secrets in API responses; OTP never returned to client.
