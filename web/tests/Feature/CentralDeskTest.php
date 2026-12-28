<?php

namespace Tests\Feature;

use App\Http\Controllers\CentralDeskController;
use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CentralDeskTest extends TestCase
{
    use RefreshDatabase;

    public function test_central_pages_do_not_leak_to_ordinary_users(): void
    {
        $other = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $admin = User::factory()->create(['role' => 'central-admin']);
        $this->actingAs($other);
        foreach (array_keys(CentralDeskController::PAGES) as $section) {
            $this->get(route('central.page', $section))->assertForbidden();
        }
        $this->get(route('settings.smtp'))->assertForbidden();
        $this->get(route('accounts.index'))->assertForbidden();
        $this->post(route('central.revoke', $admin))->assertForbidden();
        $this->actingAs($admin);
        $this->get(route('workspace'))->assertOk()->assertSee('Super Admin')->assertSee('Pending syncs');
        foreach (array_keys(CentralDeskController::PAGES) as $section) {
            $this->get(route('central.page', $section))->assertOk()->assertSee('Central administration');
        }
        $this->get(route('accounts.index', $other))->assertOk()->assertSee('Sign out user');
        $this->get(route('settings.smtp'))->assertOk();
        $this->post(route('central.revoke', $admin))->assertForbidden();
    }

    private function mobile(User $user): string
    {
        return $this->postJson('/api/v1/field/session', ['email' => $user->email, 'password' => 'password', 'client' => 'earn-mobile'])->assertOk()->json('token');
    }

    public function test_server_scopes_decisions_assignment_and_pending_counts(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $operator = User::factory()->create(['role' => 'central-admin']);
        $row = SurveyReport::factory()->create(['user_id' => $collector->id, 'district' => 'Gulu', 'intake_agency' => null]);
        $agency = array_key_first(SurveyReport::INTAKE_AGENCIES);
        $device = $this->mobile($collector);
        $super = $this->mobile($operator);
        $this->withToken($device);
        $this->postJson('/api/v1/field/pending', ['pending' => 4])->assertOk();
        $this->getJson('/api/v1/field/central?section=users')->assertForbidden();
        $this->postJson('/api/v1/field/central/assign', ['ids' => [$row->id], 'agency' => $agency])->assertForbidden();
        $this->patchJson('/api/v1/field/central/reports/'.$row->id, ['decision' => 'validated'])->assertForbidden();
        $this->withToken($super);
        $this->getJson('/api/v1/field/central?section=intake')->assertOk()
            ->assertJsonPath('stats.pending', 4)->assertJsonPath('rows.0.id', $row->id)->assertJsonMissingPath('rows.0.reporter_contact');
        $this->getJson('/api/v1/field/central?section=users')->assertOk()->assertJsonMissingPath('members.0.password');
        $this->postJson('/api/v1/field/central/assign', ['ids' => [$row->id], 'agency' => $agency])->assertOk()->assertJsonPath('assigned', 1);
        $this->assertSame($agency, $row->fresh()->intake_agency);
        $this->patchJson('/api/v1/field/central/reports/'.$row->id, ['decision' => 'returned'])->assertUnprocessable();
        $this->patchJson('/api/v1/field/central/reports/'.$row->id, ['decision' => 'validated'])->assertOk()->assertJsonPath('status', 'validated');
        $other = SurveyReport::factory()->create(['intake_agency' => null]);
        $this->postJson('/api/v1/field/central/assign', ['ids' => [$row->id, $other->id], 'agency' => $agency])->assertUnprocessable();
        $this->assertNull($other->fresh()->intake_agency);
        $this->getJson('/api/v1/field/central?section=handoff')->assertOk()->assertJsonPath('rows.0.id', $row->id);
        $this->patchJson('/api/v1/field/central/reports/'.$row->id, ['operation' => 'outcome', 'decision' => 'planned', 'feedback' => 'Approved pilot', 'earn_component' => 'C1'])->assertOk();
        $this->actingAs($operator)->post(route('central.revoke', $collector))->assertRedirect();
        $this->withToken($device)->getJson('/api/v1/field/central?section=users')->assertUnauthorized();
    }
    public function test_only_super_admin_can_suspend_and_restore_another_account():void
    {
        $manager=User::factory()->create(['role'=>'central-admin']);
        $member=User::factory()->create(['role'=>'community','district'=>'Gulu']);
        $this->actingAs($member)->post(route('central.access',$manager),['access'=>'suspend'])->assertForbidden();
        $this->actingAs($manager)->post(route('central.access',$manager),['access'=>'suspend'])->assertForbidden();
        $this->actingAs($manager)->post(route('central.access',$member),['access'=>'suspend'])->assertRedirect();
        $this->assertNotNull($member->fresh()->suspended_at);
        $this->post(route('logout'));
        $this->post('/login',['email'=>$member->email,'password'=>'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->postJson('/api/v1/field/session',['email'=>$member->email,'password'=>'password'])->assertUnauthorized();
        $this->actingAs($manager)->post(route('central.access',$member),['access'=>'restore'])->assertRedirect();
        $this->assertNull($member->fresh()->suspended_at);
    }
}
