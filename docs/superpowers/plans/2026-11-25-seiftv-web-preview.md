# SeifTV Golden Cinema Web Preview Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Put the Golden Cinema TV screen on the real Samsung TV at `192.168.1.12` using a Flutter-web-to-Tizen-web-app preview, without touching the production app entry.

**Architecture:** Add a standalone `lib/tv_preview.dart` entry that renders the existing `TvHomeScreen` with `buildMashhadTheme()`, build it for web, then wrap `build/web` in a minimal Tizen web app (`config.xml`) and install with `sdb`. The Android app entry, routes, providers and business logic remain untouched.

**Tech Stack:** Flutter 3.47 web (CanvasKit), existing `lib/core/widgets` + `lib/features/tv/tv_home_screen.dart`, Tizen web app packaging, Samsung `sdb`, Tizen Developer Mode + certificate.

**Spec:** `docs/superpowers/specs/2026-11-25-seiftv-visual-preview-design.md`

## Global Constraints
- SeifTV IP is exactly `192.168.1.12`; it is Samsung Tizen (UPnP on port 9197), not Android TV. ADB cannot be used.
- Do not modify `lib/main.dart`, `lib/pages/splash.dart`, routes, providers, models or API code for this preview.
- The preview must reuse `TvHomeScreen` and the `core` widgets; no new UI design.
- `MobileAndTv/` is gitignored in this repo, so only the spec/plan docs are committable; do not attempt to `git add` Flutter files.
- Quick visual check only: no Firebase/OneSignal/payment porting, no `flutter-tizen` native build, no playback guarantee.

## Review Focus
- **Tizen browser cannot run CanvasKit/WASM:** if the built Flutter web page stays blank on SeifTV, fall back to a static HTML preview of the TV screen and report the limitation. Test: load the preview in a desktop browser first (`flutter build web` + `index.html` renders the hero/sidebar), then on TV after sdb install.
- **Web build targets the wrong entry:** a plain `flutter build web` would render the production `WebHome`, not the new TV design. Test: `flutter build web -t lib/tv_preview.dart` and assert the built `main.dart.js` is produced from the preview entry (widget test on `TvPreviewApp` finds `TvSidebar` and the hero title).
- **Tizen package misses `config.xml` or entry path:** sdb install fails. Test: `config.xml` exists next to `index.html` with a `<content src="index.html"/>` entry and Tizen widget namespace.
- **TV not in Developer Mode / no sdb listener:** `sdb connect 192.168.1.12` fails. Test: user enables Developer Mode, then `sdb connect` returns connected; if not, stop and report rather than guessing ports.
- **Missing Samsung certificate:** install is rejected. Test: package is signed with a TV certificate before `sdb install`; if unavailable, report the blocker.

---

### Task 1: Standalone web preview entry

**Files:**
- Create: `MobileAndTv/MashhadMoves/lib/tv_preview.dart`
- Test: `MobileAndTv/MashhadMoves/test/tv_preview_test.dart`

**Interfaces:**
- Consumes: `buildMashhadTheme()` from `core/theme/app_theme.dart`, `TvHomeScreen` from `features/tv/tv_home_screen.dart`.
- Produces: `TvPreviewApp` widget and `main()` for `flutter build web -t lib/tv_preview.dart`.

- [ ] **Step 1: Write the failing test** in `test/tv_preview_test.dart`: pump `TvPreviewApp` in a 1920×1080 test view; assert it finds `TvSidebar`, the text `كل حكاية`, and exactly one `HeroCarousel`.
- [ ] **Step 2: Run `flutter test test/tv_preview_test.dart`** and confirm it fails because `lib/tv_preview.dart` does not exist.
- [ ] **Step 3: Implement `lib/tv_preview.dart`**: a `const TvPreviewApp extends StatelessWidget` returning `MaterialApp(theme: buildMashhadTheme(), debugShowCheckedModeBanner: false, home: const TvHomeScreen())`, plus `void main() => runApp(const TvPreviewApp());`.
- [ ] **Step 4: Run `flutter test test/tv_preview_test.dart`** and confirm PASS.
- [ ] **Step 5: Verify the web build** with `flutter build web -t lib/tv_preview.dart` and confirm `build/web/index.html` and `build/web/main.dart.js` exist.

### Task 2: Tizen web app package

**Files:**
- Create: `MobileAndTv/MashhadMoves/tizen_preview/config.xml`
- Create: `MobileAndTv/MashhadMoves/tool/package_tizen_preview.sh`

**Interfaces:**
- Consumes: `build/web/` from Task 1.
- Produces: `MobileAndTv/MashhadMoves/build/tizen-preview/` containing `config.xml` + the web build, ready for `sdb install`.

- [ ] **Step 1: Write a packaging check test** (a small shell assertion in `tool/package_tizen_preview.sh`): after packaging, fail if `build/tizen-preview/config.xml` or `build/tizen-preview/index.html` is missing.
- [ ] **Step 2: Run the script before creating `config.xml`** and confirm it fails the assertion.
- [ ] **Step 3: Create `tizen_preview/config.xml`** with the Tizen widget namespace `http://www.w3.org/ns/widgets`, `xmlns:tizen="http://tizen.org/ns/widgets"`, `version="1.0.0"`, a unique `id` (e.g. `http://abazagroup.com/mashhadmovespreview`), `<content src="index.html"/>`, `<tizen:profile name="tv"/>`, and a `name` of `Mashhad Moves`.
- [ ] **Step 4: Implement `tool/package_tizen_preview.sh`** to copy `tizen_preview/config.xml` and the contents of `build/web/` into `build/tizen-preview/`, then run the assertions.
- [ ] **Step 5: Run the script** and confirm it exits 0 with both files present.

### Task 3: Install and verify on SeifTV

**Files:** none (device operation).

**Interfaces:**
- Consumes: `build/tizen-preview/` from Task 2.

- [ ] **Step 1: Ask the user to enable Samsung TV Developer Mode** (Apps → Settings → Developer, switch on, enter the developer PC IP) and reboot the TV. Confirm from the user when done.
- [ ] **Step 2: Connect with `sdb connect 192.168.1.12`** and confirm the device is listed. If it fails, stop and report — do not guess ports.
- [ ] **Step 3: Sign the package with a Samsung TV certificate** (`sdb` / Tizen Studio signing as required by the TV), then run `sdb install build/tizen-preview`. If no certificate is available, report the exact blocker.
- [ ] **Step 4: Launch the app on SeifTV** (`sdb launch <app-id>`) and capture a photo/screenshot of the TV screen from the user or TV capture tooling; confirm the sidebar, hero, Arabic title and card rows are visible.
- [ ] **Step 5: If the screen is blank**, rebuild as a static HTML preview of the TV design (Task 2 fallback) and report that Flutter web's CanvasKit is unsupported on this Tizen build.
