<?php

namespace App\Http\Controllers;

use App\DonorCoverage;
use App\NorthCatalogue;
use App\PilotGeography;
use App\ReportExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class LayerExportController extends Controller
{
    public const LAYERS = [
        'boundaries' => 'District and city boundaries',
        'counties' => 'County boundaries',
        'subcounties' => 'Sub-county and division boundaries',
        'parishes' => 'Parish and ward boundaries',
        'distribution-2023' => 'Operational distribution (2023)',
        'projects-2023' => 'Proposed and construction reference (2023)',
        'osm-lines' => 'OpenStreetMap power lines',
        'osm-assets' => 'OpenStreetMap power assets',
        'places' => 'Named settlements',
        'roads' => 'Reference roads',
        'proposals' => 'Portal proposed routes',
        'utility-network' => 'Restricted imported utility network',
        'field-tracks' => 'Recent GPS fixes',
        'regulation' => 'Tariff and regulatory records',
        'off-grid' => 'Off-grid and mini-grid sites',
        'donors' => 'Donor project footprints',
    ];

    public function __invoke(Request $request, PilotGeography $geography): Response
    {
        $role = $request->user()->role;
        abort_unless(config('agency.'.$role), 403);
        $data = $request->validate([
            'layer' => ['required', Rule::in(array_keys(self::LAYERS))],
            'format' => 'required|in:csv,kml,kmz,geojson,gpkg,shp,gdb',
        ]);
        $layer = $data['layer'];
        if (isset(AgencyRecordController::LABELS[$layer])) {
            AgencyRecordController::access($request->user(), $layer);
        }
        if ($layer === 'donors') {
            abort_unless(in_array($role, DonorCoverage::ROLES, true), 403);
        }
        if ($layer === 'utility-network') {
            abort_unless(config('agency.'.$role.'.network') === 'edit' && in_array($role, ['central-admin', 'memd', 'uedcl'], true), 403);
        }
        if ($layer === 'field-tracks') {
            abort_unless($role === 'central-admin', 403);
        }
        if ($layer === 'proposals') {
            abort_unless(config('agency.'.$role.'.proposals'), 403);
        }

        return ReportExport::layer($data['format'], $layer, $this->features($layer, $geography));
    }

    private function features(string $layer, PilotGeography $geography): array
    {
        if (isset(AgencyRecordController::LABELS[$layer])) {
            return AgencyRecordController::features($layer);
        }
        if ($layer === 'donors') {
            return DonorCoverage::features() ?? [];
        }
        if ($layer === 'boundaries') {
            return NorthCatalogue::units();
        }
        $levels = ['counties' => 'county', 'subcounties' => 'subcounty', 'parishes' => 'parish'];
        if (isset($levels[$layer])) {
            $features = [];
            foreach (NorthCatalogue::units() as $unit) {
                $reference = $this->reference($unit['properties']['file']);
                foreach ($reference[$levels[$layer]] as $feature) {
                    $feature['properties']['district'] = $unit['properties']['name'];
                    $features[] = $feature;
                }
            }

            return $features;
        }
        if ($layer === 'proposals') {
            return LineProposalController::latest()->map(fn ($row) => $this->feature('LineString',
                json_decode($row->vertices, true, 512, JSON_THROW_ON_ERROR), ['id' => $row->id, 'name' => $row->name, 'volts' => $row->volts, 'revision' => $row->revision],
            ))->all();
        }
        if ($layer === 'field-tracks') {
            return DB::table('field_fixes')
                ->where('captured_at', '>=', now()->utc()->subDay()->format('Y-m-d\TH:i:s.v\Z'))
                ->orderByDesc('captured_at')->limit(5000)->get()
                ->map(fn ($row) => $this->feature('Point', [(float) $row->longitude, (float) $row->latitude], [
                    'trip' => $row->trip, 'captured' => $row->captured_at, 'accuracy' => $row->accuracy,
                    'easting' => $row->arc1960_easting, 'northing' => $row->arc1960_northing,
                ]))->all();
        }
        if ($layer === 'utility-network') {
            return array_map(fn (array $line) => $this->feature('LineString', $line['coordinates'],
                array_diff_key($line, ['coordinates' => true]),
            ), $geography->distributionLines());
        }
        if (in_array($layer, ['distribution-2023', 'projects-2023'], true)) {
            $reference = $this->reference('distribution');
            $features = [];
            foreach ($reference['lines'] as $id => [$volts, $status, $label, $path]) {
                if (($status === 'Operational') === ($layer === 'distribution-2023')) {
                    $features[] = $this->feature('LineString', $path, [
                        'id' => $id, 'volts' => $volts, 'status' => $status, 'label' => $label,
                        'source' => $reference['source'], 'license' => $reference['license'],
                    ]);
                }
            }

            return $features;
        }

        $atlas = $this->reference('atlas');
        $source = ['source' => '© OpenStreetMap contributors', 'license' => 'ODbL 1.0'];

        return match ($layer) {
            'osm-lines' => array_map(fn ($r) => $this->feature('LineString', $r[3], $source + ['volts' => $r[0], 'kind' => $r[1], 'name' => $r[2]]), $atlas['lines']),
            'osm-assets' => array_map(fn ($r) => $this->feature('Point', [$r[0], $r[1]], $source + ['kind' => $r[2], 'name' => $r[3], 'volts' => $r[4]]), $atlas['assets']),
            'places' => array_map(fn ($r) => $this->feature('Point', [$r[0], $r[1]], $source + ['kind' => $r[2], 'name' => $r[3]]), $atlas['places']),
            'roads' => array_map(fn ($r) => $this->feature('LineString', $r[1], $source + ['kind' => $r[0]]), $atlas['roads']),
        };
    }

    private function reference(string $name): array
    {
        return json_decode(file_get_contents(public_path("map-data/north/$name.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    private function feature(string $type, array $coordinates, array $properties): array
    {
        return ['type' => 'Feature', 'geometry' => compact('type', 'coordinates'), 'properties' => $properties];
    }
}
