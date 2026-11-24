# Android local HTTPS playback (debug builds)

The studio's HLS master playlists contain absolute `https://192.168.1.7/ipfs/{cid}`
URIs signed by the local mkcert development CA. Android's ExoPlayer does not
trust that CA by default, producing:

```
CertPathValidatorException: Trust anchor for certification path not found
```

## What is configured

- `android/app/src/main/res/raw/mkcert_root_ca.pem` — the public development CA
  (no private key), copied from `studio/app/certs/mkcert-rootCA.pem`.
- `android/app/src/main/res/xml/network_security_config.xml` — trusts the
  system CAs for all builds and adds the bundled CA **only in `debug-overrides`**.
- `AndroidManifest.xml` references the config via `android:networkSecurityConfig`.

Install the newly built debug APK and replay the video; the IPFS segments should
now load. Release builds intentionally do **not** trust the development CA.
For release, serve the gateway with a publicly trusted certificate (or install
your real CA in the app via the same network-security mechanism).

Cleartext HTTP is still permitted for the local Laravel API/base URL.
