<?php

namespace Tests\Feature;

use App\DonorCoverage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgencyRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_regulatory_permissions_are_enforced_on_pages_mutations_and_exports(): void
    {
        $record = $this->position() + [
            'status' => 'effective', 'effective_date' => '2026-12-18', 'tariff_ugx_kwh' => 110,
        ];
        $this->actingAs(User::factory()->create(['role' => 'era']));
        $this->post('/agency/regulation', $record)->assertRedirect();
        $this->get('/agency/regulation?record='.$record['id'])->assertOk()->assertSee('Edit record');
        $this->actingAs(User::factory()->create(['role' => 'memd']));
        $this->post('/agency/regulation', $record)->assertForbidden();
        $this->get('/agency/regulation?record='.$record['id'])->assertOk()->assertSee('110 UGX/kWh')->assertDontSee('Save revision');
        $this->getJson('/layers/export?layer=regulation&format=geojson')->assertOk()
            ->assertJsonPath('features.0.properties.tariff_ugx_kwh', 110)
            ->assertJsonMissingPath('features.0.properties.owner_id');
        $this->actingAs(User::factory()->create(['role' => 'district']));
        $this->get('/agency/regulation')->assertForbidden();
        $this->getJson('/layers/export?layer=regulation&format=geojson')->assertForbidden();
    }

    public function test_off_grid_developers_can_only_edit_their_records_after_staff_reviews(): void
    {
        $record = $this->position() + ['status' => 'proposed', 'capacity_kw' => 12];
        $developer = User::factory()->create(['role' => 'off-grid']);
        $this->actingAs($developer)->post('/agency/off-grid', $record)->assertRedirect();
        $this->post('/agency/off-grid', $record)->assertConflict();
        $this->actingAs(User::factory()->create(['role' => 'off-grid']))->post('/agency/off-grid', ['revision' => 1] + $record)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'memd']))->post('/agency/off-grid', ['revision' => 1] + $record)->assertRedirect();
        $this->actingAs($developer)->post('/agency/off-grid', ['revision' => 2] + $record)->assertRedirect();
        $this->assertDatabaseCount('agency_records', 3);
        $this->assertDatabaseHas('agency_records', ['owner_id' => $developer->id, 'revision' => 3]);
    }

    public function test_donor_overlap_and_export_use_the_verified_private_release(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'earn-donor-');
        try {
            $data = ['type' => 'FeatureCollection', 'features' => [[
                'type' => 'Feature',
                'properties' => ['id' => 'fixture', 'project' => 'Test footprint', 'source' => 'Test only', 'as_of' => '2026-12-18', 'private_field' => 'excluded'],
                'geometry' => ['type' => 'Polygon', 'coordinates' => [[[32.3, 2.7], [32.4, 2.7], [32.4, 2.8], [32.3, 2.8], [32.3, 2.7]]]],
            ]]];
            file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
            config(['survey.donor_file' => $path, 'survey.donor_sha256' => hash_file('sha256', $path)]);
            $this->assertSame(['Test footprint'], DonorCoverage::at(32.35, 2.75));
            $this->assertSame([], DonorCoverage::at(32, 2));
            $this->actingAs(User::factory()->create(['role' => 'era']))->getJson('/layers/export?layer=donors&format=geojson')->assertForbidden();
            $this->actingAs(User::factory()->create(['role' => 'memd']))->getJson('/layers/export?layer=donors&format=geojson')
                ->assertOk()->assertJsonMissingPath('features.0.properties.private_field');
            file_put_contents($path, ' ', FILE_APPEND);
            $this->expectException(\RuntimeException::class);
            DonorCoverage::features();
        } finally {
            unlink($path);
        }
    }

    private function position(): array
    {
        return ['id' => (string) Str::uuid(), 'revision' => 0, 'name' => 'Test record',
            'reference' => 'Fixture only', 'longitude' => 32.304427, 'latitude' => 2.770239];
    }
}
