<?php

namespace Tests\Feature;

use App\Models\SurveyReport;
use App\Models\User;
use App\NorthCatalogue;
use App\PilotGeography;
use App\SurveyCapture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PilotGeographyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unavailable_private_network_does_not_take_the_workspace_down(): void
    {
        config(['survey.network_file' => storage_path('app/private/missing-reference-test.geojson')]);
        $this->actingAs(User::factory()->create(['role' => 'central-admin']))
            ->get('/workspace')->assertOk()->assertSee('Utility network unavailable');
    }

    public function test_imported_network_is_restricted_and_pinned_in_production(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'grid');
        try {
            $feature = ['type' => 'Feature', 'properties' => ['district' => 'Gulu', 'class' => 'LV', 'id' => 'PRIVATE-LINE-443'], 'geometry' => ['type' => 'LineString', 'coordinates' => [[32.3, 2.7], [32.31, 2.71]]]];
            file_put_contents($path, json_encode(['type' => 'FeatureCollection', 'features' => [$feature]]));
            config(['survey.network_file' => $path]);
            $this->actingAs(User::factory()->create(['role' => 'community', 'district' => 'Gulu']))->get('/workspace')->assertOk()->assertDontSee('PRIVATE-LINE-443');
            $this->actingAs(User::factory()->create(['role' => 'central-admin']))->get('/workspace')->assertOk()->assertSee('PRIVATE-LINE-443');
            $this->app->instance('env', 'production');
            config(['survey.network_sha256' => hash_file('sha256', $path)]);
            $this->assertCount(1, (new PilotGeography)->distributionLines());
            file_put_contents($path, ' ', FILE_APPEND);
            $this->expectException(\RuntimeException::class);
            (new PilotGeography)->distributionLines();
        } finally {
            unlink($path);
        }
    }

    public function test_planners_can_revise_routes_without_overwriting_history(): void
    {
        $id = (string) Str::uuid();
        $data = ['revision' => 0, 'name' => 'Proposed connection', 'volts' => 33000, 'vertices' => [[32.3, 2.77], [32.31, 2.78]]];
        $url = '/workspace/proposals/'.$id;
        $this->actingAs(User::factory()->create(['role' => 'community', 'district' => 'Gulu']))->putJson($url, $data)->assertForbidden();
        $this->getJson('/workspace/proposals')->assertOk()->assertJsonCount(0);
        $this->actingAs(User::factory()->create(['role' => 'uedcl']))->putJson($url, $data)->assertCreated()->assertJsonPath('revision', 1);
        $this->putJson($url, $data)->assertConflict();
        $data['revision'] = 1;
        $this->putJson($url, ['vertices' => [[32.3, 2.77], [32.3, 2.77]]] + $data)->assertUnprocessable();
        $this->putJson($url, ['vertices' => [[32.3, 2.77], [30, 0]]] + $data)->assertUnprocessable();
        $data['vertices'][1] = [32.32, 2.79];
        $this->putJson($url, $data)->assertOk()->assertJsonPath('revision', 2);
        $this->getJson('/workspace/proposals')->assertJsonCount(1)->assertJsonPath('0.vertices.1.0', 32.32);
        $this->assertDatabaseCount('line_proposals', 2);
        $this->actingAs(User::factory()->create(['role' => 'uetcl']));
        $this->putJson($url, $data)->assertForbidden();
        $this->getJson('/layers/export?layer=proposals&format=geojson')
            ->assertOk()->assertJsonPath('features.0.geometry.type', 'LineString')
            ->assertJsonPath('features.0.properties.revision', 2)
            ->assertJsonMissingPath('features.0.properties.author_id');
        $this->get('/layers/export?layer=boundaries&format=kml')->assertOk()->assertSee('<Polygon>', false);
        $this->get('/layers/export?layer=field-tracks&format=csv')->assertForbidden();
        $this->get('/layers/export?layer=utility-network&format=geojson')->assertForbidden();
    }

    public function test_city_priority_and_northern_catalogue(): void
    {
        $this->assertSame('Gulu City', NorthCatalogue::districtAt(32.304427, 2.770239));
        $this->assertNull(NorthCatalogue::districtAt(32, 0));
        $rows = NorthCatalogue::villages(null);
        $this->assertEqualsCanonicalizing(NorthCatalogue::names(), array_values(array_unique(array_column($rows, 'district'))));
        $field = User::factory()->create(['role' => 'community', 'district' => 'Abim']);
        $local = SurveyCapture::locations($field);
        $this->assertNotEmpty($local);
        $this->assertSame(['Abim'], array_values(array_unique(array_column($local, 'district'))));
        $this->assertSame($local, array_intersect_key($rows, $local));
    }

    public function test_duplicate_requires_an_accessible_original_and_prevents_cycles(): void
    {
        $user = User::factory()->create(['role' => 'central-admin']);
        $rows = SurveyReport::factory()->count(2)->create(['district' => 'Gulu', 'status' => 'submitted']);
        $this->actingAs($user);
        $this->patch(route('reports.review', $rows[0]), ['decision' => 'duplicate'])->assertSessionHasErrors('linked_record_id');
        $this->patch(route('reports.review', $rows[0]), ['decision' => 'duplicate', 'feedback' => 'Same site', 'linked_record_id' => $rows[1]->id])->assertSessionHasNoErrors();
        $this->assertSame($rows[1]->id, $rows[0]->refresh()->linked_record_id);
        $this->patch(route('reports.review', $rows[1]), ['decision' => 'duplicate', 'feedback' => 'Same site', 'linked_record_id' => $rows[0]->id])->assertSessionHasErrors('linked_record_id');
    }

    public function test_scoped_gis_downloads(): void
    {
        $user = User::factory()->create(['role' => 'central-admin']);
        SurveyReport::factory()->create(['points' => [['longitude' => 32.3, 'latitude' => 2.75]], 'district' => 'Gulu', 'reporter_contact' => 'private@survey.test']);
        $this->actingAs($user);
        foreach (['kmz', 'shp', 'gpkg', 'gdb'] as $fmt) {
            $response = $this->get('/reports/export/'.$fmt)->assertOk();
            $this->assertStringStartsWith($fmt === 'gpkg' ? 'SQLite format 3' : 'PK', $response->getContent());
            $this->assertStringNotContainsString('private@survey.test', $response->getContent());
        }
    }

    public function test_offline_shell_excludes_account_data(): void
    {
        $this->get('/offline-map')->assertRedirect(route('login'));
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $this->actingAs($user)->get('/offline-map')->assertOk()->assertSee('offline-atlas')->assertDontSee($user->email)->assertDontSee('surveyWorkspace');
    }

    public function test_distribution_input(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'earn');
        try {
            config(['survey.network_file' => $path]);
            $line = ['type' => 'Feature', 'properties' => ['id' => 'X', 'class' => 'MV', 'district' => 'Gulu'], 'geometry' => ['type' => 'LineString', 'coordinates' => [[32, 2], [32, 3]]]];
            file_put_contents($path, json_encode(['type' => 'FeatureCollection', 'features' => [$line]]));
            $this->assertSame('X', (new PilotGeography)->distributionLines()[0]['id']);
            $line['geometry']['coordinates'][0] = [2, 32];
            file_put_contents($path, json_encode(['type' => 'FeatureCollection', 'features' => [$line]]));
            $this->expectException(\InvalidArgumentException::class);
            (new PilotGeography)->distributionLines();
        } finally {
            unlink($path);
        }
    }

    public function test_point_lookup_limits_pilot_locations_to_the_signed_in_district(): void
    {
        $officer = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $nearGulu = route('workspace.location', ['latitude' => 2.751, 'longitude' => 32.2885]);
        $nearKitgum = route('workspace.location', ['latitude' => 3.2818, 'longitude' => 32.9021]);

        $this->get($nearGulu)->assertRedirect(route('login'));
        $this->actingAs($officer)->getJson($nearGulu)->assertOk()
            ->assertJsonPath('location.code', 'gulu-layibi')
            ->assertJsonPath('location.village', 'Layibi Central');
        $this->getJson($nearKitgum)->assertOk()
            ->assertJsonPath('location.code', 'kitgum-pager')
            ->assertJsonPath('location.village', 'Pager Central');
        $this->getJson(route('workspace.location', ['latitude' => 200, 'longitude' => 32]))
            ->assertUnprocessable()->assertJsonValidationErrors('latitude');
    }

    public function test_intake_check_finds_the_pilot_segment_and_nearby_report_even_when_the_queue_is_filtered(): void
    {
        $officer = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $report = SurveyReport::factory()->create(['title' => 'Test collection near line']);
        $nearby = SurveyReport::factory()->create(['title' => 'Nearby reference', 'status' => 'validated']);
        SurveyReport::factory()->create(['title' => 'Far reference', 'points' => [
            ['latitude' => 2.76, 'longitude' => 32.296, 'accuracy' => null, 'captured_at' => null],
        ]]);

        $this->actingAs($officer)->get(route('workspace', ['report' => $report->id, 'status' => 'submitted']))
            ->assertOk()
            ->assertSee('Matches the pilot area')
            ->assertSee($nearby->title)
            ->assertSee('Requires utility confirmation')
            ->assertViewHas('checks', fn (array $checks): bool => $checks['nearest']['id'] === 'DEMO-MV-01'
                && $checks['nearest']['metres'] > 200 && $checks['nearest']['metres'] < 600
                && count($checks['nearby']) === 1);
    }

    public function test_focal_person_can_submit_and_track_only_their_own_reports(): void
    {
        $reporter = User::factory()->create(['role' => 'district', 'district' => 'Gulu']);
        $officer = User::factory()->create(['role' => 'uedcl', 'district' => 'Gulu']);
        $otherReport = SurveyReport::factory()->create(['title' => 'Another account report', 'status' => 'validated']);

        $this->actingAs($reporter)->post(route('reports.store'), [
            'title' => 'My district report', 'location_code' => 'gulu-layibi',
            'points' => [['latitude' => 2.751, 'longitude' => 32.2885]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $report = SurveyReport::where('user_id', $reporter->id)->sole();
        $this->get(route('workspace'))->assertSee($report->title)->assertDontSee($otherReport->title);
        $this->get(route('reports.photo', $otherReport))->assertNotFound();

        $this->actingAs($officer)->patch(route('reports.review', $report), ['decision' => 'validated', 'intake_agency' => 'memd'])
            ->assertRedirect();
        $this->assertSame('uedcl', $report->refresh()->intake_agency);
        $this->get(route('workspace', ['status' => 'validated', 'agency' => 'uedcl', 'q' => 'my district']))
            ->assertOk()->assertSee($report->title)->assertDontSee($otherReport->title);
        $this->get(route('workspace', ['agency' => 'memd']))->assertDontSee($report->title);
    }
}
