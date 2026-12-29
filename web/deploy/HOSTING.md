# Map and location checks for a Laravel deployment

Choose a single HTTPS origin. Either a main domain or a subdomain works at the
site root. Replace every occurrence of `portal.example.invalid` in `cloudpanel.env.example`
and `earn.nginx.conf`. Set APP_URL to the HTTPS origin without a trailing slash,
and REVERB_ALLOWED_ORIGINS to its bare hostname. Keep SESSION_DOMAIN=null so
session cookies are scoped to this portal. Redirect any alternate names to the
chosen origin before login. A new origin has separate site permissions, offline
map packs and local drafts. Sync outstanding work on the old origin before a move.

## Before sending the client a link

1. Point DNS to the host. Install a valid TLS chain for the chosen hostname.
   Serve only Laravel's public directory. Update the sample paths, PHP-FPM
   listener and Reverb port for the actual server. Pass HTTPS through to PHP.
   With a TLS proxy, trust only your own proxy addresses. Verify that the proxy
   preserves Host, Authorization, the WebSocket upgrade and the application's
   Permissions-Policy header allowing geolocation for self.
2. Install the locked Composer dependencies, required PHP extensions, application
   assets and the configured spatial database and GIS files. Use the server's
   private .env and existing APP_KEY for upgrades. Disable debug, enable secure
   encrypted sessions, set up mail, grant storage and bootstrap/cache write
   access to the application user, and keep test users out of production.
3. Back up before migrations. From the Laravel directory run
   `php artisan migrate --force`, `php artisan optimize` and
   `php artisan earn:deploy-check`. Resolve each failed check. Restart PHP-FPM, the queue
   workers and Reverb after configuration changes. Configure the scheduler.
4. Open the HTTPS login page directly on a phone. Check the certificate and
   sign in with a verified account. Enable location services and grant the
   browser precise location permission for this origin. Tap **My location**
   outdoors. Confirm a marker, latitude, longitude and estimated uncertainty.
   Within grid coverage, compare eastings and northings to a known survey
   reference using the same datum and zone. Altitude depends on the device.
   Test denial and retry. For a new draft, confirm that a reading is staged
   without saving a report. Try the layer download and verify the chosen format.
5. Verify mail, private live updates, offline map saving, exports and sync using
   approved demo data. Configure the Android client to use the same HTTPS origin
   when building it. Browser permissions need to be granted for each hostname.
