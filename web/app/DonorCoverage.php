<?php

namespace App;

use RuntimeException;

final class DonorCoverage
{
    public const ROLES = ['central-admin', 'memd', 'uedcl'];

    public static function features(): ?array
    {
        $configured = config('survey.donor_file');
        if (! $configured) {
            return null;
        }
        $path = realpath($configured);
        if (! $path || ! is_file($path) || str_starts_with(strtolower($path), strtolower(realpath(public_path()).DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Donor release must be a private GeoJSON file.');
        }
        $json = file_get_contents($path);
        if ($json === false || ! hash_equals((string) config('survey.donor_sha256'), hash('sha256', $json))) {
            throw new RuntimeException('Donor release checksum mismatch.');
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($data['type'] ?? null) !== 'FeatureCollection' || empty($data['features']) || ! array_is_list($data['features']) || isset($data['crs'])) {
            throw new RuntimeException('Expected a nonempty WGS84 donor FeatureCollection.');
        }
        $features = [];
        foreach ($data['features'] as $feature) {
            $geometry = $feature['geometry'] ?? [];
            $properties = $feature['properties'] ?? [];
            $id = $properties['id'] ?? null;
            if (! is_string($id) || trim($id) === '' || isset($features[$id]) ||
                ! in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)) {
                throw new RuntimeException('Donor footprints require unique identifiers and polygon geometry.');
            }
            foreach (['project', 'source', 'as_of'] as $field) {
                if (! is_string($properties[$field] ?? null) || trim($properties[$field]) === '' || strlen($properties[$field]) > 160) {
                    throw new RuntimeException("Missing donor release metadata: $field.");
                }
            }
            $polygons = $geometry['type'] === 'Polygon' ? [$geometry['coordinates'] ?? []] : ($geometry['coordinates'] ?? []);
            if (! is_array($polygons) || ! $polygons) {
                throw new RuntimeException('Empty donor polygon.');
            }
            foreach ($polygons as $polygon) {
                if (! is_array($polygon) || ! $polygon) {
                    throw new RuntimeException('Donor polygon has no rings.');
                }
                foreach ($polygon as $ring) {
                    if (! is_array($ring) || ! array_is_list($ring) || count($ring) < 4 || $ring[0] !== $ring[count($ring) - 1]) {
                        throw new RuntimeException('Donor polygon rings must be closed.');
                    }
                    foreach ($ring as $point) {
                        if (! is_array($point) || ! array_is_list($point) || count($point) !== 2 ||
                            ! (is_float($point[0]) || is_int($point[0])) || ! (is_float($point[1]) || is_int($point[1])) ||
                            $point[0] < 29 || $point[0] > 36 || $point[1] < -2 || $point[1] > 5) {
                            throw new RuntimeException('Expected WGS84 Uganda longitude and latitude in donor rings.');
                        }
                    }
                }
            }
            $features[$id] = ['type' => 'Feature', 'geometry' => ['type' => $geometry['type'], 'coordinates' => $geometry['coordinates']],
                'properties' => array_intersect_key($properties, array_flip(['id', 'project', 'source', 'as_of']))];
        }

        return array_values($features);
    }

    /** @return list<string>|null Null indicates that no reviewed release is configured. */
    public static function at(float $longitude, float $latitude): ?array
    {
        $features = self::features();
        if ($features === null) {
            return null;
        }
        $projects = [];
        foreach ($features as $feature) {
            if (NorthCatalogue::contains($feature['geometry'], $longitude, $latitude)) {
                $projects[] = $feature['properties']['project'];
            }
        }

        return array_values(array_unique($projects));
    }
}
