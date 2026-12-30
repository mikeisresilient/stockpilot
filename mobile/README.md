# StockPilot Flutter Client

This directory contains the Flutter client for StockPilot. The same application code is built for web and Android.

## Stack

- Flutter and Dart
- Riverpod for application state
- GoRouter for navigation
- Dio for HTTP requests
- flutter_secure_storage for authentication token and selected-business storage

## Run locally

```bash
flutter pub get
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api
```

Set `API_BASE_URL` to the base URL of the Laravel API, including the `/api` prefix. For an Android emulator, use an address reachable from the emulator (commonly `http://10.0.2.2:8000/api` for a local host API).

## Quality checks

```bash
flutter test
flutter analyze
```

## Production builds

```powershell
$api = "https://stockpilot-api-mike.onrender.com/api"

flutter build web --release "--dart-define=API_BASE_URL=$api"
flutter build apk --release "--dart-define=API_BASE_URL=$api"
flutter build appbundle --release "--dart-define=API_BASE_URL=$api"
```

Build outputs:

- Web: `build/web`
- APK: `build/app/outputs/flutter-apk/app-release.apk`
- Android App Bundle: `build/app/outputs/bundle/release/app-release.aab`

Android release signing is configured locally. Never commit the keystore or `key.properties`.

See the [root README](../README.md) for the complete system overview, backend setup and deployment notes.
