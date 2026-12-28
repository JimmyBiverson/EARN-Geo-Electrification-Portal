# Administrator and field testing guide

## Work locally first

Use the workspace menu to open Intake, Geodatabase, Map & Analysis, Agency Handoff, Reports, Users & Access or Settings. The GPS test is under Settings → Field support. It requests a fresh browser position and displays the latitude, longitude and reported precision. A test reading is never submitted as a survey.

The development machine has a temporary loopback listener on http://127.0.0.1:8081. This is the same application and local database used by the LAN test portal. It can be restarted in the web directory using php artisan serve --host=127.0.0.1 --port=8081. Use a separate session when switching origin. For phone browser testing with an authorized Android device, run the open-phone-field.ps1 helper in web/deploy. Test trusted HTTPS for Wi-Fi use.

## Queue

1. Sign in as an authorized Super Admin. Filter the Intake page by agency, district or report identifier.
2. Select reports and choose an intake agency. Assignment is atomic. A record leaving the queue stops the batch and requires a refresh. Assignment keeps validation separate.
3. Review coordinates, timing, reported accuracy and supporting information. Use Review for an individual outcome. Return the item with a reason or validate it. Duplicate handling requires an original record. History is available from the actions menu.
4. Use Agency Handoff to record the planning decision and reason for validated records. Use Reports for oversight and register exports. Decisions use the same server-side workflow and validation rules for the mobile and web clients.
5. Use Users & Access to invite, edit, sign out or suspend another account. Restoring a suspended account permits a new session. Verify the email address before giving access. Settings includes effective agency permissions and links to protected mail settings.

Only connected installations can update the pending-sync metric. Counts expire after 24 hours. An empty display means no recent readings. The embedded network register counts are based on the visible report statuses. Pilot lines and survey reports are separate datasets. No assumptions about actual network coverage should be drawn from an empty result.

## Private-server release checks

Back up the database. Deploy the matching web and app revisions in staging. Keep the working .env, encryption keys, database dumps, local tester accounts, test releases and private storage out of the upload. Point the server at web/public. Provision an isolated database with least privileges and run pending migrations after backup, including the user suspension column. Use production Laravel settings, verified TLS, the correct APP_URL, secure session cookies and protected mail credentials. Install the locked Composer dependencies and production web assets, verify queues, GIS processes and optional push services. Test with a test account on the staging host. Verify permissions with both administrator and field roles.

Allow geolocation only for the portal origin. Use a trusted certificate, redirect HTTP to HTTPS and ensure any proxy or iframe permits the appropriate origin. On a phone, verify precise location permission and test a real reading outside. Build the native app separately with the approved HTTPS API origin. Test Android hardware and background sync. Verify the API and account decision permissions before distributing the release.
