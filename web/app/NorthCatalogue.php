<?php

namespace App;

final class NorthCatalogue
{
    private static function read(string $file): array
    {
        return json_decode(file_get_contents(public_path("map-data/north/$file.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function units(): array
    {
        return self::read('districts')['features'];
    }

    public static function names(): array
    {
        return array_column(array_column(self::units(), 'properties'), 'name');
    }

    public static function villages(?string $district): array
    {
        $locations = [];
        foreach (self::units() as $unit) {
            $name = $unit['properties']['name'];
            if ($district !== null && $name !== $district) {
                continue;
            }
            foreach (self::read($unit['properties']['file'])['places'] as $place) {
                foreach ($place['villages'] as $village) {
                    $row = ['district' => $name, 'county' => $place['county'], 'subcounty' => $place['subcounty'], 'parish' => $place['parish'], 'village' => $village];
                    if ($unit['properties']['kind'] === 'city' && $row['county'] === '') {
                        $row['county'] = 'Not applicable (city)';
                    }
                    if (in_array('', $row, true) || in_array(null, $row, true)) {
                        continue;
                    }
                    $code = 'north-'.substr(hash('sha256', json_encode(array_values($row), JSON_THROW_ON_ERROR)), 0, 24);
                    $locations[$code] = $row;
                }
            }
        }

        return $locations;
    }

    public static function districtAt(float $x, float $y, ?array $units = null): ?string
    {
        // City polygons precede overlapping districts in the reference index.
        foreach ($units ?? self::units() as $feature) {
            [$w,$s,$e,$n] = $feature['bbox'];
            if ($x < $w || $x > $e || $y < $s || $y > $n) {
                continue;
            }
            if (self::contains($feature['geometry'], $x, $y)) {
                return $feature['properties']['name'];
            }
        }

        return null;
    }

    public static function contains(array $geometry, float $x, float $y): bool
    {
        foreach ($geometry['type'] === 'Polygon' ? [$geometry['coordinates']] : $geometry['coordinates'] as $polygon) {
            $inside = false;
            foreach ($polygon as $ring) {
                [$a,$b] = $ring[count($ring) - 1];
                foreach ($ring as [$c,$d]) {
                    if (($d > $y) !== ($b > $y) && $x < $c + ($a - $c) * ($y - $d) / ($b - $d)) {
                        $inside = ! $inside;
                    }
                    [$a,$b] = [$c, $d];
                }
            }
            if ($inside) {
                return true;
            }
        }

        return false;
    }
}
