<?php

use Illuminate\Contracts\Console\Kernel;

// Run as a database maintainer. The portal never needs the maintenance password.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$cfg = config('database.connections.spatial');
$user = getenv('PGUSER');
$password = getenv('PGPASSWORD');
if (! $user || ! $password || $cfg['username'] !== 'earn_reader' || ! $cfg['password']) {
    throw new RuntimeException('Set the maintenance environment and read-only account.');
}
$db = new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']};sslmode={$cfg['sslmode']}", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$source = public_path('map-data/north/distribution.json');
$json = file_get_contents($source);
$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
$sha = hash('sha256', $json);
$db->beginTransaction();
$db->exec('CREATE EXTENSION IF NOT EXISTS postgis');
if (! $db->query("SELECT 1 FROM pg_roles WHERE rolname='earn_reader'")->fetchColumn()) {
    $db->exec('CREATE ROLE earn_reader LOGIN');
}
$db->exec('ALTER ROLE earn_reader PASSWORD '.$db->quote($cfg['password']));
$db->exec("ALTER ROLE earn_reader SET statement_timeout='4s'");
$db->exec('CREATE TABLE IF NOT EXISTS earn_grid (id integer PRIMARY KEY, kv text NOT NULL, source_hash text NOT NULL, geog geography(LineString,4326) NOT NULL)');
$db->exec('TRUNCATE earn_grid');
$insert = $db->prepare('INSERT INTO earn_grid VALUES(?,?,?,ST_SetSRID(ST_GeomFromGeoJSON(?),4326)::geography)');
$n = 0;
foreach ($data['lines'] as $id => [$volts,$status,$kv,$coords]) {
    if ($status !== 'Operational') {
        continue;
    }
    $insert->execute([$id, $kv, $sha, json_encode(['type' => 'LineString', 'coordinates' => $coords], JSON_THROW_ON_ERROR)]);
    $n++;
}
if (! $n) {
    throw new RuntimeException('No operational lines');
}
$db->exec('CREATE INDEX IF NOT EXISTS earn_grid_gix ON earn_grid USING gist(geog)');
$db->exec('GRANT SELECT ON earn_grid TO earn_reader');
$db->exec('ANALYZE earn_grid');
$db->commit();
echo "$n operational lines indexed\n";
