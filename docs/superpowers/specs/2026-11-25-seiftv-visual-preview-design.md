# Design — Quick Golden Cinema TV preview on SeifTV (Samsung Tizen)

Date: 2026-11-25

## Intent
SeifTV at `192.168.1.12` is a Samsung Tizen TV (confirmed via UPnP `Samsung AllShare Server/1.0` on port 9197), not an Android TV. The Android debug APK therefore cannot be installed there. The user wants a **quick visual check of the new TV design on that real screen**, accepting that full playback/remote parity can come later.

## Goals
- Show the Golden Cinema TV home (gold pill sidebar, RTL hero with Arabic Amiri title, 16:9 cards, promo banner) full-screen on SeifTV.
- Reuse the existing `lib/core/widgets` + `lib/features/tv/tv_home_screen.dart` presentation code; no new UI design.
- Keep the production Flutter app entry (`lib/main.dart`), routes, providers and business logic untouched.

## Non-goals / anti-goals
- No Android APK on Tizen (impossible).
- No Firebase/OneSignal/payment plugin porting and no `flutter-tizen` native build in this pass.
- No claim that HLS playback or cert-in-store distribution works yet.

## Approaches considered
1. **Flutter Web build packaged as a Tizen web app** (chosen). Small preview entry point, standard `flutter build web`, add Tizen `config.xml`, install with `sdb`. Fast and reuses the real widgets. Risk: Tizen browser must support Flutter web's CanvasKit/WASM; if it does not, fall back to approach 2.
2. **Native `flutter-tizen` build.** Real TV app with native plugins, but requires a separate SDK/toolchain and porting Firebase, OneSignal, ads, payments — a much larger project, wrong for a quick visual check.
3. **Static HTML mockup** of a TV screenshot. Guaranteed to display, but not interactive and not the real Flutter code. Fallback only if approach 1 fails on the TV browser.
4. **Mirror the phone**. No install, no native remote — not a TV app test.

## Chosen approach (builder calls)
- Add `lib/tv_preview.dart` as a separate `main()` that runs `MaterialApp(theme: buildMashhadTheme(), home: const TvHomeScreen())`. This keeps `lib/main.dart` untouched.
- Build with `flutter build web -t lib/tv_preview.dart`.
- Wrap the generated `build/web` in a minimal Tizen web app: `config.xml` (Tizen widget namespace, `index.html` entry, TV profile), copy the built assets.
- Install on SeifTV with `sdb` after the TV is put in Developer Mode; requires a Samsung TV certificate and the TV's `sdb` listening (usually port 26101). Those are user-side prerequisites.

## What is left to the builder
- Confirm the TV's sdb port once Developer Mode is enabled, and confirm the Tizen version (2021+ / Tizen 6+ required for modern Flutter web features).
- If CanvasKit/WASM is unavailable on this TV, switch to a static HTML preview of the TV screen and report the limitation.

## Size
Small spike-to-medium: one preview entry point, one web build, one Tizen package, one install/verify cycle. No production code changes.
