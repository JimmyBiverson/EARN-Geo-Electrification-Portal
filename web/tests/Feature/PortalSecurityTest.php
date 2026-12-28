<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_staff_cannot_issue_a_token(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'era']);
        $this->postJson('/api/v1/field/session', ['client' => 'earn-mobile', 'email' => $user->email, 'password' => 'password'])->assertForbidden();
        $this->assertDatabaseCount('field_tokens', 0);
    }

    public function test_private_api_rejects_invalid_sessions(): void
    {
        $this->withToken('invalid')->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
    }
}
