<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection('spatial');
$dir = public_path('map-data/north/');
foreach (['districts', 'distribution', 'atlas'] as $name) {
    if (hash_file('sha256', $dir.$name.'.json') !== hash_file('sha256', base_path('../app/assets/'.$name.'.json'))) {
        throw new RuntimeException("Mismatched mobile data $name");
    }
}
$db->beginTransaction();
$db->statement('CREATE TEMP TABLE coverage_lines (status text, volts int, geom geometry) ON COMMIT DROP');
foreach (['distribution', 'atlas'] as $name) {
    $lines = json_decode(file_get_contents($dir.$name.'.json'), true, 512, JSON_THROW_ON_ERROR)['lines'];
    $db->insert("INSERT INTO coverage_lines SELECT coalesce(?::text,l->>1),(l->>0)::int, ST_SetSRID(ST_GeomFromGeoJSON(jsonb_build_object('type','LineString','coordinates',l->3)),4326) FROM jsonb_array_elements(?::jsonb) l", [$name === 'atlas' ? 'OSM' : null, json_encode($lines, JSON_THROW_ON_ERROR)]);
}
$db->statement('CREATE INDEX ON coverage_lines USING gist(geom)');
$db->statement('ANALYZE coverage_lines');
$rows = $db->select("WITH areas AS MATERIALIZED (SELECT a->'properties'->>'name' AS name, ST_MakeValid(ST_GeomFromGeoJSON(a->'geometry')) AS boundary FROM jsonb_array_elements(?::jsonb->'features') a)
SELECT name,status,volts,count(*) AS total,
round(sum(ST_Length(ST_CollectionExtract(ST_Intersection(boundary,geom),2)::geography,true))::numeric/1000,3) AS km
FROM areas JOIN coverage_lines ON ST_Intersects(boundary,geom) GROUP BY name,status,volts ORDER BY name,status,volts", [file_get_contents($dir.'districts.json')]);
$db->commit();
$result = [];
$register = fopen('php://temp', 'w+');
fputcsv($register, ['District or city', 'Dataset', 'Status', 'Voltage (V)', 'Intersecting features', 'Clipped length (km)'], ',', '"', '');
foreach ($rows as $row) {
    $result[$row->name][$row->status][$row->volts] = $row->total;
    $osm = $row->status === 'OSM';
    fputcsv($register, [$row->name, $osm ? 'OSM 2026-12-16' : 'GIZ ESGWG 2023', $osm ? 'Unverified' : $row->status, $row->volts ?: 'Unknown', $row->total, $row->km], ',', '"', '');
}
rewind($register);
file_put_contents($dir.'electricity-register.csv', stream_get_contents($register));
fclose($register);
$json = json_encode($result, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
file_put_contents(base_path('../app/assets/coverage.json'), $json);
file_put_contents($dir.'coverage.json', $json);
echo count($result)." districts and cities with reference features\n";
