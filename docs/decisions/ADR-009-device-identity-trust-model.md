# ADR-009: Device identity & cryptographic trust model

## Status
Accepted

## Date
2026-11-26

## Context
The legacy app identified devices with a client-supplied UUID and FCM token.
Neither proves device identity: any client could claim any `device_id`, and
`logout_device_sync` / `add_remove_kids_mode` authorised on caller-supplied
IDs (IDOR). TV pairing bound any 4-digit code to any `user_id`.

## Decision
- **Installation identity**: a UUID v4 generated on first launch and stored in
  `flutter_secure_storage` (Keystore/Keychain-backed where available).
- **Cryptographic identity**: an RSA-2048 keypair is generated on-device; the
  private key is stored in secure storage and never transmitted. The server
  stores the public key plus a SHA-256 fingerprint — never a hardware ID as
  proof of identity.
- **Server token**: the registry issues an HMAC-signed, self-describing device
  token embedding user id, device id, device token version, registry id and
  user token version. `DeviceTokenGuard` verifies the signature and compares
  every version against live database rows on each request.
- **Fallback**: platforms without hardware-backed key generation use the same
  secure-storage keypair path; TV pairing uses a server-derived public-key
  placeholder. This is an identity marker only — never authorisation.
- **Revocation**: bumping `token_version` (device) or the user's
  `token_version` (global logout) invalidates tokens immediately, without
  relying on JWT expiry.

## Alternatives considered
- **Hardware IDs only**: rejected — spoofable, privacy-invasive, not portable.
- **Static shared secret**: rejected — no per-device revocation.
- **JWT only**: rejected — expiry alone cannot revoke early.

## Consequences
- `flutter_secure_storage`, `pointycastle`, `mobile_scanner` added to the
  Flutter app.
- Legacy API endpoints still use the global `API_TOKEN`; the new v2 endpoints
  require Sanctum user auth plus the device token. Migrating legacy endpoints
  is future work.
- Keystore/Keychain storage is not the same as non-exportable hardware keys;
  true hardware attestation is a platform-specific extension and is documented
  as a limitation (ADR-009 limitations section in the security README).
