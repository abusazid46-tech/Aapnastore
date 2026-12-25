# Aapnastore Mobile Apps (Android & iOS — Flutter)

Aapnastore ships two production-structured Flutter apps under `/mobile/`:
1. **`/mobile/customer_app/`** — Unified Customer Marketplace App (browse all vendors, single-store cart, coupon/Razorpay/COD checkout, saved addresses, live order tracking, FCM push notifications).
2. **`/mobile/rider_app/`** — Delivery Partner App for Store Riders & Shared Platform Fleet (login, availability toggle, assigned & pool orders, OTP delivery confirmation, background GPS tracking, new-order ringtone alerts, earnings & payout claims).

---

## Environment Configuration
Both apps read `API_BASE_URL` at compile time via `--dart-define`:

- **Android Emulator (pointing to local PHP server on port 8090):**
  ```bash
  flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8090/api/v1
  ```
- **iOS Simulator (pointing to localhost):**
  ```bash
  flutter run --dart-define=API_BASE_URL=http://localhost:8090/api/v1
  ```
- **Production Build:**
  ```bash
  flutter build apk --release --dart-define=API_BASE_URL=https://aapnastore.in/api/v1
  flutter build ios --release --dart-define=API_BASE_URL=https://aapnastore.in/api/v1
  ```

---

## Setup Steps (Per App)
```bash
cd mobile/customer_app   # or mobile/rider_app
flutter create .         # generates native android/ and ios/ runner folders if not yet generated
flutter pub get
```

### Android Permissions (`android/app/src/main/AndroidManifest.xml`)
Add inside `<manifest>`:
```xml
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<!-- Rider App only: background GPS & foreground service -->
<uses-permission android:name="android.permission.ACCESS_BACKGROUND_LOCATION" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE" />
<uses-permission android:name="android.permission.FOREGROUND_SERVICE_LOCATION" />
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
```
Place `google-services.json` into `android/app/` for Firebase Cloud Messaging (FCM).

### iOS Permissions (`ios/Runner/Info.plist`)
Add inside `<dict>`:
```xml
<key>NSLocationWhenInUseUsageDescription</key>
<string>Used to discover nearby Aapnastore vendors and track deliveries.</string>
<key>NSLocationAlwaysAndWhenInUseUsageDescription</key>
<string>Rider App uses background location so customers can track active deliveries.</string>
<key>UIBackgroundModes</key>
<array>
  <string>location</string>
  <string>fetch</string>
  <string>remote-notification</string>
</array>
```
Place `GoogleService-Info.plist` into `ios/Runner/` for APNs / FCM push notifications.
