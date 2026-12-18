<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => DB::table('field_fixes')->where('captured_at', '<', now()->utc()->subDay()->format('Y-m-d\TH:i:s.v\Z'))->delete())->hourly();
use App\Models\User;
use App\NorthCatalogue;
use App\PilotGeography;
use App\Spatial;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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
                ST_IsSimple(l.geom) AND ST_IsValid(l.geom) AS valid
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

Artisan::command('earn:demo-logins', function () {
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
        $user->forceFill(['name' => config("survey.workspaces.$role.role"), 'email' => $email, 'role' => $role, 'district' => in_array($role, ['community', 'district']) ? 'Gulu' : null, 'password' => $password])->save();
        $this->info("Created $email");
    }

    return 0;
})->purpose('Create separate localhost review accounts');
