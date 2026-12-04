# Session checkpoint — TV / Samsung SeifTV (2026-11-25)

## Goal
Golden Cinema TV design verified on both the Android TV emulator and the real Samsung TV at `192.168.1.12`.

## Completed
- Android TV emulator `Television_1080p_x64` (1080p/4K canvas): TV home, gold-pill sidebar, Arabic Amiri hero, 16:9 cards, D-pad focus/OK/Back, OK pause/resume, HLS playback + seek verified. Fullscreen restored after exiting the player (`OrientationManager` keeps TVs landscape).
- Mobile (moto e14): new Golden Cinema home, 4-tab gold active bottom bar, cards/categories/promo, Arabic "شاهد الآن", vector logo splash/launcher icon verified.
- Flutter: `flutter test` 37/37 pass (last full run); `flutter analyze` no errors/warnings; debug APK built and installed on phone + TV emulator.
- New design system under `lib/core/` and screens under `lib/features/`; production `lib/main.dart` restored (a stray edit had replaced it with a demo app) and only themed through `buildMashhadTheme()`.

## Samsung TV status (important)
- `192.168.1.12` = Samsung Tizen TV, model `UA55CU7000UXEG`. It is **not** Android TV; ADB does not work (no ADB port), Bluetooth ADB does not exist.
- A separate Flutter-web preview entry was added: `lib/tv_preview.dart` (`flutter build web -t lib/tv_preview.dart`).
- Packaged as Tizen web app (`tizen_preview/config.xml`, `tool/package_tizen_preview.sh`), signed with local author cert `mashhad01`, package id `mashhad01.MashhadMoves`.
- **Install fails on the TV** with `install failed[118, -4] Operation not allowed : Load archive info fail` — reproduced even with a 190 KB minimal widget, corrected 10-char package id, full TV manifest, new certificate, and Developer Mode popup open. This is a TV-side policy; a Samsung DUID certificate / Device Manager "Permit to install applications" would be needed.
- `sdb install` only pushes the file and does NOT register the app — do not claim installation based on that output.
- **Working visual check**: preview served over LAN at `http://192.168.1.7:8123/index.html` and opened in SeifTV's browser; user confirmed "Golden TV design visible". Server was left running in background.

## Tooling installed
- Tizen CLI SDK 10.0 at `~/tizen-studio` (`sdb`, `tizen`, `tz`), data at `~/tizen-studio-data`, author profiles `mashhad` and `mashhad01`.
- Samsung TV Developer Mode is ON with host IP `192.168.1.7`; `sdb connect 192.168.1.12:26101` works.
- Built widget: `MobileAndTv/MashhadMoves/build/mashhadmovespreview.wgt` (signed, 58 MB) — ready if install permission is granted.

## Files / docs
- Spec: `docs/superpowers/specs/2026-11-25-seiftv-visual-preview-design.md`
- Plan: `docs/superpowers/plans/2026-11-25-seiftv-web-preview.md`
- Ledger: `.superpowers/sdd/2026-11-25-seiftv-web-preview/progress.md` (kept because Flutter files are gitignored)
- This checkpoint: `docs/session-2026-11-25-tv-checkpoint.md`

## Next if continuing TV work
1. Try a Samsung DUID-based certificate from Samsung Certificate Manager (requires TV DUID + Samsung account), or enable "Permit to install applications" in Tizen Studio Device Manager GUI.
2. Otherwise keep using the LAN browser preview; accept that native install is blocked on this firmware.
