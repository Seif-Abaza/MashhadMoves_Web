# Device identity & pairing — security documentation

## Components
| Component | Purpose |
|---|---|
| `config/devices.php` | Central limits, pairing TTL/code length/attempts |
| `app/Services/DeviceIdentityService.php` | Registration, fingerprinting, key rotation |
| `app/Services/DeviceLimitService.php` | Atomic, subscription-aware limits |
| `app/Services/PairingService.php` | QR + manual-code challenge lifecycle |
| `app/Services/DeviceRevocationService.php` | Immediate server-side revocation |
| `app/Services/SecurityNotificationService.php` | Targeted, auditable notifications |
| `app/Http/Middleware/DeviceTokenGuard.php` | Per-request device token validation |
| `app/Http/Controllers/Admin/DeviceAnalyticsController.php` | Real-record analytics |
| Flutter `lib/core/security/` | Keypair, secure storage, pairing-code helpers |

## Endpoints (v2)
- `POST /api/v2/pairing/challenge` — TV creates challenge.
- `POST /api/v2/pairing/status` — TV polls with challenge secret.
- `GET /api/v2/pairing/describe` — authenticated confirmation details.
- `POST /api/v2/pairing/lookup` — manual-code lookup (authenticated).
- `POST /api/v2/pairing/approve` / `approve-code` / `reject`.
- `POST /api/v2/device/register`, `GET /api/v2/device/list`,
  `POST /api/v2/device/revoke`, `POST /api/v2/device/logout-all`,
  `POST /api/v2/device/rotate-key` (requires `X-Device-Token`).

## Trust model summary
Installation UUID identifies the app installation; an RSA keypair stores
private material in platform secure storage; the server stores only public
key fingerprints and issues an HMAC device token. Revocation works by token
version bumps, not by waiting for expiry. See ADR-009 / ADR-010.

## Limitations
1. Legacy app endpoints still authenticate with a single global `API_TOKEN`
   and accept caller-supplied `user_id`; only the new v2 endpoints have per-user
   Sanctum auth and device-token validation.
2. `flutter_secure_storage` uses the platform keystore/keychain but keys are
   generated in Dart, not as non-exportable hardware keys. Hardware attestation
   is not implemented.
3. TV pairing uses a server-derived public-key placeholder (secure fallback),
   since TV platforms often cannot expose a hardware-backed keypair.
4. FCM push delivery is best-effort; `tbl_notification_delivery` records the
   outcome. In-app rows are durable.
5. Notification rows for security events are targeted through
   `tbl_user_notification`; the legacy `get_notification` endpoint still reads
   global `producer_id=0` rows, so wiring the new targeted inbox into that
   endpoint is future work.
6. Device limits are enforced atomically in `DeviceLimitService`; the legacy
   `login` path still uses its older package-based check and will be migrated.

## Test commands
```bash
php vendor/bin/phpunit --no-coverage --filter DeviceSecurityTest
cd MobileAndTv/MashhadMoves && flutter test test/device_security_test.dart
```
