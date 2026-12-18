<?php

namespace App\Http\Controllers;

use App\Models\SurveyReport;
use App\Models\User;
use App\SurveyCapture;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FieldSyncController extends Controller
{
    public function signIn(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:1024'],
        ]);
        abort_unless(Auth::once($credentials + ['role' => 'community']), 401, 'Use a valid community surveyor account.');

        $user = Auth::user();
        $token = bin2hex(random_bytes(32));
        $expiresAt = now()->addDays(30);
        DB::table('field_tokens')->where('user_id', $user->id)->where('expires_at', '<=', now())->delete();
        DB::table('field_tokens')->insert([
            'digest' => hash('sha256', $token),
            'user_id' => $user->id,
            'expires_at' => $expiresAt,
        ]);

        return response()->json($this->catalogue($user) + [
            'token' => $token,
            'expires_at' => $expiresAt->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }

    public function signOut(Request $request): Response
    {
        $this->surveyor($request);
        DB::table('field_tokens')->where('digest', hash('sha256', $request->bearerToken()))->delete();

        return response()->noContent();
    }

    public function bootstrap(Request $request): JsonResponse
    {
        $user = $this->surveyor($request);
        $reports = SurveyReport::query()
            ->where('user_id', $user->id)
            ->where('district', $user->district)
            ->latest('updated_at')
            ->limit(100)
            ->get(['id', 'feature_id', 'title', 'status', 'history', 'status_reply', 'updated_at']);

        $catalogue = $this->catalogue($user);
        if ($request->query('catalogue') === $catalogue['catalogue_version']) {
            unset($catalogue['locations']);
        }

        return response()->json($catalogue + [
            'reports' => $reports->map($this->receipt(...)),
        ])->header('Cache-Control', 'no-store');
    }

    public function upload(Request $request, string $id): JsonResponse
    {
        $user = $this->surveyor($request);
        $data = SurveyCapture::data($request, $user);
        $photo = $this->photo($request);
        $fingerprint = hash('sha256', json_encode([$data, $photo], JSON_THROW_ON_ERROR));
        $id = strtolower($id);

        $report = DB::transaction(function () use ($user, $id, $data, $photo, $fingerprint): SurveyReport {
            $report = SurveyReport::firstOrCreate(['id' => $id], $data + [
                'user_id' => $user->id,
                'feature_id' => 'EARN-'.Str::upper(Str::substr($id, 0, 8)),
                'status' => 'submitted',
                'history' => [SurveyCapture::event($user, 'submitted')],
                'upload_fingerprint' => $fingerprint,
                'status_reply' => 'Reference: EARN-'.Str::upper(Str::substr($id, 0, 8))."\nOutcome: Awaiting validation\nReason: Your report was received.\nIndicative timing: 48–72 hours for validation\nContact: MEMD Rural Electrification Department",
                'status_reply_at' => now(),
            ]);

            abort_unless($report->user_id === $user->id && $report->district === $user->district, 404);
            abort_unless($report->upload_fingerprint === $fingerprint, 409, 'This report ID has already been used.');

            if ($photo && $report->wasRecentlyCreated) {
                DB::table('survey_report_photos')->insert(['survey_report_id' => $report->id] + $photo);
            }

            return $report;
        }, 3);

        return response()->json($this->receipt($report), $report->wasRecentlyCreated ? 201 : 200)
            ->header('Cache-Control', 'no-store');
    }

    public function fixes(Request $request): Response
    {
        $user = $this->surveyor($request);
        $rows = $request->validate([
            'points' => 'required|array|list|max:100',
            'points.*' => 'array:trip,latitude,longitude,accuracy,captured_at',
            'points.*.trip' => 'required|uuid',
            'points.*.latitude' => 'required|numeric|between:-90,90',
            'points.*.longitude' => 'required|numeric|between:-180,180',
            'points.*.accuracy' => 'required|numeric|gt:0|max:100000',
            'points.*.captured_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z', 'before_or_equal:+5 minutes'],
        ])['points'];
        $inserted = DB::transaction(function () use ($user, $rows) {
            $records = array_map(fn ($row) => [
                'user_id' => $user->id,
                'trip' => strtolower($row['trip']),
                'captured_at' => $row['captured_at'],
                'latitude' => (float) $row['latitude'],
                'longitude' => (float) $row['longitude'],
                'accuracy' => (float) $row['accuracy'],
            ], $rows);
            $inserted = DB::table('field_fixes')->insertOrIgnore($records);

            // An ignored insert is safe to acknowledge only if the stored fix matches.
            if ($inserted !== count($records)) {
                $saved = DB::table('field_fixes')->where('user_id', $user->id)
                    ->whereIn('trip', array_unique(array_column($records, 'trip')))
                    ->whereIn('captured_at', array_unique(array_column($records, 'captured_at')))
                    ->get()->keyBy(fn ($fix) => strtolower($fix->trip).'|'.$fix->captured_at);
                foreach ($records as $point) {
                    $fix = $saved->get($point['trip'].'|'.$point['captured_at']);
                    abort_unless($fix, 409, 'GPS batch incomplete. Keep the local copy.');
                    foreach (['latitude', 'longitude', 'accuracy'] as $field) {
                        abort_if(abs($fix->{$field} - $point[$field]) > 1e-9, 409, 'This trip already has a different fix at that time.');
                    }
                }
            }

            return $inserted;
        }, 3);

        // A notification only. Coordinates always require a fresh authorised GET.
        if ($inserted && config('broadcasting.default') === 'reverb') {
            try {
                Broadcast::connection('reverb')->broadcast(
                    [new PrivateChannel('field-tracks')], 'fixes.changed', []
                );
            } catch (\Throwable $error) {
                Log::warning('GPS push unavailable. Clients will poll.', ['exception_type' => get_class($error)]);
            }
        }

        return response()->noContent();
    }

    public function tracks(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'central-admin', 403);
        $rows = DB::table('field_fixes')->where('captured_at', '>=', now()->utc()->subDay()->format('Y-m-d\TH:i:s.v\Z'))
            ->orderByDesc('captured_at')->limit(5000)->get(['trip', 'latitude', 'longitude', 'accuracy', 'captured_at']);

        return response()->json(['points' => $rows])->header('Cache-Control', 'private, no-store');
    }

    private function surveyor(Request $request): User
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\A[0-9a-f]{64}\z/', $token), 401, 'Sign in again to sync.');

        $userId = DB::table('field_tokens')
            ->where('digest', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->value('user_id');
        $user = $userId ? User::find($userId) : null;
        abort_unless($user && $user->role === 'community', 401, 'Sign in again to sync.');

        return $user;
    }

    private function catalogue(User $user): array
    {
        $locations = [];
        foreach (SurveyCapture::locations($user) as $code => $location) {
            $locations[] = ['code' => $code] + $location;
        }

        return [
            'user' => ['id' => $user->id, 'name' => $user->name, 'district' => $user->district],
            'locations' => $locations,
            'catalogue_version' => hash('sha256', json_encode($locations, JSON_THROW_ON_ERROR)),
        ];
    }

    private function receipt(SurveyReport $report): array
    {
        $event = collect($report->history)->last();

        return [
            'id' => $report->id,
            'feature_id' => $report->feature_id,
            'title' => $report->title,
            'status' => $report->status,
            'feedback' => $event['feedback'] ?? null,
            'status_reply' => $report->status_reply,
            'updated_at' => $report->updated_at->toIso8601String(),
        ];
    }

    private function photo(Request $request): ?array
    {
        $data = $request->validate(['photo' => ['nullable', 'string', 'max:2800000']]);
        if (! isset($data['photo'])) {
            return null;
        }

        $bytes = base64_decode($data['photo'], true);
        $image = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (! $image || ! in_array($image['mime'], ['image/jpeg', 'image/png'], true)
            || strlen($bytes) > 2097152 || $image[0] > 4000 || $image[1] > 4000) {
            throw ValidationException::withMessages(['photo' => 'Attach a JPEG or PNG of up to 2 MB and 4000 pixels per side.']);
        }

        return ['mime_type' => $image['mime'], 'encoded_bytes' => base64_encode($bytes)];
    }
}
