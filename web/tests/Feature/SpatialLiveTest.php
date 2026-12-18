<?php

namespace Tests\Feature;

use App\Spatial;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpatialLiveTest extends TestCase
{
    public function test_network_audit_detects_an_incorrect_district(): void
    {
        if (! getenv('EARN_SPATIAL_TEST')) {
            $this->markTestSkipped('Needs PostGIS');
        }
        // Synthetic sample areas only. Never publish this fixture as programme data.
        $areas = DB::connection('spatial')->select("SELECT a->'properties'->>'name' AS name, ST_AsGeoJSON(ST_PointOnSurface(ST_MakeValid(ST_GeomFromGeoJSON(a->'geometry')))) AS point FROM jsonb_array_elements(?::jsonb->'features') a LIMIT 31", [file_get_contents(public_path('map-data/north/districts.json'))]);
        $features = [];
        foreach ($areas as $i => $area) {
            [$x,$y] = json_decode($area->point, true)['coordinates'];
            $features[] = ['type' => 'Feature', 'properties' => ['district' => $area->name, 'id' => 'test-'.$i, 'class' => 'MV'], 'geometry' => ['type' => 'LineString', 'coordinates' => [[$x, $y], [$x + 0.0001, $y]]]];
        }
        $roster = tempnam(sys_get_temp_dir(), 'areas');
        $network = tempnam(sys_get_temp_dir(), 'lines');
        try {
            file_put_contents($roster, json_encode(array_column($areas, 'name')));
            config(['survey.network_file' => $network]);
            file_put_contents($network, json_encode(compact('features') + ['type' => 'FeatureCollection']));
            $this->artisan('earn:verify-network', ['roster' => $roster])->assertSuccessful();
            $features[0]['geometry'] = $features[1]['geometry'];
            file_put_contents($network, json_encode(compact('features') + ['type' => 'FeatureCollection']));
            $this->artisan('earn:verify-network', ['roster' => $roster])->assertFailed();
        } finally {
            unlink($network);
            unlink($roster);
        }
    }

    public function test_repeated_nearest_grid_latency(): void
    {
        if (! getenv('EARN_LOAD_TEST') || ! getenv('EARN_SPATIAL_TEST')) {
            $this->markTestSkipped('Opt in to PostGIS timing');
        }
        config(['survey.postgis' => true]);
        $times = [];
        for ($i = 0; $i < 100; $i++) {
            $start = hrtime(true);
            $result = Spatial::inspect(30.9 + ($i % 10) * .42, 1.6 + intdiv($i, 10) * .28);
            $times[] = (hrtime(true) - $start) / 1e6;
            $this->assertNotNull($result);
        }
        sort($times);
        fprintf(STDERR, "100 nearest lookups median %.1f ms, p95 %.1f ms\n", $times[49], $times[94]);
    }

    public function test_postgis_reference_and_known_geodesic(): void
    {
        if (! getenv('EARN_SPATIAL_TEST')) {
            $this->markTestSkipped('Needs local PostGIS fixture');
        }
        config(['survey.postgis' => true]);
        $result = Spatial::inspect(32.304427, 2.770239, [['a', 32.304427, 2.770239]], [['id' => 'known', 'coordinates' => [[32.3, 2.77], [32.4, 2.77]]]]);
        $this->assertNotNull($result);
        $this->assertSame(0.0, $result['distances']['a']);
        $this->assertEqualsWithDelta(60, $result['historical']['metres'], 2);
        $this->assertEqualsWithDelta(26.4, $result['nearest']['metres'], 1);
        $this->assertEqualsWithDelta(111319.49, Spatial::inspect(0, 0, [['b', 1, 0]])['distances']['b'], 0.1);
    }
}
