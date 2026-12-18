# Northern Uganda Surveyor Management System

One Laravel backend owns user accounts, permissions, form versions, reports, review history and the central geodatabase. All roles can use the web. The Android field app will use the same accounts and report workflow, with a local SQLite database for offline collection.

## Roles and workflow

| Level | Workspace | Primary job |
| --- | --- | --- |
| 1 | Community Power User | Collect coordinates and field notes, submit reports, correct returned reports and read feedback. |
| 2 | MEMD | Validate intake and plan electrification. |
| 2 | ERA | Review validated locations and licensing or regulatory issues. |
| 2 | UEDCL | Validate intake and plan distribution connections and network updates. |
| 2 | UETCL | Review locations against transmission corridors and assets. |
| 2 | Off-grid Developer | Screen candidate sites and mini-grid opportunities. |
| 3 | District Focal Person | Review outcomes for the assigned district and return them to community collectors. |
| Administration | Central Institutional Dashboard | Oversee intake, user assignments and the central network geodatabase across districts. |

The pilot routes reports directly to MEMD and UEDCL for intake. A reviewer can return a report with a correction or validate it. Validation makes the report visible to the other assigned institutional users and the district focal person. The district focal person records the outcome for the originating collector. Pilot role permissions model this workflow and should be checked against the operational brief before rollout, including any review or sign-off required from ERA, UETCL and developers.

## 1. Web pilot

- Use the eight original UI mockups from the shared chat. The pilot uses their navy and teal workspace, filter rail, central map, coordinate inspector, metrics and queue. Each role links to its original full-size reference. The portrait reference will drive the Flutter capture screen. [Original design gallery](https://chatgpt.com/share/6b204800-4630-83ea-ac30-e289b7589ce0)
- Verify sign-in, role and district access, report submission and correction, validation, district feedback and report history. The pilot uses an illustrative geography catalogue. The header and queue reflect the role. The shared workflow supplies the current data.
- Use MapLibre for point focus, animated pitch, and sequence playback. Keep the coordinates, point accuracy, distance and initial bearing accessible in the inspector. Replace pilot locations with stable administrative IDs and authoritative geometry for district, county, sub-county, parish and village. Follow the drill-down pattern of the UBOS map. [UBOS census map](https://statistics.ubos.org/nphc/map) · [MapLibre camera API](https://maplibre.org/maplibre-gl-js/docs/API/classes/Map/)

## 2. Web production and shared API

- Add managed accounts, multiple district assignments where needed, versioned surveys, assignments, private attachments, review permissions and the role-specific modules shown in the mockups. Put MySQL behind Laravel and import the approved network and boundary datasets. Use viewport queries and spatial indexes for map layers. Confirm provider terms and attribution before distributing imagery or offline tiles.
- Store latitude, longitude, timestamp, horizontal accuracy, fix source and point order. Add building footprints and terrain wherever verified source coverage exists. Treat the 3D view as geographic context. Coordinate comparisons estimate distance and direction between the stored fixes. Use a surveyed reference or external GNSS receiver where the project requires dependable one-metre measurements. Keep household-level locations private and scoped to roles with operational access.
- The pilot provides account bootstrap, scoped geography, UUID-based report uploads with optional photos, and recent review outcomes under `/api/v1/field`. It uses revocable, expiring bearer tokens tied to Laravel accounts. Extend the API with versioned forms and assignments, cursor-based changes, deletion records and resumable attachments as the dataset grows.

## 3. Flutter field app

- The Android pilot uses the original portrait PNG as a bundled reference and reuses its artwork in the live capture screen. After the first online sign-in, SQLite holds the assigned district geography, report drafts, GPS readings, an optional photo and the upload queue. The map card plots captured coordinates offline. Licensed basemap packs and terrain remain future work.
- Synchronization runs on save, reconnect, launch, resume and through Android WorkManager. An upload stays in the queue until Laravel acknowledges its UUID. The app keeps server-rejected reports for correction and displays recent review feedback. Android controls when background jobs run. [Flutter offline-first architecture](https://docs.flutter.dev/app-architecture/design-patterns/offline-first)
- Publish a signed, versioned Android download in the web system when the app is ready. Pilot with one district first. Verify an airplane-mode capture survives a restart, an interrupted upload retries without duplication, and the validated result and district message return to the same device.

## Run the local web pilot

From `web`, use the following PowerShell commands. Replace the example password before running the seed. It provisions eight local `@survey.test` accounts with the password you supply, along with two sample Gulu reports.

```powershell
php artisan migrate --no-interaction
$env:SURVEY_PILOT_PASSWORD = 'replace-with-a-local-password'
php artisan db:seed --class=SurveyPilotSeeder --no-interaction
Remove-Item Env:SURVEY_PILOT_PASSWORD
php artisan serve
```

Open `http://127.0.0.1:8000` and sign in as `central-admin@survey.test`, `community@survey.test`, `memd@survey.test`, `era@survey.test`, `uedcl@survey.test`, `uetcl@survey.test`, `off-grid@survey.test` or `district@survey.test`. The baseline map loads online. The report list and manual coordinate entry also work when the imagery service is unavailable and the web server remains reachable.

## Run the Android pilot

Start the Laravel pilot with the migrations above. From `app`, run `flutter pub get`, then use the server address the device can reach.

```powershell
flutter run --dart-define=SURVEY_SERVER=http://10.0.2.2:8000
```

`10.0.2.2` points from the Android emulator to the development computer. For a physical phone, use the hosted HTTPS address or, for a debug build on the same Wi-Fi network, the development computer’s LAN address and serve Laravel on that interface. Release builds require an HTTPS address.

Sign in as `community@survey.test` with the password used for the local seed. Select a village, capture GPS points, add a title and optionally attach a photo. Save offline, reopen the app to check the queue, then restore connectivity. The report should appear in the Laravel intake queue. The saved reports panel shows its receipt and later review status.
