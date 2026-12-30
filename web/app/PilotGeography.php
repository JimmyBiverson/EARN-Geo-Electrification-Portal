<?php

namespace App;

use App\Models\SurveyReport;
use Illuminate\Support\Collection;

class PilotGeography
{
    public function locate(array $locations, float $longitude, float $latitude): ?array
    {
        $extents = config('survey.pilot_extents');
        foreach ($locations as $code => $location) {
            if (! isset($extents[$code])) {
                continue;
            }
            [$west, $south, $east, $north] = $extents[$code];
            if ($longitude >= $west && $longitude <= $east && $latitude >= $south && $latitude <= $north) {
                return ['code' => $code] + $location;
            }
        }

        return null;
    }

    public function mapLayers(array $locations, bool $includeNetwork = true): array
    {
        $areas = [];
        foreach ($locations as $code => $location) {
            $extent = config('survey.pilot_extents.'.$code);
            if (! $extent) {
                continue;
            }
            [$west, $south, $east, $north] = $extent;
            $areas[] = $this->feature('Polygon', [[
                [$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south],
            ]], ['district' => $location['district']]);
        }

        $network = array_map(fn (array $line): array => $this->feature(
            'LineString', $line['coordinates'], ['id' => $line['id'], 'kind' => $line['kind'], 'class' => $line['class'] ?? null,
                'name' => $line['name'] ?? $line['id'],
                'district' => $line['district'] ?? null,
                'volts' => $line['volts'] ?? null,
                'status' => $line['status'] ?? ($line['kind'] === 'Proposed' ? 'Proposed' : null),
                'source' => $line['source'] ?? (config('survey.network_file') ? 'Imported utility network' : 'Demo network · illustrative only'),
            ],
        ), $includeNetwork ? $this->networkForWorkspace($locations) : []);

        return [
            'areas' => ['type' => 'FeatureCollection', 'features' => $areas],
            'network' => ['type' => 'FeatureCollection', 'features' => $network],
        ];
    }

    public function checks(SurveyReport $report, array $locations, Collection $candidates): array
    {
        $point = $report->points[0];
        $longitude = (float) $point['longitude'];
        $latitude = (float) $point['latitude'];
        $match = $this->locate($locations, $longitude, $latitude);
        $districtAtPoint = NorthCatalogue::districtAt($longitude, $latitude);
        $limit = max(100, min(200, (int) config('survey.duplicate_radius_metres')));
        $lines = array_filter($this->networkForWorkspace($locations), fn ($line) => $line['kind'] === 'Distribution' && (config('survey.network_file') || $line['district'] === $report->district));
        $spatial = Spatial::inspect($longitude, $latitude, $candidates->map(fn ($r) => [$r->id, $r->points[0]['longitude'], $r->points[0]['latitude']])->values()->all(), $lines);
        $nearby = [];
        foreach ($candidates as $candidate) {
            $other = $candidate->points[0];
            $distance = $spatial['distances'][$candidate->id] ?? $this->distance($longitude, $latitude, $other['longitude'], $other['latitude']);
            if ($distance <= $limit) {
                $nearby[] = ['id' => $candidate->id, 'title' => $candidate->title, 'metres' => $distance];
            }
        }
        usort($nearby, fn (array $a, array $b): int => $a['metres'] <=> $b['metres']);

        $nearest = $spatial['nearest'] ?? $this->nearest($longitude, $latitude, $lines);
        $historical = $spatial['historical'] ?? $this->nearest($longitude, $latitude, $this->historicalLines());

        return [
            'engine' => $spatial ? 'PostGIS · WGS84 spheroid' : 'Local estimate',
            'historical' => $historical,
            'reference_district' => $districtAtPoint,
            'inside_district' => $districtAtPoint === $report->district,
            'donors' => $this->donorsForWorkspace($longitude, $latitude),
            'match' => $match, 'matches_location' => $match && $match['code'] === $report->location_code,
            'nearby' => $nearby, 'radius' => $limit, 'nearest' => $nearest,
        ];
    }

    private function historicalLines(): iterable
    {
        $data = json_decode(file_get_contents(public_path('map-data/north/distribution.json')), true, 512, JSON_THROW_ON_ERROR);
        foreach ($data['lines'] as [$volts,$status,$kv,$coordinates]) {
            if ($status === 'Operational') {
                yield ['id' => $kv.' kV', 'coordinates' => $coordinates];
            }
        }
    }

    private function nearest(float $longitude, float $latitude, iterable $lines): ?array
    {
        $nearest = null;
        foreach ($lines as $line) {
            $vertices = $line['coordinates'];
            for ($i = 1; $i < count($vertices); $i++) {
                $start = $vertices[$i - 1];
                $end = $vertices[$i];
                $xScale = cos(deg2rad($latitude));
                $dx = ($end[0] - $start[0]) * $xScale;
                $dy = $end[1] - $start[1];
                $lengthSquared = $dx ** 2 + $dy ** 2;
                $fraction = $lengthSquared > 0
                    ? max(0, min(1, (($longitude - $start[0]) * $xScale * $dx + ($latitude - $start[1]) * $dy) / $lengthSquared))
                    : 0;
                $target = [$start[0] + ($end[0] - $start[0]) * $fraction, $start[1] + $dy * $fraction];
                $distance = $this->distance($longitude, $latitude, ...$target);
                if ($nearest === null || $distance < $nearest['metres']) {
                    $east = ($target[0] - $longitude) * $xScale;
                    $north = $target[1] - $latitude;
                    $nearest = [
                        'id' => $line['id'], 'metres' => $distance, 'point' => $target,
                        'bearing' => $distance > 0.005 ? fmod(rad2deg(atan2($east, $north)) + 360, 360) : null,
                    ];
                }
            }
        }

        return $nearest;
    }

    private ?array $lines = null;

    public function distributionLines(): array
    {
        if ($this->lines !== null) {
            return $this->lines;
        }
        $path = config('survey.network_file');
        if (! $path) {
            return app()->environment('production') ? [] : config('survey.pilot_network');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new \RuntimeException('The configured distribution file is unreadable.');
        }
        $json = file_get_contents($path);
        if (app()->environment('production') && ! hash_equals((string) config('survey.network_sha256'), hash('sha256', $json))) {
            throw new \RuntimeException('Unverified distribution network release');
        }
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($data['type'] ?? null) !== 'FeatureCollection' || empty($data['features']) || ! is_array($data['features'])) {
            throw new \InvalidArgumentException('Expected nonempty network FeatureCollection');
        }
        $districts = NorthCatalogue::names();
        $lines = [];
        foreach ($data['features'] as $index => $feature) {
            $p = $feature['properties'] ?? [];
            $points = $feature['geometry']['coordinates'] ?? null;
            if (($feature['geometry']['type'] ?? null) !== 'LineString' || ! is_array($points) || ! array_is_list($points) || count($points) < 2 ||
                ! is_string($p['id'] ?? null) || trim($p['id']) === '' || isset($lines[$p['id']]) ||
                ! in_array($p['district'] ?? null, $districts, true) ||
                ! in_array($p['class'] ?? null, ['MV', 'LV'], true)) {
                throw new \InvalidArgumentException("Invalid or duplicate distribution feature $index");
            }
            foreach ($points as $xy) {
                if (! is_array($xy) || ! array_is_list($xy) || count($xy) !== 2 || ! is_numeric($xy[0]) || ! is_numeric($xy[1]) ||
                    is_string($xy[0]) || is_string($xy[1]) || $xy[0] < 29 || $xy[0] > 36 || $xy[1] < -2 || $xy[1] > 5) {
                    throw new \InvalidArgumentException("Expected Uganda longitude, latitude at feature $index");
                }
            }
            $lines[$p['id']] = ['id' => $p['id'], 'district' => $p['district'], 'kind' => 'Distribution', 'class' => $p['class'], 'coordinates' => $points,
                'volts' => $this->lineVolts($p),
                'name' => $this->lineText($p['name'] ?? null),
                'status' => $this->lineText($p['status'] ?? null),
                'source' => $this->lineText($p['source'] ?? null),
            ];
        }

        return $this->lines = array_values($lines);
    }

    private function network(array $locations): array
    {
        $districts = array_column($locations, 'district');

        return array_values(array_filter($this->distributionLines(), fn (array $line): bool => in_array($line['district'], $districts, true)));
    }

    private function networkForWorkspace(array $locations): array
    {
        try {
            return $this->network($locations);
        } catch (\RuntimeException|\InvalidArgumentException|\JsonException $error) {
            report($error);

            return [];
        }
    }

    private function donorsForWorkspace(float $longitude, float $latitude): ?array
    {
        try {
            return DonorCoverage::at($longitude, $latitude);
        } catch (\RuntimeException|\JsonException $error) {
            report($error);

            return null;
        }
    }

    private function feature(string $type, array $coordinates, array $properties): array
    {
        return ['type' => 'Feature', 'geometry' => ['type' => $type, 'coordinates' => $coordinates], 'properties' => $properties];
    }

    private function distance(float $longitude, float $latitude, float $otherLongitude, float $otherLatitude): float
    {
        $h = sin(deg2rad($otherLatitude - $latitude) / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($otherLatitude)) * sin(deg2rad($otherLongitude - $longitude) / 2) ** 2;

        return 6371008.8 * 2 * asin(sqrt(min(1, $h)));
    }

    private function lineText(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 250) : null;
    }

    private function lineVolts(array $properties): ?int
    {
        // A voltage class (e.g. MV) is not a numeric equipment rating.
        $raw = $properties['volts'] ?? $properties['voltage_v'] ?? null;
        if ($raw === null && is_numeric($properties['voltage_kv'] ?? null)) {
            $raw = $properties['voltage_kv'] * 1000;
        }
        if (! is_numeric($raw) || $raw <= 0 || $raw > 10000000 || (float) $raw !== (float) (int) $raw) {
            return null;
        }

        return (int) $raw;
    }
}
