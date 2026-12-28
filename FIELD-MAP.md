# EARN field capture and layer checks

Open **Open field view** after signing in. The login page also links to the browser view while Android publishing is pending. The browser uses the same session and API as the web portal. Existing Android installations need the updated Flutter build to see native changes.

## Device location

Sign in as an authorized community surveyor or district focal person. For your first reading tap **My location**, check the reported accuracy, then **Add point** to confirm it. Move before taking another reading. A new fix over a completed point is held for at most 30 seconds. Tap **Add point** to accept it without overwriting the first one. If you start with **Add point**, a blank row is ready for **My location**. Row-level **Capture GPS** replaces an existing value only after confirmation. Verify the P1 and P2 markers on the map before submitting. Never use a simulated position in a real survey.

Use **WGS84** for latitude and longitude or **Arc 1960 / UTM zone 36N** for easting followed by northing in metres. The projection uses the portal's local transformation. A WGS84 UTM easting is not interchangeable with an Arc 1960 easting. Stored geometry stays in WGS84. Manual edits clear GPS accuracy and fix time. Close readings may overlap within the reported accuracy. Retake weak readings outdoors, especially at opposite sides of a road.

Use **Add point** on Android for a fresh fix or manual entry. On the map choose **My location**, wait for a current reading and tap **Add point**. The fix returns to the report. Each report accepts up to 20 points. A line planner can capture a GPS vertex with an open draft. Authorized agency editors can capture one GPS position per record or manually enter either coordinate format.

## Phone browser without an installer

The LAN test URL over HTTP supports manual entry. Use trusted HTTPS for Wi-Fi GPS. For USB testing from Windows, connect an unlocked phone, allow USB debugging, and run the following from the project root with PHP on PATH.

~~~powershell
.\web\deploy\open-phone-field.ps1
~~~

The helper starts a loopback Laravel development server for the project's local configuration, forwards a single phone port and opens http://127.0.0.1:8180/workspace?view=field. It does not install apps. Sign in again because the browser origin is different. Allow precise location while the page is in use. Keep the script open until all data has synchronized. Queued web records are scoped to the current origin. A different port or browser cannot read them. Sign out and press Enter in PowerShell to clean up. For an untethered field visit provision a trusted HTTPS endpoint. Never disable browser protections to test location.

## Map layers

Open **Map layers** to enable or hide overlays. **Hide all power lines** controls line overlays only. Sites, reports and administrative boundaries remain independently selectable. **Show all layers** applies to available and permitted layers. The CSV and offline download are actions. Save the public map pack from a secure origin before losing the network. Open the 3D terrain after selecting the overlays. Some site symbols appear only at closer zooms to reduce crowding.

Historical operational lines and proposed or under-construction lines are separate. Imported utility geometry, demonstration geometry and portal proposals have separate labels. Reading the district reference totals does not change when a layer is hidden. An empty off-grid response means there are no published features visible to this account. Obtain verified site geometry from the responsible agency. An empty result cannot establish that no infrastructure exists.

The Flutter map has independent reference layers and loads permitted portal geometries when connected through the authenticated map-layers API. Offline reference data and draft points remain available. Institutional dashboards open the read-only map. Mobile site or route editing remains a web task.

## Repeatable QA

From the web folder use a dedicated loopback-only pilot with synthetic community or district accounts. Install Playwright in a separate QA tool directory. Set NODE_PATH to its node_modules if needed. Set EARN_UI_ORIGIN to the local origin, EARN_UI_EMAIL to the pilot email, EARN_UI_PASSWORD privately, and optionally QA_CHROME to your test Chromium executable. Run node tests/field_capture.cjs. The test supplies three simulated readings, edits one grid coordinate, checks timestamps, accuracy and marker visibility, then verifies the power and master switches at 390 px width. It never submits a report. Real Android location accuracy, permission prompts, hardware and field connectivity need device confirmation.
