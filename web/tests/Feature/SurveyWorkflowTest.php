<?php

namespace Tests\Feature;

use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SurveyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_community_report_can_be_corrected_validated_and_shared_back(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $reviewer = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $liaison = User::factory()->create(['role' => 'central-admin']);
        $payload = [
            'title' => 'Access road connection',
            'location_code' => 'gulu-layibi',
            'points' => [
                ['latitude' => 2.751, 'longitude' => 32.2885, 'accuracy' => 4.6, 'captured_at' => '2026-12-14T14:12:24.318Z'],
                ['latitude' => 2.751009, 'longitude' => 32.2885],
            ],
        ];

        $this->actingAs($collector)->post(route('reports.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $report = SurveyReport::sole();
        $this->assertSame($collector->id, $report->user_id);
        $this->assertSame('submitted', $report->status);
        $this->assertSame($payload['points'][0]['captured_at'], $report->points[0]['captured_at']);

        $this->actingAs($reviewer)->patch(route('reports.review', $report), [
            'decision' => 'returned',
            'feedback' => 'Confirm the second coordinate.',
        ])->assertRedirect();
        $this->assertSame('returned', $report->refresh()->status);

        $this->actingAs($collector)->get(route('workspace', ['report' => $report->id]))
            ->assertOk()->assertSee('Confirm the second coordinate.')->assertSee('Correct and resubmit report');
        $this->patch(route('reports.resubmit', $report), array_replace($payload, ['title' => 'Verified access road connection']))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($reviewer)->patch(route('reports.review', $report), ['decision' => 'validated'])->assertRedirect();
        $this->actingAs($liaison)->patch(route('reports.review', $report), [
            'decision' => 'shared',
            'feedback' => 'The district has received the validated coordinates.',
        ])->assertRedirect();

        $this->assertSame('shared', $report->refresh()->status);
        $this->assertSame(['submitted', 'returned', 'submitted', 'validated', 'shared'], array_column($report->history, 'status'));
        $this->actingAs($collector)->get(route('workspace', ['report' => $report->id]))
            ->assertOk()->assertSee('The district has received the validated coordinates.');
    }

    public function test_report_visibility_and_review_are_scoped(): void
    {
        $localReport = SurveyReport::factory()->create(['title' => 'Private Gulu report']);
        $otherReport = SurveyReport::factory()->create([
            'title' => 'Private Kitgum report',
            'district' => 'Kitgum',
            'location_code' => 'kitgum-pager',
        ]);
        $reviewer = User::factory()->create(['role' => 'uedcl', 'district' => 'Gulu']);
        $regulator = User::factory()->create(['role' => 'era', 'district' => 'Gulu']);

        $this->get(route('workspace'))->assertRedirect(route('login'));
        $this->actingAs($reviewer)->get(route('workspace'))->assertOk()
            ->assertSee($localReport->title)->assertSee($otherReport->title);
        $this->patch(route('reports.review', $otherReport), ['decision' => 'validated'])->assertRedirect();
        $this->actingAs($regulator)->get(route('workspace'))->assertOk()->assertDontSee($localReport->title);

        $localReport->update(['status' => 'validated']);
        $this->get(route('workspace'))->assertOk()->assertSee($localReport->title);
        $this->patch(route('reports.review', $localReport), ['decision' => 'shared', 'feedback' => 'Shared'])->assertForbidden();
        $this->assertSame('validated', $localReport->refresh()->status);
    }

    public function test_every_role_can_login_and_reaches_the_correct_workspace(): void
    {
        $roleTitles = [
            'central-admin' => 'Central Institutional Dashboard',
            'community' => 'Community Report Capture',
            'memd' => 'MEMD Dashboard',
            'era' => 'Energy Regulatory Authority Dashboard',
            'uedcl' => 'UEDCL Distribution Planning',
            'uetcl' => 'UETCL Dashboard',
            'off-grid' => 'Off-grid Developer Dashboard',
            'district' => 'District Focal Person Dashboard',
        ];

        foreach ($roleTitles as $role => $title) {
            $user = User::factory()->create([
                'role' => $role,
                'district' => $role === 'central-admin' ? null : 'Gulu',
                'password' => 'EARNPilot2026!',
            ]);

            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'EARNPilot2026!',
            ])->assertRedirect(route('workspace'));
            $this->get(route('workspace'))->assertOk()->assertSee($title);
            $this->post(route('logout'))->assertRedirect(route('login'));
        }
    }

    public function test_role_visibility_and_outcome_workflow_match_the_access_matrix(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $guluSubmitted = SurveyReport::factory()->create([
            'title' => 'Gulu submitted report',
            'district' => 'Gulu',
            'location_code' => 'gulu-layibi',
            'user_id' => $collector->id,
            'status' => 'submitted',
        ]);
        $kitgumValidated = SurveyReport::factory()->create([
            'title' => 'Kitgum validated report',
            'district' => 'Kitgum',
            'location_code' => 'kitgum-pager',
            'status' => 'validated',
        ]);

        $memd = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $uedcl = User::factory()->create(['role' => 'uedcl', 'district' => 'Gulu']);
        foreach ([$memd, $uedcl] as $intake) {
            $this->actingAs($intake)->get(route('workspace'))
                ->assertOk()
                ->assertSee('Gulu submitted report')
                ->assertSee('Kitgum validated report');
        }

        foreach (['era', 'uetcl'] as $role) {
            $viewer = User::factory()->create(['role' => $role, 'district' => 'Gulu']);
            $this->actingAs($viewer)->get(route('workspace'))
                ->assertOk()
                ->assertDontSee('Gulu submitted report')
                ->assertSee('Kitgum validated report');
        }

        $district = User::factory()->create(['role' => 'district', 'district' => 'Gulu']);
        $districtReport = SurveyReport::factory()->create([
            'title' => 'District own report',
            'district' => 'Gulu',
            'location_code' => 'gulu-layibi',
            'user_id' => $district->id,
            'status' => 'submitted',
        ]);
        $this->actingAs($district)->get(route('workspace'))
            ->assertOk()
            ->assertSee('District own report')
            ->assertDontSee('Gulu submitted report')
            ->assertDontSee('Kitgum validated report');

        $offGrid = User::factory()->create(['role' => 'off-grid', 'district' => 'Gulu']);
        $this->actingAs($offGrid)->get(route('workspace'))
            ->assertOk()
            ->assertDontSee('Gulu submitted report')
            ->assertSee('Kitgum validated report');

        $this->actingAs($collector)->get(route('workspace'))
            ->assertOk()
            ->assertSee('Gulu submitted report')
            ->assertDontSee('Kitgum validated report');

        $this->actingAs($memd)->patch(route('reports.outcome', $kitgumValidated), [
            'decision' => 'referred',
            'feedback' => 'Suitable for independent off-grid screening.',
            'earn_component' => 'C2',
            'referred_developer' => 'Northern Mini-grid Developer',
        ])->assertRedirect();

        $kitgumValidated->refresh();
        $this->assertSame('referred', $kitgumValidated->status);
        $this->assertSame('C2', $kitgumValidated->earn_component);
        $this->assertSame('Northern Mini-grid Developer', $kitgumValidated->referred_developer);
        $this->assertStringContainsString('Reference:', $kitgumValidated->status_reply);
    }

    public function test_capture_rejects_out_of_district_locations_and_invalid_coordinates(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);

        $this->actingAs($collector)->post(route('reports.store'), [
            'title' => 'Invalid field report',
            'location_code' => 'kitgum-pager',
            'points' => [['latitude' => 91, 'longitude' => 32.28]],
        ])->assertSessionHasErrors(['location_code', 'points.0.latitude']);

        $this->assertDatabaseCount('survey_reports', 0);
    }
}
