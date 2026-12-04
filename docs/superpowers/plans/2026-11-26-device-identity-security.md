# Advanced Identity & Device Security — Implementation Plan

## Scope
Laravel backend (`/var/www/admin_panel`) + Flutter app (`MobileAndTv/MashhadMoves`).
Only new files plus targeted edits; preserve all existing uncommitted user changes.

## Trust model
- Device identity = client-generated UUID + server-issued device token + optional
  hardware-backed keypair. Hardware IDs are never proof of identity alone.
- Private keys live in Android Keystore / iOS Keychain via `flutter_secure_storage`;
  fallback = encrypted blob in secure storage with an app-scoped key.
- Server stores only public keys + SHA-256 fingerprints; derives all trust from
  registered device records and per-device token versions.

## Backend layers
1. Migrations (guarded): device_identity columns on `tbl_device_sync`,
   `tbl_pairing_challenge`, `tbl_device_event`, `tbl_user_notification`,
   `tbl_notification_delivery`, user security timestamps/token version.
2. `config/devices.php`: limits, pairing TTL/code length/attempts, rate limits.
3. Models: `DeviceIdentity`, `PairingChallenge`, `DeviceEvent`, `UserNotification`,
   `NotificationDelivery`; extend `Device_Sync`/`User` via new models (no edits).
4. Services: `DeviceIdentityService`, `PairingService`, `DeviceLimitService`,
   `SecurityNotificationService`, `DeviceRevocationService`.
5. Controllers: `Api\DeviceSecurityController` (v2, authenticated), extend pairing.
6. Middleware: `DeviceTokenGuard` (validates device token + registry status +
   user token version) applied to new v2 routes.
7. Admin: `Admin\DeviceAnalyticsController` + view + sidebar + permissions + labels.
8. Tests: `tests/Feature/DeviceSecurityTest.php` (schema created in test).

## Flutter layers
1. Add `flutter_secure_storage` dependency.
2. `lib/core/security/device_identity.dart` — keypair creation/rotation, secure
   storage, fallback, public key export.
3. `lib/core/security/secure_device_token.dart` — store server-issued token securely.
4. `lib/pages/pairing_approval.dart` — QR scan confirmation (branding, device
   name, platform, code, expiry, approve/reject).
5. `lib/pages/manual_pairing_code.dart` — human-readable code entry.
6. `ApiService` additions for v2 endpoints; send `X-Device-Token`.
7. Settings/Profile integration + routes + locale keys.
8. Flutter tests for identity + pairing widgets.

## Docs
ADR-009 (device trust model), ADR-010 (pairing protocol), security README section,
limitations (no hardware attestation API on all platforms, global API token still
present for legacy endpoints, JWT not used — token-version revocation instead).

## Acceptance mapping
1 identity, 2 manual code, 3 analytics, 4 notifications, 5 limits, 6 QR anti-spoof,
7 revocation, 8 tests/docs — each implemented and verified.
