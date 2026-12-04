# iOS / iPadOS native test preparation — Mashhad Moves

Date: 2026-11-25. This machine is Linux, so a native `.ipa` cannot be built here. The steps below are for a Mac.

## Audit result (project is mostly ready)
- `ios/Podfile`: platform iOS 15.0, `use_frameworks!`, Flutter pods + `OneSignalXCFramework` 5.x. `post_install` disables Bitcode and strips Razorpay bitcode.
- Bundle IDs are already `com.abazagroup.mashhadmoves` for Runner, RunnerTests and `OneSignalNotificationServiceExtension`; signing style is Automatic, team `BR48ALY825`.
- `ios/Runner/GoogleService-Info.plist` exists and matches bundle ID `com.abazagroup.mashhadmoves` (Firebase project `yourappname-9aca3`).
- `AppDelegate.swift` registers for remote notifications and handles Firebase Auth/APNs; PiP channel uses the new iOS bundle ID.
- Info.plist has camera/photo/location usage strings, background modes `fetch, remote-notification, audio`, and `UILaunchStoryboardName = LaunchScreen`.

## Blockers to fix before a device can actually run it
1. **HTTP API is blocked by App Transport Security.** `Constant.baseUrl` defaults to `http://192.168.1.7/public/api/`. Add to `ios/Runner/Info.plist` (development only):
   ```xml
   <key>NSAppTransportSecurity</key>
   <dict>
     <key>NSExceptionDomains</key>
     <dict>
       <key>192.168.1.7</key>
       <dict>
         <key>NSExceptionAllowsInsecureHTTPLoads</key>
         <true/>
         <key>NSIncludesSubdomains</key>
         <true/>
       </dict>
     </dict>
   </dict>
   ```
   Production must switch the API to HTTPS and remove this exception.
2. **Entitlements still use placeholders.** `ios/Runner/Runner.entitlements` has `webcredentials:www.domain.com` and `applinks:www.domain.com`. Replace with the real associated domain or remove until universal links are configured. `aps-environment` is `development`; for TestFlight/production, let Xcode automatic signing manage it or set `production`.
3. **Push notifications need an APNs key** uploaded to Firebase (project `yourappname-9aca3`) and the OneSignal iOS setup completed for the same bundle ID. Without it the app builds but push won't arrive.
4. **iPad orientation:** `main.dart` calls `SystemChrome.setPreferredOrientations([portraitUp])` at startup on mobile, which will force iPad into portrait. Test both orientations and consider allowing `landscapeLeft/Right` on iPad.

## On the Mac — exact steps
1. Install Xcode from the Mac App Store (large download). Then:
   ```bash
   sudo xcode-select -s /Applications/Xcode.app/Contents/Developer
   sudo xcodebuild -runFirstLaunch
   ```
2. Install CocoaPods:
   ```bash
   brew install cocoapods   # or: sudo gem install cocoapods
   ```
3. **Copy the whole app folder, not just the git repo.** `MobileAndTv/` is gitignored in `/var/www/admin_panel`, so a `git clone` will not contain the Flutter app. Copy `/var/www/admin_panel/MobileAndTv/MashhadMoves` to the Mac (USB drive, rsync, etc.).
4. On the Mac, inside the copied project:
   ```bash
   flutter pub get
   cd ios
   pod install --repo-update
   cd ..
   flutter doctor -v
   ```
5. Open **`ios/Runner.xcworkspace`** (not `Runner.xcodeproj`) in Xcode. Sign in with your Apple ID, select team `BR48ALY825`, register the iPhone/iPad device when prompted, and fix the entitlements/ATS items above.
6. Connect the device by USB, unlock it and tap **Trust This Computer**. Select it as the run target.
7. Run:
   ```bash
   flutter run -d <device-id>
   ```
   Or press Run in Xcode on the `Runner` scheme.
8. For TestFlight (requires Apple Developer Program and an App Store Connect app with the same bundle ID):
   ```bash
   flutter build ipa --export-method app-store
   ```
   Then upload `build/ios/ipa/*.ipa` with Xcode Organizer or Transporter, and add a TestFlight build to the internal group.

## What to verify on iPhone/iPad
- Golden Cinema home: vector logo header, RTL text, gold CTA, 2:3 cards, 4-tile category grid, promo banner, 4-tab bottom bar with gold active line.
- Safe-area handling on notched devices and iPad landscape.
- HLS playback: iOS `video_player` uses AVPlayer, which supports HLS natively.
- Push notifications (only after APNs key + OneSignal setup).
- API calls to `http://192.168.1.7/...` only while on the same LAN and with the ATS exception above (or after switching to HTTPS).
