<?php

namespace App;

final class Arc1960
{
    public const SRID = 21096;

    /**
     * Apply the same Uganda transformation as the field and web maps.
     *
     * @return array{float, float}|null Easting and northing in metres.
     */
    public static function project(float $longitude, float $latitude): ?array
    {
        if ($longitude < 30 || $longitude > 36 || $latitude < 0 || $latitude > 5) {
            return null;
        }

        static $terms;
        $terms ??= json_decode(file_get_contents(resource_path('gis/arc1960-coefficients.json')), true, 512, JSON_THROW_ON_ERROR);
        $x = ($longitude - 33) / 3;
        $y = ($latitude - 2.5) / 2.5;
        $easting = $northing = 0;
        $index = 0;
        for ($i = 0; $i < 8; $i++) {
            for ($j = 0; $j < 8 - $i; $j++) {
                $weight = $x ** $i * $y ** $j;
                [$east, $north] = $terms[$index++];
                $easting += $weight * $east;
                $northing += $weight * $north;
            }
        }

        return [$easting, $northing];
    }

    /** @return list<array{float, float}|null> */
    public static function vertices(array $vertices): array
    {
        return array_map(fn (array $point) => self::project($point[0], $point[1]), $vertices);
    }

    /** @return list<array{float, float}|null> */
    public static function reportPoints(array $points): array
    {
        return array_map(fn (array $point) => isset($point['longitude'], $point['latitude'])
            ? self::project($point['longitude'], $point['latitude']) : null, $points);
    }
}
