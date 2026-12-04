# ADR-010: TV pairing protocol (QR + short code)

## Status
Accepted

## Date
2026-11-26

## Context
The legacy pairing used a 4-digit code created with `rand()` and a `tv_login`
endpoint that accepted any `user_id` with any pending code, with no expiry,
rate limit or authenticated approval.

## Decision
- A TV creates a `PairingChallenge`: a 32-byte CSPRNG challenge plus a 6-digit
  code. Only SHA-256 hashes are stored. TTL (default 5 min), attempt counter
  and status are stored server-side.
- The TV displays both a QR (`challenge|code`) and the short code.
- The mobile user scans the QR or enters the code manually.
- **Both paths require** `auth:sanctum` (an authenticated user), a full
  confirmation payload (brand, device name, platform, code, expiry) and an
  explicit approve action plus a code comparison.
- Approval is atomic (`lockForUpdate`), one-time (status transition),
  replay-protected (409 on reuse), cross-account protected (403), expiring
  (410) and rate-limited (429 after N attempts).
- Backend confirmation happens before any device token is issued.
- Rejection is recorded as an audit event; security notifications are sent on
  successful pairing.

## Alternatives considered
- **Code-only approval**: rejected — the addendum forbids treating possession
  of a code as sufficient authorisation.
- **QR-only approval**: rejected — the user must compare the code shown on the
  TV with the phone.

## Consequences
- New endpoints under `/api/v2/pairing/*` and `tbl_pairing_challenge`.
- Flutter screens: `TvPairingScanner`, `PairingApprovalScreen`,
  `ManualPairingScreen`.
- Tests cover replay, expiry, wrong code, cross-account and authenticated
  approval (`tests/Feature/DeviceSecurityTest.php`).
