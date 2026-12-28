<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => DB::table('field_fixes')->where('captured_at', '<', now()->utc()->subDay()->format('Y-m-d\TH:i:s.v\Z'))->delete())->hourly();
use App\DonorCoverage;
use App\Models\User;
use App\NorthCatalogue;
use App\PilotGeography;
use App\Spatial;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('earn:deploy-check', function () {
    $files = [
        public_path('survey.css'), public_path('survey.js'), public_path('planner.js'),
        public_path('agency-map.js'), public_path('grid.js'), public_path('sw.js'),
        public_path('maplibre/maplibre-gl.js'), public_path('vendor/pusher.min.js'),
        public_path('vendor/cesium/Cesium.js'), public_path('map-data/north/districts.json'),
        public_path('map-data/north/distribution.json'), public_path('map-data/north/elevation.bin'),
        resource_path('gis/arc1960-coefficients.json'),
    ];
    $checks = ['Application key' => filled(config('app.key'))];
    foreach ($files as $file) {
        $checks[str_replace(base_path().DIRECTORY_SEPARATOR, '', $file)] = is_file($file) && is_readable($file);
    }
    try {
        $districtFiles = array_map(fn ($unit) => '/map-data/north/'.$unit['properties']['file'].'.json', NorthCatalogue::units());
        $globeFiles = json_decode(file_get_contents(public_path('vendor/cesium/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach (['Offline district assets' => $districtFiles, 'Offline 3D assets' => $globeFiles] as $label => $assetPaths) {
            $checks[$label] = is_array($assetPaths) && count($assetPaths) > 0
                && collect($assetPaths)->every(fn ($asset) => is_string($asset) && is_readable(public_path(ltrim($asset, '/'))));
        }
    } catch (Throwable) {
        $checks['Offline asset catalogues'] = false;
    }
    foreach ([storage_path('framework/cache/data'), storage_path('framework/views'), storage_path('logs'), app()->bootstrapPath('cache')] as $folder) {
        $checks[str_replace(base_path().DIRECTORY_SEPARATOR, '', $folder).' writable'] = is_dir($folder) && is_writable($folder);
    }
    try {
        $migrations = array_map(fn ($file) => basename($file, '.php'), glob(database_path('migrations/*.php')));
        $checks['Database and release migrations'] = Schema::hasTable('migrations')
            && ! array_diff($migrations, DB::table('migrations')->pluck('migration')->all());
    } catch (Throwable) {
        $checks['Database and release migrations'] = false;
    }
    if (app()->environment('production')) {
        $checks['HTTPS, secure sessions and debug disabled'] = parse_url(config('app.url'), PHP_URL_SCHEME) === 'https'
            && ! config('app.debug') && config('session.encrypt') && config('session.secure') && config('session.http_only');
    }
    foreach ($checks as $label => $passed) {
        $this->line(($passed ? 'PASS  ' : 'FAIL  ').$label);
    }

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Check release assets, database migrations and runtime configuration');

Artisan::command('earn:create-user {email} {role} {--district=}', function () {
    $email = strtolower(trim($this->argument('email')));
    $role = $this->argument('role');
    $district = $this->option('district');
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || str_ends_with($email, '@survey.test') || User::where('email', $email)->exists()) {
        $this->error('Provide an unused email address for a named account.');

        return 1;
    }
    if (! array_key_exists($role, config('survey.workspaces'))) {
        $this->error('Choose a configured portal role.');

        return 1;
    }
    if (($district !== null && ! in_array($district, NorthCatalogue::names(), true)) ||
        ($district === null && in_array($role, ['community', 'district'], true))) {
        $this->error('Provide a district from the portal catalogue for field or district access.');

        return 1;
    }
    $name = trim((string) $this->ask('Full name'));
    $password = (string) $this->secret('Password (at least 14 characters)', false);
    if ($name === '' || strlen($name) > 255 || strlen($password) < 14 || strlen($password) > 72 ||
        $password !== $this->secret('Repeat password', false)) {
        $this->error('Provide a valid name and matching passwords of 14–72 bytes.');

        return 1;
    }

    $user = new User;
    $user->forceFill(compact('name', 'email', 'role', 'district', 'password'))->save();
    $this->info("Created {$email} with {$role} access.");

    return 0;
})->purpose('Create a named portal account without placing the password in shell history');

Artisan::command('earn:verify-network {roster}', function (PilotGeography $geography) {
    $path = config('survey.network_file');
    if (! $path || ! is_file($path) || ! is_file($this->argument('roster'))) {
        $this->error('Provide EARN_NETWORK_FILE and the approved JSON roster.');

        return 1;
    }
    $names = json_decode(file_get_contents($this->argument('roster')), true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($names) || ! array_is_list($names) || count($names) !== 31 || count(array_filter($names, 'is_string')) !== 31 || count(array_unique($names)) !== 31 || array_diff($names, NorthCatalogue::names())) {
        $this->error('Expected 31 unique district or city names from the administrative catalogue.');

        return 1;
    }
    $hash = hash_file('sha256', $path);
    $lines = $geography->distributionLines();
    $rows = DB::connection('spatial')->select(<<<'SQL'
        WITH areas AS MATERIALIZED (
            SELECT a->'properties'->>'name' AS name,ST_MakeValid(ST_GeomFromGeoJSON(a->'geometry')) AS geom
            FROM jsonb_array_elements(?::jsonb->'features') a
        ), lines AS MATERIALIZED (
            SELECT l->>'district' AS district,l->>'id' AS id,
            ST_GeomFromGeoJSON(jsonb_build_object('type','LineString','coordinates',l->'coordinates')) AS geom
            FROM jsonb_array_elements(?::jsonb) l
        ), checked AS (
            SELECT id,district,ST_Length(ST_CollectionExtract(ST_Intersection(l.geom,a.geom),2)::geography) AS metres,
                ST_IsSimple(l.geom) AND ST_IsValid(l.geom)
                AND COALESCE(ST_Length(ST_CollectionExtract(ST_Difference(l.geom,a.geom),2)::geography),0) <= 1 AS valid
            FROM lines l JOIN areas a ON l.district=a.name
        )
        SELECT district, count(*) AS features, count(*) FILTER (WHERE NOT valid OR metres<=0) AS invalid,
            round(sum(metres)::numeric/1000,2) AS km
        FROM checked GROUP BY district ORDER BY district
        SQL, [file_get_contents(public_path('map-data/north/districts.json')), json_encode($lines, JSON_THROW_ON_ERROR)]);
    $byName = collect($rows)->keyBy('district');
    $fail = collect($rows)->sum('invalid') > 0 || collect($rows)->sum('features') !== count($lines);
    foreach ($names as $name) {
        $row = $byName->get($name);
        if (! $row) {
            $fail = true;
            $this->error("$name missing");
        } else {
            $this->line("$name · $row->features features · $row->km km inside boundary · $row->invalid invalid");
        }
    }
    if ($fail || $hash !== hash_file('sha256', $path)) {
        $this->error('Coverage or geometry check failed.');

        return 1;
    }
    $this->info("Geometry checks passed. Confirm survey provenance independently. SHA-256 $hash");

    return 0;
})->purpose('Verify distribution geometry against the approved 31-area roster');

Artisan::command('earn:verify-donors {roster}', function () {
    $roster = $this->argument('roster');
    $names = is_file($roster) ? json_decode(file_get_contents($roster), true, 512, JSON_THROW_ON_ERROR) : null;
    if (! is_array($names) || ! array_is_list($names) || count($names) !== 31 ||
        count(array_filter($names, 'is_string')) !== 31 || count(array_unique($names)) !== 31 ||
        array_diff($names, NorthCatalogue::names())) {
        $this->error('Provide the approved 31-area JSON roster.');

        return 1;
    }
    $features = DonorCoverage::features();
    if (! $features) {
        $this->error('Configure a private donor release and its approved checksum.');

        return 1;
    }
    $connection = DB::connection('spatial');
    $data = json_encode($features, JSON_THROW_ON_ERROR);
    $invalid = $connection->selectOne(<<<'SQL'
        SELECT count(*) AS total
        FROM jsonb_array_elements(?::jsonb) AS feature
        CROSS JOIN LATERAL (SELECT ST_GeomFromGeoJSON(feature->'geometry') AS geom) AS donor
        WHERE NOT ST_IsValid(donor.geom) OR ST_IsEmpty(donor.geom)
        SQL, [$data]);
    if ((int) $invalid->total > 0) {
        $this->error('Donor release contains invalid or empty polygons.');

        return 1;
    }
    $areas = array_values(array_filter(NorthCatalogue::units(), fn ($area) => in_array($area['properties']['name'], $names, true)));
    $rows = $connection->select(<<<'SQL'
        WITH boundaries AS (
            SELECT feature->'properties'->>'name' AS name,
                   ST_MakeValid(ST_GeomFromGeoJSON(feature->'geometry')) AS geom
            FROM jsonb_array_elements(?::jsonb) AS feature
        ), donor AS (
            SELECT feature->'properties'->>'project' AS project,
                   ST_GeomFromGeoJSON(feature->'geometry') AS geom
            FROM jsonb_array_elements(?::jsonb) AS feature
        )
        SELECT b.name, count(DISTINCT d.project) AS projects
        FROM boundaries b LEFT JOIN donor d
        ON ST_Intersects(b.geom,d.geom) AND NOT ST_Touches(b.geom,d.geom)
        GROUP BY b.name ORDER BY b.name
        SQL, [json_encode($areas, JSON_THROW_ON_ERROR), $data]);
    foreach ($rows as $row) {
        $this->line("$row->name · $row->projects intersecting projects");
    }
    $this->info('Geometry checks passed. Zero matches means no overlap in this release, subject to custodian review.');

    return 0;
})->purpose('Audit private donor footprint validity and overlap for the approved 31 areas');

Artisan::command('earn:verify-track {email} {trip} {expected}', function () {
    $trip = strtolower($this->argument('trip'));
    $expected = filter_var($this->argument('expected'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $user = User::where('email', $this->argument('email'))->where('role', 'community')->first();
    if (! $user || ! Str::isUuid($trip) || $expected === false) {
        $this->error('Provide a community account email, a trip UUID and a positive expected count.');

        return 1;
    }
    $fixes = DB::table('field_fixes')->where('user_id', $user->id)->where('trip', $trip);
    $count = (clone $fixes)->count();
    $unique = $fixes->distinct()->count('captured_at');
    $this->line("Trip rows $count · unique capture times $unique · expected $expected");

    return $count === $expected && $count === $unique ? 0 : 1;
})->purpose('Verify GPS replay counts without printing coordinates');

Artisan::command('earn:preflight {--roster=}', function () {
    $origin = config('app.url');
    $host = parse_url($origin, PHP_URL_HOST);
    $socket = config('reverb.apps.apps.0');
    $checks = [
        'Production mode' => app()->environment('production') && ! config('app.debug'),
        'HTTPS canonical hostname' => is_string($host) && $origin === 'https://'.$host && str_contains($host, '.')
            && ! filter_var($host, FILTER_VALIDATE_IP) && ! str_ends_with($host, '.invalid')
            && ! str_ends_with($host, '.test') && ! str_ends_with($host, '.local'),
        'Encrypted server-side sessions' => config('session.encrypt') && config('session.secure') &&
            config('session.http_only') && in_array(config('session.driver'), ['redis', 'database'], true),
        'Private broadcaster' => config('broadcasting.default') === 'reverb' && ! empty($socket['app_id']) &&
            ! empty($socket['key']) && strlen((string) ($socket['secret'] ?? '')) >= 32 &&
            ($socket['allowed_origins'] ?? []) === [$host],
        'TLS websocket proxy' => (int) config('survey.socket_port') === 443 &&
            config('reverb.servers.reverb.host') === '127.0.0.1' &&
            (int) config('reverb.servers.reverb.port') === 18086 &&
            config('broadcasting.connections.reverb.options.host') === '127.0.0.1' &&
            (int) config('broadcasting.connections.reverb.options.port') === 18086,
        'Persistent queue' => in_array(config('queue.default'), ['redis', 'database'], true),
        'PostGIS operational index' => config('survey.postgis') && Spatial::inspect(32.304427, 2.770239) !== null,
    ];
    try {
        $checks['Database without pilot accounts'] = ! DB::table('users')->where('email', 'like', '%@survey.test')->exists();
    } catch (Throwable) {
        $checks['Database without pilot accounts'] = false;
    }
    $network = config('survey.network_file');
    $roster = $this->option('roster');
    $checks['Pinned utility network'] = $network && is_file($network) &&
        ! str_starts_with(realpath($network), realpath(public_path()).DIRECTORY_SEPARATOR) &&
        hash_equals((string) config('survey.network_sha256'), hash_file('sha256', $network));
    $checks['31-area geometry audit'] = $checks['Pinned utility network'] && $roster && is_file($roster) &&
        $this->call('earn:verify-network', ['roster' => $roster]) === 0;
    foreach ($checks as $label => $ok) {
        $this->line(($ok ? 'PASS  ' : 'FAIL  ').$label);
    }

    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Check government release configuration without displaying credentials');

Artisan::command('earn:demo-logins {--verified-local : Preverify newly created localhost fixture accounts}', function () {
    if (! app()->environment('local', 'testing') || ! preg_match('/^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/', config('app.url'))) {
        $this->error('Only available for a localhost pilot.');

        return 1;
    }
    $password = getenv('EARN_DEMO_PASSWORD');
    if (! $password || strlen($password) < 10) {
        return 1;
    }
    foreach (['admin' => 'central-admin', 'field' => 'community', 'plan' => 'uedcl', 'district' => 'district', 'energy' => 'memd', 'transmission' => 'uetcl', 'regulator' => 'era', 'developer' => 'off-grid'] as $alias => $role) {
        $email = $alias.'@survey.test';
        if (User::where('email', $email)->exists()) {
            $this->line("Existing account left unchanged: $email");

            continue;
        }
        $user = new User;
        $user->forceFill(['name' => config("survey.workspaces.$role.role"), 'email' => $email, 'role' => $role, 'district' => in_array($role, ['community', 'district']) ? 'Gulu' : null, 'password' => $password,
            'email_verified_at' => $this->option('verified-local') ? now() : null])->save();
        $this->info("Created $email");
    }

    return 0;
})->purpose('Create separate localhost review accounts');
