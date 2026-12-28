<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PortalAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_ip_does_not_lock_out_a_second_account_during_login(): void
    {
        $first = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $second = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/v1/field/session', ['email' => $first->email, 'password' => 'incorrect'])
                ->assertUnauthorized();
        }
        $this->postJson('/api/v1/field/session', ['email' => $first->email, 'password' => 'password'])
            ->assertTooManyRequests();
        $this->postJson('/api/v1/field/session', ['email' => $second->email, 'password' => 'password'])
            ->assertOk();
    }

    public function test_field_registration_cannot_choose_a_privileged_role_and_requires_verification(): void
    {
        Notification::fake();
        $password = 'local-test-password';
        $this->post('/register', [
            'name' => 'Field Collector', 'email' => 'COLLECTOR@example.org', 'district' => 'Gulu',
            'role' => 'central-admin', 'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'collector@example.org')->firstOrFail();
        $this->assertSame('community', $user->role);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get('/email/verify')->assertOk()->assertSee('collector@example.org');
        $this->get('/workspace')->assertRedirect(route('verification.notice'));
        $this->get('/download/android')->assertRedirect(route('verification.notice'));
        $this->postJson('/api/v1/field/session', ['email' => $user->email, 'password' => $password])->assertForbidden();
        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]))->assertRedirect(route('app.android'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->postJson('/api/v1/field/session', ['email' => $user->email, 'password' => $password])->assertOk();
        Storage::fake('local')->put('releases/earn-electrification-portal.apk', 'test fixture');
        $this->get('/workspace')->assertOk()->assertSee('Download Android app');
        $this->get('/download/android')->assertDownload('earn-electrification-portal.apk');
    }

    public function test_admin_invites_users_and_email_change_revokes_field_tokens(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'central-admin']);
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->postJson('/api/v1/field/session', ['email' => $collector->email, 'password' => 'password'])->assertOk()->json('token');
        $this->actingAs($collector)->get('/admin/users')->assertForbidden();
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('SMTP settings');
        $this->post('/admin/users', ['role' => 'era', 'name' => 'Regulator', 'email' => 'era@example.org'])->assertRedirect();
        $regulator = User::where('email', 'era@example.org')->firstOrFail();
        Notification::assertSentTo($regulator, ResetPassword::class);
        $this->patch('/admin/users/'.$collector->id, [
            'role' => 'community', 'name' => $collector->name, 'email' => 'new-collector@example.org', 'district' => 'Gulu',
        ])->assertRedirect();
        $this->assertFalse($collector->fresh()->hasVerifiedEmail());
        $this->withToken($token)->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
        $invitation = Notification::sent($regulator, ResetPassword::class)->firstOrFail();
        $this->post('/logout')->assertRedirect(route('login'));
        $this->get(route('password.reset', ['token' => $invitation->token, 'email' => $regulator->email]))
            ->assertOk()->assertSee('Set your password');
        $this->post('/password/setup', [
            'token' => $invitation->token, 'email' => $regulator->email,
            'password' => 'new-regulator-password', 'password_confirmation' => 'new-regulator-password',
        ])->assertRedirect(route('login'));
        $this->post('/login', ['email' => $regulator->email, 'password' => 'new-regulator-password'])
            ->assertRedirect(route('verification.notice'));
        Notification::assertSentTo($regulator, VerifyEmail::class);
    }

    public function test_smtp_password_is_encrypted_and_never_returned_to_the_form(): void
    {
        $admin = User::factory()->create(['role' => 'central-admin']);
        $data = [
            'host' => 'smtp.example.org', 'port' => 587, 'scheme' => 'smtp', 'username' => 'earn@example.org',
            'from_address' => 'earn@example.org', 'from_name' => 'EARN', 'smtp_password' => 'private-test-smtp-pass',
        ];
        $this->actingAs(User::factory()->create(['role' => 'memd']))->post('/admin/settings/smtp', $data)->assertForbidden();
        $this->actingAs($admin)->post('/admin/settings/smtp', $data)->assertRedirect(route('settings.smtp'));
        $ciphertext = DB::table('portal_mail_settings')->value('encrypted_password');
        $this->assertNotSame($data['smtp_password'], $ciphertext);
        $this->assertSame($data['smtp_password'], Crypt::decryptString($ciphertext));
        $this->get('/admin/settings/smtp')->assertOk()->assertDontSee($data['smtp_password'])->assertDontSee($ciphertext);
        $this->assertSame('portal-smtp', app('mail.manager')->getDefaultDriver());
        $this->assertTrue(config('mail.mailers.portal-smtp.require_tls'));
        $this->post('/admin/settings/smtp', ['port' => 0] + $data)->assertSessionHasErrors('port');
        $this->assertNull(session()->getOldInput('smtp_password'));
    }
}
