<?php

namespace Tests\Feature;

use App\Mail\ReportStatus;
use App\Models\SurveyReport;
use App\Models\User;
use App\NorthCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Ratchet\RFC6455\Messaging\Frame;
use Tests\TestCase;

class FieldSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_reverb_private_delivery(): void
    {
        if (! getenv('EARN_REVERB_TEST')) {
            $this->markTestSkipped('Needs local Reverb');
        }
        $this->assertSame('reverb', config('broadcasting.default'), 'Set BROADCAST_CONNECTION=reverb before booting Laravel');
        $key = config('broadcasting.connections.reverb.key');
        $port = config('broadcasting.connections.reverb.options.port');
        $ws = stream_socket_client("tcp://127.0.0.1:$port");
        stream_set_timeout($ws, 4);
        $nonce = base64_encode(random_bytes(16));
        fwrite($ws, "GET /app/$key?protocol=7 HTTP/1.1\r\nHost: 127.0.0.1:$port\r\nOrigin: http://127.0.0.1\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: $nonce\r\nSec-WebSocket-Version: 13\r\n\r\n");
        $this->assertStringContainsString('101', fgets($ws));
        while (trim(fgets($ws)) !== '') {
        }
        $receive = function () use ($ws) {
            $frame = new Frame;
            while (! $frame->isCoalesced()) {
                $chunk = fread($ws, 4096);
                $this->assertNotEmpty($chunk);
                $frame->addBuffer($chunk);
            }

            return json_decode($frame->getPayload(), true);
        };
        $id = json_decode($receive()['data'], true)['socket_id'];
        $channel = 'private-field-tracks';
        $params = ['channel_name' => $channel, 'socket_id' => $id];
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->signIn($user);
        $this->actingAs($user)->postJson('/broadcasting/auth', $params)->assertForbidden();
        $auth = $this->actingAs(User::factory()->create(['role' => 'central-admin']))->postJson('/broadcasting/auth', $params)->assertOk()->json('auth');
        $frame = new Frame(json_encode(['event' => 'pusher:subscribe', 'data' => compact('channel', 'auth')]));
        fwrite($ws, $frame->maskPayload()->getContents());
        $this->assertStringContainsString('subscription_succeeded', $receive()['event']);
        $point = ['trip' => (string) Str::uuid(), 'latitude' => 2.7, 'longitude' => 32.3, 'accuracy' => 6, 'captured_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')];
        $this->withToken($token)->postJson('/api/v1/field/fixes', ['points' => [$point]])->assertNoContent();
        $event = $receive();
        $this->assertSame('fixes.changed', $event['event']);
        $this->assertEmpty(json_decode($event['data'], true));
        fclose($ws);
    }

    public function test_tokens_are_revoked_when_staff_access_changes(): void
    {
        foreach (['district' => 'Kitgum', 'role' => 'district', 'password' => 'changed-password'] as $field => $value) {
            $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
            $token = $this->signIn($user);
            $user->{$field} = $value;
            $user->save();
            $this->withToken($token)->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
        }
    }

    public function test_offline_backlog_performance_and_private_track_limit(): void
    {
        if (! getenv('EARN_LOAD_TEST')) {
            $this->markTestSkipped('Opt in to the 5000-point replay');
        }
        config(['broadcasting.default' => 'null']);
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->signIn($user);
        $trip = (string) Str::uuid();
        $base = now()->utc()->subHours(2);
        $times = [];
        for ($batch = 0; $batch < 50; $batch++) {
            $points = [];
            for ($j = 0; $j < 100; $j++) {
                $points[] = ['trip' => $trip, 'latitude' => 2.7 + $j / 10000, 'longitude' => 32.3, 'accuracy' => 6, 'captured_at' => $base->copy()->addSeconds($batch * 100 + $j)->format('Y-m-d\TH:i:s.v\Z')];
            }
            $start = hrtime(true);
            $this->withToken($token)->postJson('/api/v1/field/fixes', compact('points'))->assertNoContent();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        $this->withToken($token)->postJson('/api/v1/field/fixes', compact('points'))->assertNoContent();
        $this->assertDatabaseCount('field_fixes', 5000);
        $this->actingAs(User::factory()->create(['role' => 'central-admin']));
        $start = hrtime(true);
        $response = $this->getJson('/workspace/tracks')->assertOk();
        $ms = (hrtime(true) - $start) / 1e6;
        $response->assertJsonCount(5000, 'points')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        sort($times);
        fprintf(STDERR, "GPS replay total %.1f ms, p95 batch %.1f ms, read %.1f ms, bytes %d\n", array_sum($times), $times[47], $ms, strlen($response->getContent()));
    }

    public function test_large_report_queue_preserves_pages_and_map(): void
    {
        if (! getenv('EARN_LOAD_TEST')) {
            $this->markTestSkipped('Opt in to 5000 reports');
        }
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->signIn($user);
        $id = (string) Str::uuid();
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, $this->reportData())->assertCreated();
        $row = SurveyReport::findOrFail($id)->getAttributes();
        $this->withToken($token)->getJson('/api/v1/field/bootstrap')->assertJsonPath('reports.0.feature_id', $row['feature_id'])->assertJsonPath('reports.0.status_reply', $row['status_reply']);
        for ($batch = 0; $batch < 50; $batch++) {
            $rows = [];
            for ($i = 0; $i < 100; $i++) {
                $n = $batch * 100 + $i;
                if (! $n) {
                    continue;
                }
                $rows[] = ['id' => (string) Str::uuid(), 'feature_id' => 'TEST-'.$n, 'title' => 'Test point '.$n] + $row;
            }
            SurveyReport::insert($rows);
        }
        $first = $this->withToken($token)->getJson('/api/v1/field/bootstrap?client=earn-mobile&page=1')->assertOk()->assertJsonCount(100, 'reports')->assertJsonPath('more', true);
        $last = $this->withToken($token)->getJson('/api/v1/field/bootstrap?client=earn-mobile&page=50')->assertOk()->assertJsonCount(100, 'reports');
        $this->assertEmpty(array_intersect(array_column($first->json('reports'), 'id'), array_column($last->json('reports'), 'id')));
        $this->withToken($token)->getJson('/api/v1/field/bootstrap?client=earn-mobile&page=51')->assertJsonPath('more', false)->assertJsonCount(0, 'reports');
        $this->actingAs(User::factory()->create(['role' => 'central-admin']));
        $start = hrtime(true);
        $response = $this->get('/workspace?page=50')->assertOk();
        $ms = (hrtime(true) - $start) / 1e6;
        $response->assertSee('Page 50 of 50')->assertViewHas('mapReports', fn ($reports) => $reports->count() === 5000);
        $this->assertSame(100, substr_count($response->getContent(), '>Open<span class="visually-hidden">'));
        fprintf(STDERR, "5000 reports page 50 %.1f ms, bytes %d\n", $ms, strlen($response->getContent()));
    }

    public function test_pilot_cannot_pass_production_preflight(): void
    {
        config(['survey.network_file' => null, 'survey.postgis' => false]);
        $this->artisan('earn:preflight')->expectsOutput('FAIL  Production mode')->expectsOutput('FAIL  31-area geometry audit')->assertFailed();
    }

    public function test_production_requires_a_secure_origin_and_encrypted_session(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://portal.example.test', 'app.debug' => false, 'session.secure' => true, 'session.encrypt' => true, 'session.http_only' => true]);
        $this->get('http://portal.example.test/')->assertForbidden();
        $this->get('https://unrelated.example.test/')->assertForbidden();
        $this->get('https://portal.example.test/')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000')->assertHeader('Content-Security-Policy');
        config(['session.encrypt' => false]);
        $this->get('https://portal.example.test/')->assertStatus(503);
        config(['session.encrypt' => true, 'app.debug' => true]);
        $this->get('https://portal.example.test/')->assertStatus(503);
    }

    public function test_private_track_retries(): void
    {
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->signIn($user);
        $point = ['trip' => (string) Str::uuid(), 'latitude' => 2.7, 'longitude' => 32.3, 'accuracy' => 6, 'captured_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z')];
        foreach ([1, 2] as $_) {
            $this->withToken($token)->postJson('/api/v1/field/fixes', ['points' => [$point]])->assertNoContent();
        }
        $this->assertDatabaseCount('field_fixes', 1);
        $saved = DB::table('field_fixes')->first();
        $this->assertGreaterThan(420000, $saved->arc1960_easting);
        $this->assertGreaterThan(290000, $saved->arc1960_northing);
        $new = ['trip' => (string) Str::uuid()] + $point;
        $this->withToken($token)->postJson('/api/v1/field/fixes', ['points' => [$new, ['longitude' => 32.31] + $point]])->assertConflict();
        $this->assertDatabaseCount('field_fixes', 1);
        $this->withToken($token)->postJson('/api/v1/field/fixes', ['points' => [$point, $new, $new]])->assertNoContent();
        $this->assertDatabaseCount('field_fixes', 2);
        $this->withToken($token)->postJson('/api/v1/field/fixes', ['points' => [['latitude' => 91] + $point]])->assertUnprocessable();
        $this->actingAs($user)->getJson('/workspace/tracks')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'central-admin']))->getJson('/workspace/tracks')->assertJsonCount(2, 'points')->assertJsonMissingPath('points.0.user_id');
    }

    public function test_an_offline_report_and_photo_are_received_once_and_visible_in_the_web_queue(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $reviewer = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $otherDistrict = User::factory()->create(['role' => 'district', 'district' => 'Kitgum']);
        $token = $this->signIn($collector);
        $id = (string) Str::uuid();
        $photo = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jyzsAAAAASUVORK5CYII=';
        $data = $this->reportData() + ['photo' => $photo];

        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, $data)
            ->assertCreated()->assertJsonPath('id', $id);
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, $data)
            ->assertOk()->assertJsonPath('status', 'submitted');
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, array_replace($data, ['title' => 'Different report']))
            ->assertConflict();

        $this->assertDatabaseCount('survey_reports', 1);
        $this->assertDatabaseCount('survey_report_photos', 1);
        $report = SurveyReport::findOrFail($id);
        $this->assertSame($data['points'][0], $report->points[0]);
        $this->assertNotNull($report->arc1960_points[0]);

        $this->actingAs($reviewer)->get(route('workspace', ['report' => $id]))
            ->assertOk()->assertSee($data['title'])->assertSee('View field photo');
        $this->get(route('reports.photo', $id))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($otherDistrict)->get(route('reports.photo', $id))->assertNotFound();

        $this->actingAs($reviewer)->patch(route('reports.review', $id), [
            'decision' => 'returned',
            'feedback' => 'Capture from the south side.',
        ])->assertRedirect();
        $this->withToken($token)->getJson('/api/v1/field/bootstrap')
            ->assertOk()
            ->assertJsonPath('reports.0.status', 'returned')
            ->assertJsonPath('reports.0.feedback', 'Capture from the south side.');
    }

    public function test_the_mobile_api_scopes_locations_and_rejects_invalid_or_cross_account_uploads(): void
    {
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $otherCollector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $token = $this->signIn($collector);
        $otherToken = $this->signIn($otherCollector);
        $id = (string) Str::uuid();

        $this->withToken($token)->getJson('/api/v1/field/bootstrap')
            ->assertOk()->assertJsonCount(count(NorthCatalogue::villages('Gulu')) + 2, 'locations')->assertJsonMissing(['district' => 'Kitgum']);
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, array_replace(
            $this->reportData(), ['location_code' => 'kitgum-pager', 'photo' => 'bm90IGFuIGltYWdl'],
        ))->assertUnprocessable()->assertJsonValidationErrors('location_code');
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, $this->reportData() + ['photo' => 'bm90IGFuIGltYWdl'])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->withToken($token)->putJson('/api/v1/field/reports/'.$id, $this->reportData())->assertCreated();
        $this->withToken($otherToken)->putJson('/api/v1/field/reports/'.$id, $this->reportData())->assertNotFound();
        $this->withToken($otherToken)->getJson('/api/v1/field/bootstrap')->assertJsonCount(0, 'reports');
    }

    public function test_field_tokens_are_revocable_and_only_issued_to_community_collectors(): void
    {
        $reviewer = User::factory()->create(['role' => 'memd', 'district' => 'Gulu']);
        $collector = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);

        $this->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
        $this->postJson('/api/v1/field/session', ['email' => $reviewer->email, 'password' => 'password'])->assertUnauthorized();
        $token = $this->signIn($collector);
        $this->assertDatabaseMissing('field_tokens', ['digest' => $token]);
        $this->withToken($token)->deleteJson('/api/v1/field/session')->assertNoContent();
        $this->withToken($token)->getJson('/api/v1/field/bootstrap')->assertUnauthorized();
    }

    public function test_web_outbox_receipt_is_idempotent_and_private(): void
    {
        $id = (string) Str::uuid();
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $data = $this->reportData() + ['offline_id' => $id];
        $this->actingAs($user);
        foreach ([1, 2] as $_) {
            $this->postJson('/reports', $data)->assertOk()->assertJsonPath('received', $id);
        }
        $this->assertDatabaseCount('survey_reports', 1);
        $this->postJson('/reports', ['title' => 'changed'] + $data)->assertConflict();
        $other = User::factory()->create(['role' => 'community', 'district' => 'Gulu']);
        $this->actingAs($other)->postJson('/reports', $data)->assertNotFound();
    }

    public function test_catalogue_can_be_reused_until_it_changes(): void
    {
        $user = User::factory()->create(['role' => 'community', 'district' => 'Abim']);
        $token = $this->signIn($user);
        $first = $this->withToken($token)->getJson('/api/v1/field/bootstrap')->assertOk();
        $this->assertNotEmpty($first->json('locations'));
        $version = $first->json('catalogue_version');
        $this->withToken($token)->getJson('/api/v1/field/bootstrap?catalogue='.$version)
            ->assertOk()->assertJsonMissingPath('locations')->assertJsonPath('catalogue_version', $version);
    }

    public function test_enabled_email_queues_one_receipt_for_the_verified_account(): void
    {
        Mail::fake();
        config(['survey.status_email' => true]);
        $user = User::factory()->create(['role' => 'community', 'district' => 'Gulu', 'email_verified_at' => now()]);
        $this->actingAs($user);
        $data = $this->reportData() + ['offline_id' => (string) Str::uuid(), 'reporter_contact' => 'other@example.org'];
        $this->postJson('/reports', $data)->assertOk();
        $this->postJson('/reports', $data)->assertOk();
        Mail::assertQueued(ReportStatus::class, 1);
        Mail::assertQueued(ReportStatus::class, fn ($mail) => $mail->hasTo($user->email) && str_contains($mail->reply, 'Reference:'));
    }

    private function signIn(User $user): string
    {
        return $this->postJson('/api/v1/field/session', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('token');
    }

    private function reportData(): array
    {
        return [
            'location_code' => 'gulu-layibi',
            'title' => 'Offline pole location',
            'notes' => 'Recorded before reconnecting.',
            'points' => [[
                'latitude' => 2.7517,
                'longitude' => 32.2864,
                'accuracy' => 2.1,
                'captured_at' => '2026-12-14T14:12:24.318Z',
            ]],
        ];
    }
}
