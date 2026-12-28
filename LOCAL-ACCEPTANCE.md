# EARN Community Reporting Geoportal - local acceptance

Use synthetic data for supervised localhost testing. Keep release on hold. The recovery copy in web/storage/app/private/checkpoints covers 137 source files and excludes databases and secrets. No live deployment, APK, bundle or Google review was performed for this task.

## Start locally

1. Use PHP 8.5 with SQLite, PDO, GD, zip, mbstring, XML, OpenSSL, fileinfo and pdo_pgsql. Laravel 13.46 loaded 39 routes. From web check composer check-platform-reqs and php artisan about. Use composer install, npm ci and npm run build for a fresh checkout. Serve only web/public. Grant write access to storage and bootstrap/cache.
2. Back up any existing review SQLite file before running pending migrations. In PowerShell at repository root run the following with a new pilot-only password. Existing fixtures keep their previous passwords. Use a separate mailbox to test actual delivery. The local mail log is private.

~~~powershell
$env:EARN_DEMO_PASSWORD = Read-Host 'Temporary local password' -MaskInput
try { ./web/deploy/start-local-review.ps1 } finally { Remove-Item Env:EARN_DEMO_PASSWORD }
~~~

3. Open http://localhost:8000/ and use /workspace after verification. The login form posts to /login. Sign in to the app using the same verified account. Set GIS_PYTHON to an approved interpreter with GDAL, pyogrio, shapely and numpy and PYTHONPATH to the project GIS tool directory for private exports.
4. Debug Android emulator defaults to http://10.0.2.2:8000. With USB use adb reverse tcp:8000 tcp:8000 and http://127.0.0.1:8000. For a real phone on Wi-Fi serve the pilot on the private computer IP with a trusted TLS certificate and a firewall rule limited to the phone. The review script itself binds loopback. Supply --dart-define=SURVEY_SERVER=https://192.168.1.25:8443 with the actual host and matching certificate. The client adds /api/v1/field. Use synthetic records only over debug HTTP. Keep the same origin and account when restoring drafts.

## Access checks

Disposable users exercised web login, workspace, logout and mobile session creation, bootstrap, token deletion and denial after logout. These aliases are available only when seeded. No passwords or signing keys belong in this report.

| Role | Local login | Mobile scope | Result |
|---|---|---|---|
| central-admin | admin@survey.test | Scoped read-only summary | Pass |
| memd | energy@survey.test | Scoped read-only summary | Pass |
| era | regulator@survey.test | Scoped read-only summary | Pass |
| uedcl | plan@survey.test | Scoped read-only summary | Pass |
| uetcl | transmission@survey.test | Scoped read-only summary | Pass |
| community | field@survey.test | Own district reports and GPS | Pass |
| district | district@survey.test | Own district reports and GPS | Pass |
| off-grid | developer@survey.test | Scoped read-only summary | Pass |

The web workspace retains editing. Central administration controls users and settings. Ministry and distribution staff manage proposals and reports. Transmission edits network records. The regulator edits regulation. Off-grid users edit their own records and see the permitted subset. Check web/config/agency.php and web/app/ReportVisibility.php for exact policies. Institutional summaries refresh on login. They do not provide mobile editing. Detailed manual walkthroughs of every workflow are outstanding.

## Root causes and changes

- Community-only authentication excluded district surveyors and institutional staff. FieldSyncController now accepts a mobile client marker, validates verified accounts and applies server-side access rules. ReportVisibility shares the WorkspaceController query. Institutional accounts get status counts without raw reports or capture locations. Field writes require a capture role. PrivateResponses restricts referrers and cross-origin use. No schema change is needed.
- A 100-row response hid older feedback. Updated clients request ordered pages. Concurrent edits can move page boundaries during one pass. Subsequent refreshes fetch the list again. Large histories require extra traffic. Legacy clients keep the 100-row response.
- Flutter main.dart, field_data.dart, field_sync.dart and the capture drawer handle role routing, newly issued token expiry, local endpoints and user settings. Previously saved tokens without an expiry rely on server validation. GPS queue deletion requires an empty successful confirmation. Transport may retry. Existing unique report IDs and trip timestamps prevent duplicate stored records. Conflicting GPS content remains queued for investigation.
- app/assets/welcome.mp4, welcome_video.dart and pubspec files add video_player and the supplied offline H.264 portrait clip, 720 by 1280, 4.7 MB. Full-frame aspect-preserving playback can crop edges. Sign-in alone triggers playback. Skip, completion, timeout and decoder errors share one exit guard. The preference defaults on and is stored per account and server. The drawer and agency dashboard expose Settings.
- The release manifest forbids cleartext. The Java 17 Gradle configuration checks for signing properties. Keep the existing app identity for upgrades. Review the example application ID before first distribution. Changing it creates separate local storage. Camera capture uses the delegated picker. Foreground GPS requests coarse/fine access. No new background location permission was added. Scheduled upload can send saved samples without new tracking.
- Composer lock updates addressed reported dependency advisories. npm lock restored frontend reproducibility. Security tests cover unverified accounts, invalid tokens and role restrictions. Keep private SQLite files, keys, video tools, checkpoints, pilot accounts and .env outside any public package.

## Results

The combined localhost run enabled private Reverb delivery and both load tests with SQLite and the GIS export dependencies. It passed 42 tests and 645 assertions with three spatial checks skipped. The three PostGIS tests passed separately on loopback. The earlier test process stopped during a workspace test. The same run completed with a 512 MB PHP test memory budget, now explicit in phpunit.xml. The earlier failure did not provide a conclusive root cause. Host timings depend on the workstation. The latest replay handled 5,000 points in 3.59 seconds with 81 ms p95 per batch. Page 50 took 1.44 seconds. An isolated localhost demo also returned the workspace and mobile sessions for all eight seeded accounts. No production credentials were used.

For the dedicated QA instance at port 8124 use the operator's private login file. For a separate pilot the default review script above uses port 8000. With a USB-connected Android device use adb reverse tcp:8124 tcp:8124 to reach the QA login in the phone browser. Browser checks do not verify Android native SQLite, location plugins or WorkManager. The Galaxy Note9 was visible to adb. There was no installed EARN package. The browser probe produced no stored location. Recheck licenses in the same Android SDK directory as Flutter before the owner builds. No APK was generated.

| # | Check | Result |
|---|---|---|
|1|Database|Isolated SQLite migrations and local fixture seed succeeded|
|2|Web authentication|All eight roles reached workspace and logged out|
|3|Mobile sessions|All eight roles issued and revoked tokens|
|4|Unverified account|Denied|
|5|Invalid bearer|Denied|
|6|Institutional uploads|GPS writes denied|
|7|Account changes|Email update and token revocation covered|
|8|SMTP|Encrypted password test passed. External delivery pending|
|9|Offline queue|SQLite closed, reopened and synchronized to loopback Laravel|
|10|Lost acknowledgement|GPS and report precommitted then replayed, one matching report|
|11|GPS duplicate batch|5,000 stored after retry|
|12|GPS performance|4.76 s total, batch p95 139 ms, read 24 ms|
|13|5,000 reports|Page 50 about 1.81 s, 2.09 MB including map|
|14|Mobile pages|Disjoint pages 1 and 50, empty 51|
|15|Local Reverb|Private delivery passed separately|
|16|PostGIS|100 nearest queries median 13.4 ms and p95 17.2 ms|
|17|Atlas|41 areas and 15,869 places inside boundaries|
|18|Offline distance|41 samples, mean absolute difference 0.051 m and maximum 0.866 m vs PostGIS|
|19|Coordinates|Arc 1960 UTM 36N Gulu regression passed|
|20|Map|Flutter host widget zoomed bundled map|
|21|GIS exports|Role-scoped export test passed with GDAL dependencies|
|22|Draft|Widget queued offline GPS draft|
|23|Video|Full file decoded. Android player still needs device testing|
|24|Preference|Mock secure storage isolation passed|
|25|Flutter|Dependency resolution complete, analysis clean, 11 tests passed including Laravel|
|26|Dependencies|Composer and npm audits reported no known vulnerabilities|
|27|Web assets|Vite build passed with optional font optimization warning|
|28|Hardware|Phone GPS, camera, battery and decoder checks pending|
|29|Network|Real Wi-Fi loss, background scheduling and TLS pending|
|30|Release|Signing, installation, independent review and public warning pending|

Reproduce in web using APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, the GIS environment above and EARN_LOAD_TEST=1. Run php artisan test --compact. With the local spatial reader and POSTGIS_PORT set, use EARN_SPATIAL_TEST=1 and php artisan test --filter SpatialLiveTest. Run node tests/atlas.cjs and node tests/check_offline_distance.cjs. Use a separate environment for the loopback Reverb listener with EARN_REVERB_TEST=1, BROADCAST_CONNECTION=reverb and matching host, port, scheme and keys. Run php artisan test --filter test_local_reverb_private_delivery. Clear test overrides afterwards.

In app run flutter pub get, flutter analyze --no-pub and flutter test --no-pub. Set SURVEY_INTEGRATION_URL, SURVEY_INTEGRATION_EMAIL and SURVEY_INTEGRATION_PASSWORD privately for the integration case using a disposable local server and verified community user. The test writes synthetic data. Never point it at production. Flutter 3.41.4, Dart 3.11.1 and Android SDK 36.1.0 were available. Flutter doctor flagged pending Android licenses and missing Windows desktop tooling.

## Physical device acceptance

Use synthetic accounts. Sign in, tap Skip during startup and playback, switch Settings off and sign in again. Restart, switch users, restore the toggle and verify playback only on the next successful login. Test calls, screen rotation, cutouts, corrupt video fallback and low memory. Deny then grant location while in use. Inspect accuracy and timestamps outside. Save a draft and a photo with data and Wi-Fi disabled. Record points, restart, restore Wi-Fi, check counts twice, verify photo content and match report ID and trip timestamps. Review in the web workspace and check returned feedback. Verify another district cannot read it. Confirm consent, device encryption, retention and recovery before using real records.

## GIS, public safety and deployment

See [coverage](MAP-COVERAGE.md) and [pilot notes](EARN-PILOT.md). Retain GIZ and Uganda working group attribution and transformation notices under CC BY 4.0. Preserve OpenStreetMap attribution and ODbL requirements. Confirm boundary rights and investigate the atlas exception before acceptance. The offline comparison tests calculation agreement. Request the approved 31-area roster, current utility and donor geometry, source accuracy, CRS, dates, redistribution permissions and surveyed controls. Never infer no service from a missing line.

Prior Google findings included deceptive pages. Keep Safe Browsing enabled. Inspect example URLs, external scripts, APK provenance, redirects, owner access, DNS, TLS, files and logs. Remove unauthorized content, rotate exposed credentials, retest and record evidence. Only after all affected URLs are clean request review through the verified Security Issues report. See [Google guidance](https://support.google.com/webmasters/answer/9044101?hl=en). Local testing cannot clear that warning.

Before deployment verify APP_ENV=production, APP_DEBUG=false, unique APP_KEY, HTTPS APP_URL, DB_* permissions, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true, SESSION_HTTP_ONLY=true, mail transport, workers, cache, Reverb origin, POSTGIS_* read-only connection, GIS_PYTHON and approved data checksums. Review web/deploy/cloudpanel.env.example. Serve web/public only. Remove pilot fixtures, restrict uploads, check routes, back up and restore in staging, rehearse rollback, verify private events, mail, synchronization, permissions and HTTPS.

## Later Android build by the owner

Accept applicable licenses with flutter doctor --android-licenses. Confirm package ID and increment version code. Provide a private keystore and ignored app/android/key.properties following key.properties.example. Keep an encrypted backup. After staging approval run these commands yourself from app with the real HTTPS origin.

~~~powershell
flutter doctor -v
flutter pub get
flutter analyze --no-pub
flutter test --no-pub
flutter build apk --release --dart-define=SURVEY_SERVER=https://your-approved-host.example
~~~

Check the signed APK with apksigner, verify SHA-256 and permissions, test clean installation and upgrade with outstanding drafts. After approval place it at web/storage/app/private/releases/earn-electrification-portal.apk for the authenticated /download/android route. No release command was executed.
