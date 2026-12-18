<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class Spatial
{
    // KNN gives an upper bound. Re-rank all candidates inside that distance
    // with spheroidal ST_Distance so spherical index order cannot pick the winner.
    public static function inspect(float $x, float $y, array $points = [], array $lines = []): ?array
    {
        if (! config('survey.postgis') || ! extension_loaded('pdo_pgsql')) {
            return null;
        }
        try {
            $db = DB::connection('spatial');
            $row = $db->selectOne(<<<'SQL'
            WITH p AS (SELECT ST_SetSRID(ST_Point(?,?),4326)::geography AS g),
            seed AS (SELECT g, ST_Distance(a.geog,g,true)+0.01 AS radius FROM p CROSS JOIN LATERAL
              (SELECT geog FROM earn_grid ORDER BY geog <-> p.g LIMIT 1) a),
            best AS (SELECT kv,source_hash,g,ST_Distance(geog,g,true) AS metres,ST_ClosestPoint(geog,g,true) AS q
              FROM seed JOIN earn_grid ON ST_DWithin(geog,g,radius,true) ORDER BY metres,id LIMIT 1)
            SELECT kv,source_hash,metres,ST_X(q::geometry) AS x,ST_Y(q::geometry) AS y,degrees(ST_Azimuth(g,q)) AS bearing FROM best
            SQL, [$x, $y]);
            if (! $row || ! hash_equals(hash_file('sha256', public_path('map-data/north/distribution.json')), $row->source_hash)) {
                return null;
            }
            $distances = [];
            if ($points) {
                $rows = $db->select(<<<'SQL'
                SELECT a->>0 AS id,ST_Distance(ST_SetSRID(ST_Point(?,?),4326)::geography,
                ST_SetSRID(ST_Point((a->>1)::float8,(a->>2)::float8),4326)::geography,true) AS metres
                FROM jsonb_array_elements(?::jsonb) a
                SQL, [$x, $y, json_encode($points, JSON_THROW_ON_ERROR)]);
                foreach ($rows as $item) {
                    $distances[$item->id] = (float) $item->metres;
                }
            }
            $nearest = null;
            if ($lines) {
                $line = $db->selectOne(<<<'SQL'
                WITH p AS (SELECT ST_SetSRID(ST_Point(?,?),4326)::geography AS g),
                lines AS (SELECT a->>'id' AS id,ST_SetSRID(ST_GeomFromGeoJSON(a->>'geometry'),4326)::geography AS geom FROM jsonb_array_elements(?::jsonb) a),
                best AS (SELECT id,g,ST_Distance(g,geom,true) AS metres,ST_ClosestPoint(geom,g,true) AS q FROM lines,p ORDER BY metres LIMIT 1)
                SELECT id AS kv,metres,ST_X(q::geometry) AS x,ST_Y(q::geometry) AS y,degrees(ST_Azimuth(g,q)) AS bearing FROM best
                SQL, [$x, $y, json_encode(array_values(array_map(fn ($l) => ['id' => $l['id'], 'geometry' => ['type' => 'LineString', 'coordinates' => $l['coordinates']]], $lines)), JSON_THROW_ON_ERROR)]);
                if ($line) {
                    $nearest = self::result($line);
                }
            }
            $row->kv .= ' kV';

            return ['historical' => self::result($row), 'distances' => $distances, 'nearest' => $nearest];
        } catch (\Throwable $e) {
            // Query exceptions may contain private coordinates. Never log SQL or bindings.
            logger()->warning('PostGIS unavailable, using local geometry', ['type' => get_class($e)]);

            return null;
        }
    }

    private static function result(object $r): array
    {
        return ['id' => $r->kv, 'metres' => (float) $r->metres, 'bearing' => $r->bearing === null ? null : (float) $r->bearing, 'point' => [(float) $r->x, (float) $r->y]];
    }
}
