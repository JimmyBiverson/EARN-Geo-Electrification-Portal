# EARN field pilot

## Run and verify

Run PHP commands from web and Flutter commands from app. Configure the existing named accounts and an HTTPS server reachable from the phone. Run php artisan migrate and arrange for php artisan schedule:run every minute. Check php artisan schedule:list for the hourly field fix cleanup. Without the scheduler, the web query still limits visibility but database rows persist.

Sign in as a community surveyor while online and cache the catalogue. On the capture screen, select the route icon and confirm sharing. Keep the app open. Android location services must be enabled. Walk outdoors, turn off data and record a report. Tap the red stop button. Reconnect and sync. Sign in as central-admin, open map layers, enable Field routes and choose Replay. Compare time, location and horizontal accuracy with a known control point. Verify a second account cannot access the feed. Confirm the report appears within five minutes and survives a retry without duplication.

GPS uses a 10 m movement filter. The phone sends up to 100 queued fixes per sync cycle, with a two-second trigger after capture and periodic foreground retries. Android background work is opportunistic. Pausing the app stops new route recording. Unsynced data stays in the local SQLite database until acknowledged. The administrator sees up to 5,000 latest fixes across routes in the preceding 24 hours, refreshed via Reverb with a 15-second polling fallback while enabled. Replay advances by sample, so it does not reproduce speed. Gaps are joined by straight segments. Phone accuracy is an estimate. GPS tracks are sensitive even without names.

## Distribution data

Obtain permission and current surveyed MV/LV lines from MEMD and UEDCL. Record release date, custodian, survey precision, license, original CRS and transformation in a private release register. Keep transmission lines separate. OpenStreetMap and the 2023 distribution snapshot are for orientation only.

Set EARN_NETWORK_FILE to an absolute path outside the public directory readable by PHP. Clear cached configuration with php artisan config:clear. Use a WGS84 GeoJSON FeatureCollection of LineString features with two numeric ordinates per vertex in longitude, latitude order. Each feature needs a unique string id, district matching the survey.locations catalogue and class MV or LV inside properties. Split multipart features and lines at district borders with stable segment IDs. The expanded reporting catalogue uses 38 districts and 3 cities. Confirm the eligible 31 and agency assignments before production. Imported geometry is visible to authenticated map viewers within their location scope. Only load data cleared for that audience.

Check the map and intake panel against known sites. No configured file means demo lines in local testing and no distribution geometry in production. The loader reads the whole file. Distance uses the first report point and imported lines available in the authorized coverage, including neighbouring districts. Demo lines remain district-specific. Do not use it for design or service eligibility.

## Local spatial and live services

On the configured Windows pilot computer run `./web/resources/gis/start-local.ps1` from the project root after restarting. Keep the Reverb terminal open. The web application runs separately. PostgreSQL listens on loopback port 55436 and Reverb on loopback port 18086. Serve only web/public. Protect the database cluster and maintenance credential under web/storage/spatial and keep .env private. Production requires a managed database, TLS, authenticated web sessions, a supervised WebSocket service and a restricted origin list.

The spatial reader uses WGS84 geography. After replacing the distribution reference, run `php resources/gis/import-postgis.php` from web with maintenance PGUSER and PGPASSWORD in the process environment. A checksum mismatch disables the stale index. Confirm the PostGIS label on a connected workspace point. The saved map estimates nearby line distances locally. Verify field decisions against current utility records.

With foreground sharing enabled, Flutter saves fixes locally and schedules sync. A connected central administrator can enable tracks to receive private refresh notifications. The dashboard retrieves positions through its authenticated route and falls back to periodic refresh. A disconnected device cannot send live updates. Review fix timestamps after reconnecting.

For integration tests in web, set BROADCAST_CONNECTION to reverb and EARN_SPATIAL_TEST and EARN_REVERB_TEST to 1 in the test process before running `php artisan test --compact`. Use an isolated test database.

## Online and offline maps

Save the pack again to include CesiumJS 1.134.1. Open Map layers and choose 3D terrain, or use 3D terrain on the saved browser map. WebGL is required. The relief uses AWS Terrain Tiles at zoom 9, roughly 305 metres per sample. Lines are drawn for orientation. Satellite imagery and Google Earth require connectivity. Flutter includes its own offline 3D terrain mesh. Select 3D on the field map for a north-facing tilted view with enhanced relief. Select 2D for plan view. The district list shows intersecting features by voltage. The construction button reveals 2023 proposals in violet and lines under construction in cyan. The lightning button controls all electricity overlays. The model interpolates a coarse terrain grid and cannot establish pole elevation or clearances.

Regenerate the counts after updating both web and Flutter reference layers with `php resources/gis/coverage.php` from web. The spatial account needs temporary table privileges. Refresh the saved browser pack and rebuild the mobile app. OSM and 2023 geometry may overlap and should not be summed as separate assets.

The phone test APK uses `--dart-define=SURVEY_SERVER=http://127.0.0.1:18111`. It reaches only the local pilot through ADB reverse forwarding. The default debug build without this flag uses emulator address 10.0.2.2 on port 8000. Keep the private test database and credentials outside version control. If the local pilot has stopped, use `./web/resources/gis/phone-pilot.ps1 -Device SERIAL` with an authorized phone and the existing test database. Restart Reverb separately. The script removes forwarding when stopped. Physical deployment requires a rebuild with `--dart-define=SURVEY_SERVER=https://your-authorised-host` and a release keystore. Use the ignored app/android/key.properties for storeFile, storePassword, keyAlias and keyPassword. Release builds no longer fall back to debug signing. Keep local debug builds away from live personal data.

Set EARN_LOAD_TEST to 1 alongside the integration flags above to replay 5,000 fixes, time 100 nearest-line lookups and load 5,000 synthetic reports. These tests use an isolated local database and sequential requests. They do not model concurrent mobile networks.

On a secure origin sign in, open Map layers, select Save offline map and wait for the success message. Open and bookmark /offline-map. Test a completely closed tab with the network disconnected. The saved page contains public reference geography, code and no staff records. A person with access to the same browser profile can open the saved public geography offline. Storage may be evicted by the browser. Save again after updates. Use a managed device with storage encryption. Reports with photos queued from an already open browser form are held in IndexedDB by account and retried while that account has the form open. Flutter is the primary channel for cold offline capture.

In Flutter sign in online once, open Northern Uganda offline map in the drawer, search or pinch to zoom and tap for coordinates. The location target follows the phone while the map is open. This is independent of the route sharing control. The app bundles map files. Rebuild the app for a new map release. Archive the catalogue revision when updating boundaries, since village IDs derive from names.

Earth opens the current viewport in Google Earth online. With GOOGLE_MAPS_BROWSER_KEY configured it first opens Maps JavaScript 3D with a Google Earth link. Use an approved browser key restricted to this origin and API. Confirm provider billing, licences, coverage and approval to share viewport coordinates. No imagery, Google tiles, confidential network lines, or private reports are included in the offline pack.

## Reference data and reproducibility

- Power and settlements in atlas.json come from the Geofabrik Uganda extract dated 16 December 2026. © OpenStreetMap contributors, ODbL 1.0, https://www.openstreetmap.org/copyright. The extent includes neighbouring features for context. Use web/resources/js/extract-north.py with osmium 4.4. Copy the generated atlas and north/districts.json to app/assets, then run node web/tests/atlas.cjs.
- Administrative geometry uses the pre-existing project files sourced from https://data.mnwll.tech/data. City polygons take precedence over overlapping district polygons. No village polygon is inferred from a settlement point. Validate with UBOS.
- The distribution reference is from GIZ / Uganda Energy Sector GIS Working Group, https://energydata.info/dataset/distribution-lines-2023 under https://creativecommons.org/licenses/by/4.0/. Rebuild with web/resources/js/build-distribution.py and the downloaded GeoJSON. It converts Arc 1960 / UTM 36N EPSG 21096 through UGRF EPSG 10791 using EPSG operation 10796, then UGRF to WGS 84 (1). It clips, merges connected lines by status and voltage and rounds to six decimal places. Check operation metadata in distribution.json. Transformation accuracy excludes errors in line capture, GPS and reference geometry. See https://epsg.io/10796.
- The 2023 operational flags do not establish current connection status. Blank areas may be data gaps. Historical proximity includes cross-district lines. The optional web planning radius is an approximate screen overlay up to zoom 12 for screening. Confirm decisions against independent current surveys.

## Exports and notifications

Configure GIS_PYTHON to an absolute server Python path with pyogrio, shapely, numpy and packaging. An alternative local package path is web/storage/proj-tools. PHP needs ZipArchive and process execution. Exported report points are WGS84. GeoPackage is preferred for long text. Shapefile field names are shortened and values over 254 bytes are refused. Selected status, district and component apply. Check the first point of each feature in QGIS and ArcGIS.

Email delivery is disabled by default. After institutional approval, configure a mail transport and a supervised Laravel queue worker, verify reporter addresses and enable EARN_STATUS_EMAIL. Messages go to verified account addresses. Recorded review timings are not proof of external delivery.

## GPS synchronization and retry checks

The server identifies a GPS fix by surveyor, trip UUID and UTC capture time in milliseconds. Identical retransmissions receive HTTP 204. A different location or accuracy with the same identity causes HTTP 409 and rolls back the batch. Preserve the phone queue when investigating a conflict. The server deduplicates while the original records remain in the database. The hourly retention task removes fixes more than 24 hours old by capture time. Monitoring uses a rolling 24-hour window.

On 17 December 2026 the connected Samsung SM-N960U retained one queued fix through an in-place APK update with the USB server link removed. After restoring forwarding, the phone automatically delivered it in 17 seconds. The private test database went from one fix to two. The queue cleared and three replays left both rows unchanged. This tested a local USB connection and server unavailability. It did not test wide-area network coverage or surveyed positional accuracy.

## Field acceptance checks

From the sign-in screen select Offline GPS check. Use an authorized Android test device outdoors at a surveyed point. Keep the phone still while sampling. Repeat in airplane mode with location enabled. Record sample counts, median reported uncertainty and largest separation. These are repeatability metrics. Compare a separately captured report point against the surveyed coordinates for absolute error. The check retains no coordinates after leaving the screen. Exercise an offline report and trip, reopen, reconnect and verify acknowledgement on the correct account.

Run `python tests/load_field.py` inside web. It starts four temporary loopback workers for 20 simultaneous clients using synthetic accounts and an isolated SQLite database. It replays 1,000 fixes, retries each batch, verifies user isolation, then races four copies of a new 100-fix batch across separate workers and checks all stored values. It removes the test database when finished. This is a developer benchmark. Repeat on staging with the actual database, queue, TLS front end and representative device connectivity.

Production requests require APP_ENV=production, APP_DEBUG=false, APP_URL set to the exact HTTPS origin, SESSION_ENCRYPT=true, SESSION_SECURE_COOKIE=true and SESSION_HTTP_ONLY=true. Terminate HTTPS at the application server or configure trusted proxy handling before the production checks. Disable public access to environment files, storage and database folders. Validate the deployment with a signed release before handling personal data.

With PostGIS available, configure the private EARN_NETWORK_FILE and run `php artisan earn:verify-network path/to/roster.json` in staging. Supply a JSON array of 31 approved district or city names. The test checks geometry and intersection with declared boundaries. Review all source rights, survey dates, positional accuracy and reported gaps with the custodian. Pin the independently approved SHA-256 as EARN_NETWORK_SHA256 before serving the release in production. Imported geometry is visible to central-admin, memd and uedcl only. The public offline pack remains separate.

## Before government deployment

- Confirm hosting, role matrix, field consent, retention including offline queues and backups, device encryption, audit requirements and notification providers with MEMD.
- Replace pilot extents with approved boundaries, add authorized donor and service layers, validate the coordinate transformation to Arc 1960 / UTM 36N and test spatial indexing at full scale.
- Provide licensed offline basemaps, test remote-area GNSS accuracy on physical phones, validate 5,000 reports and full network performance, and run recovery and access tests.
- Complete and verify all required GIS export formats, agency editing rights, planning dashboards, external status delivery and translated help before acceptance.
