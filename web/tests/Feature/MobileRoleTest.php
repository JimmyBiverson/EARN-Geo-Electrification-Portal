<?php

namespace Tests\Feature;

use App\Http\Controllers\AgencyRecordController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_web_logins(): void
    {
        foreach (array_keys(config('agency')) as $role) {
            $user = User::factory()->create(['role' => $role, 'district' => 'Gulu']);
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('workspace'));
            $this->assertAuthenticatedAs($user);
            $this->get(route('workspace'))->assertOk();
            $this->post('/logout')->assertRedirect();
            $this->assertGuest();
        }
    }

    public function test_mobile_scopes(): void
    {
        foreach (array_keys(config('agency')) as $role) {
            $user = User::factory()->create(['role' => $role, 'district' => 'Gulu']);
            $login = $this->postJson('/api/v1/field/session', ['email' => $user->email, 'password' => 'password', 'client' => 'earn-mobile'])->assertOk()->assertJsonPath('user.role', $role);
            $this->withToken($login->json('token'));
            $this->getJson('/api/v1/field/bootstrap')->assertOk();
            $layers = $this->getJson('/api/v1/field/map-layers')->assertOk()->json('layers');
            foreach ($layers as $label => $features) {
                foreach ($features as $feature) {
                    if (str_starts_with($label, 'Utility ') || str_starts_with($label, 'Demo ')) {
                        $this->assertArrayHasKey('volts', $feature['asset']);
                        $this->assertArrayHasKey('status', $feature['asset']);
                        $this->assertNotEmpty($feature['asset']['source']);
                        if (config('survey.network_file')) {
                            $this->assertContains($role, ['central-admin', 'memd', 'uedcl']);
                        }
                    }
                }
            }
            $this->assertArrayHasKey('Pilot areas', $layers);
            $this->assertArrayHasKey('Visible survey reports', $layers);
            $this->assertSame((bool) config("agency.$role.proposals"), isset($layers['Portal proposals']));
            foreach (AgencyRecordController::LABELS as $key => $title) {
                $this->assertSame((bool) config("agency.$role.$key"), isset($layers[$title]));
            }
            if (! in_array($role, ['community', 'district'], true)) {
                $login->assertJsonCount(0, 'locations');
                $this->postJson('/api/v1/field/fixes', [])->assertForbidden();
            }
            $this->deleteJson('/api/v1/field/session')->assertNoContent();
            $this->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
        }
    }
}
