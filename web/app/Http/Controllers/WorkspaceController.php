<?php

namespace App\Http\Controllers;

use App\Models\SurveyReport;
use App\Models\User;
use App\PilotGeography;
use App\ReportExport;
use App\SurveyCapture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function index(Request $request, PilotGeography $geography): View
    {
        $user = $request->user();
        $workspace = config('survey.workspaces.'.$user->role);
        abort_unless($workspace, 403);

        $locations = SurveyCapture::locations($user);
        $fields = ['district', 'county', 'subcounty', 'parish', 'village'];
        $agencies = SurveyReport::INTAKE_AGENCIES;
        $filters = $request->validate(array_fill_keys($fields, ['nullable', 'string', 'max:120']) + [
            'status' => ['nullable', Rule::in(array_keys(SurveyReport::STATUSES))],
            'component' => ['nullable', Rule::in(['C1', 'C2', 'C3', 'C4'])],
            'agency' => ['nullable', Rule::in([...array_keys($agencies), 'unassigned'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $locationFilters = array_filter(array_intersect_key($filters, array_flip($fields)));
        $matching = array_filter($locations, function (array $location) use ($locationFilters): bool {
            foreach ($locationFilters as $field => $value) {
                if ($location[$field] !== $value) {
                    return false;
                }
            }

            return true;
        });

        $query = $this->visibleReports($user);
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['component'])) {
            $query->where('earn_component', $filters['component']);
        }
        if (($filters['agency'] ?? null) === 'unassigned') {
            $query->whereNull('intake_agency');
        } elseif (! empty($filters['agency'])) {
            $query->where('intake_agency', $filters['agency']);
        }
        $reports = $query->latest('updated_at')->orderBy('id')->get()
            ->filter(fn (SurveyReport $report): bool => isset($matching[$report->location_code]))->values();
        if (! empty($filters['q'])) {
            $reports = $reports->filter(fn (SurveyReport $report): bool => Str::contains(
                $report->id.' '.$report->title.' '.implode(' ', array_intersect_key($locations[$report->location_code], array_flip($fields))),
                $filters['q'], ignoreCase: true,
            ))->values();
        }
        $pages = max(1, (int) ceil($reports->count() / 100));
        $page = min($pages, max(1, $request->integer('page', 1)));
        $selected = $reports->firstWhere('id', $request->string('report')->toString());
        $actions = $selected ? $this->reviewActions($user, $selected) : [];
        $hasPhoto = $selected && DB::table('survey_report_photos')->where('survey_report_id', $selected->id)->exists();
        $mapReports = $reports->map(fn (SurveyReport $report): array => [
            'title' => $report->title,
            'url' => route('workspace', array_merge(array_filter($filters), ['report' => $report->id])),
            'points' => array_slice($report->points, 0, 1),
            'status' => $report->status,
            'selected' => $report->id === $selected?->id,
        ])->values();
        $reference = $user->role === 'community' ? 'community-capture' : $user->role;
        $canViewNetwork = ! config('survey.network_file') || in_array($user->role, ['central-admin', 'memd', 'uedcl'], true);
        $layers = $geography->mapLayers($locations, $canViewNetwork);
        $checks = $selected && in_array($user->role, ['central-admin', 'memd', 'uedcl'], true)
            ? $geography->checks($selected, $locations, $this->visibleReports($user)
                ->where('district', $selected->district)->where('id', '!=', $selected->id)
                ->get(['id', 'title', 'points']))
            : null;

        // Only send pilot centres and visible report metadata to institutional pages.
        if (! in_array($user->role, ['community', 'district'], true)) {
            $locations = array_intersect_key($locations, array_flip($reports->pluck('location_code')->all())) + config('survey.locations');
        }

        $performance = null;
        if (in_array($user->role, ['central-admin', 'memd', 'uedcl'], true)) {
            $turnaround = ['Within 48 h' => 0, '48–72 h' => 0, 'Over 72 h' => 0, 'Waiting under 72 h' => 0, 'Overdue' => 0];
            foreach ($reports as $record) {
                $start = $record->created_at;
                $end = null;
                foreach ($record->history ?? [] as $event) {
                    if (($event['status'] ?? 'submitted') !== 'submitted' && isset($event['at'])) {
                        $end = Carbon::parse($event['at']);
                        break;
                    }
                }
                $hours = $start->diffInHours($end ?? now());
                $bucket = $end ? ($hours <= 48 ? 'Within 48 h' : ($hours <= 72 ? '48–72 h' : 'Over 72 h')) : ($hours > 72 ? 'Overdue' : 'Waiting under 72 h');
                $turnaround[$bucket]++;
            }
            $performance = ['First recorded review' => $turnaround,
                'By category' => $reports->countBy(fn ($r) => $r->user_category ?: 'Unspecified')->sortDesc(),
                'By district' => $reports->countBy('district')->sortDesc()];
            if ($user->role === 'central-admin') {
                $cutoff = now()->subDays(60);
                $performance['Reporter accounts inactive for 60 days'] = User::whereIn('role', ['district', 'community'])->where('created_at', '<=', $cutoff)
                    ->whereNotIn('id', SurveyReport::select('user_id')->where('created_at', '>=', $cutoff)->whereNotNull('user_id'))->get()->countBy('district');
            }
        }

        return view('survey.workspace', compact(
            'performance', 'page', 'pages', 'canViewNetwork',
            'user', 'workspace', 'locations', 'fields', 'filters', 'reports', 'selected', 'actions', 'mapReports', 'reference', 'hasPhoto',
            'checks', 'layers', 'agencies',
        ));
    }

    public function location(Request $request, PilotGeography $geography): JsonResponse
    {
        $user = $request->user();
        abort_unless(config('survey.workspaces.'.$user->role), 403);
        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json([
            'location' => $geography->locate(SurveyCapture::locations($user), (float) $coordinates['longitude'], (float) $coordinates['latitude']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function photo(Request $request, SurveyReport $report): Response
    {
        $this->visibleReports($request->user())->whereKey($report)->firstOrFail();
        $photo = DB::table('survey_report_photos')->where('survey_report_id', $report->id)->first();
        abort_unless($photo, 404);

        return response(base64_decode($photo->encoded_bytes, true), 200, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['community', 'district'], true), 403);
        $request->validate(['offline_id' => ['sometimes', 'uuid']]);
        $id = $request->input('offline_id') ?? (string) Str::uuid();
        $data = SurveyCapture::data($request, $user);
        $photo = $this->photoUpload($request);
        $hash = hash('sha256', json_encode([$data, $photo], JSON_THROW_ON_ERROR));
        $report = DB::transaction(function () use ($id, $user, $data, $hash, $photo) {
            $report = SurveyReport::firstOrCreate(['id' => $id], $data + [
                'user_id' => $user->id,
                'feature_id' => 'EARN-'.Str::upper(Str::substr($id, 0, 8)),
                'status' => 'submitted',
                'history' => [SurveyCapture::event($user, 'submitted')],
                'upload_fingerprint' => $hash,
            ]);
            abort_unless($report->user_id === $user->id && $report->district === $user->district, 404);
            abort_unless($report->upload_fingerprint === $hash, 409);
            if ($report->wasRecentlyCreated) {
                if ($photo) {
                    DB::table('survey_report_photos')->insert(['survey_report_id' => $id] + $photo);
                }
                $report->update(['status_reply' => $this->statusReply($report), 'status_reply_at' => now()]);
            }

            return $report;
        }, 3);

        if ($request->expectsJson()) {
            return response()->json(['received' => $report->id]);
        }

        return redirect()->route('workspace', ['report' => $report->id])->with('notice', 'Report sent for intake validation.');
    }

    public function review(Request $request, SurveyReport $report): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'decision' => ['required', Rule::in(['validated', 'already_served', 'duplicate', 'returned', 'shared'])],
            'feedback' => ['required_if:decision,returned,shared,already_served,duplicate', 'nullable', 'string', 'max:2000'],
            'intake_agency' => ['nullable', Rule::in(array_keys(SurveyReport::INTAKE_AGENCIES))],
            'linked_record_id' => ['exclude_unless:decision,duplicate', 'required', 'uuid', Rule::notIn([$report->id])],
        ]);

        DB::transaction(function () use ($user, $report, $data): void {
            $record = $this->visibleReports($user)->whereKey($report)->lockForUpdate()->firstOrFail();
            abort_unless(array_key_exists($data['decision'], $this->reviewActions($user, $record)), 403);
            if ($data['decision'] === 'duplicate') {
                $target = $this->visibleReports($user)->whereKey($data['linked_record_id'])->where('district', $record->district)->whereNotIn('status', ['returned', 'duplicate'])->lockForUpdate()->first();
                if (! $target || $target->is($record) || SurveyReport::where('linked_record_id', $record->id)->exists()) {
                    throw ValidationException::withMessages(['linked_record_id' => 'Choose an active original in this district. Linked originals cannot be merged again.']);
                }
            }
            $agency = $record->intake_agency;
            if ($agency === null && $record->status === 'submitted') {
                $agency = $user->role === 'central-admin' ? ($data['intake_agency'] ?? null) : $user->role;
            }
            $record->update([
                'status' => $data['decision'],
                'intake_agency' => $agency,
                'linked_record_id' => $data['linked_record_id'] ?? $record->linked_record_id,
                'history' => [...$record->history, SurveyCapture::event($user, $data['decision'], $data['feedback'] ?? null)],
            ]);
            $record->status_reply = $this->statusReply($record);
            $record->status_reply_at = now();
            $record->save();
        });

        return redirect()->route('workspace', ['report' => $report->id])->with('notice', 'Report status updated.');
    }

    public function outcome(Request $request, SurveyReport $report): RedirectResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['central-admin', 'memd', 'uedcl'], true), 403);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['planned', 'referred', 'deferred'])],
            'feedback' => ['required', 'string', 'max:2000'],
            'earn_component' => ['required', Rule::in(['C1', 'C2', 'C3', 'C4'])],
            'referred_developer' => ['nullable', 'required_if:decision,referred', 'string', 'max:160'],
        ]);

        DB::transaction(function () use ($user, $report, $data): void {
            $record = $this->visibleReports($user)->whereKey($report)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($record->status, ['validated', 'shared'], true), 403);
            $record->update([
                'status' => $data['decision'],
                'outcome_reason' => $data['feedback'],
                'earn_component' => $data['earn_component'],
                'referred_developer' => $data['decision'] === 'referred' ? $data['referred_developer'] : null,
                'history' => [...$record->history, SurveyCapture::event($user, $data['decision'], $data['feedback'])],
                'status_reply' => null,
            ]);
            $record->status_reply = $this->statusReply($record);
            $record->status_reply_at = now();
            $record->save();
        });

        return redirect()->route('workspace', ['report' => $report->id])->with('notice', 'Outcome recorded and status reply prepared.');
    }

    public function export(Request $request, string $format): Response
    {
        abort_unless(in_array($format, ['csv', 'kml', 'geojson', 'gpkg', 'shp', 'gdb', 'kmz'], true), 404);
        $user = $request->user();
        $filters = $request->validate(['district' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'string', 'max:40'], 'component' => ['nullable', Rule::in(['C1', 'C2', 'C3', 'C4'])]]);
        $query = $this->visibleReports($user);
        if (! empty($filters['component'])) {
            $query->where('earn_component', $filters['component']);
        }
        if (! empty($filters['district'])) {
            $query->where('district', $filters['district']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $reports = $query->latest('updated_at')->get();

        $rows = $reports->map(fn (SurveyReport $report): array => [
            'feature_id' => $report->feature_id ?? $report->id,
            'title' => $report->title,
            'district' => $report->district,
            'subcounty' => $report->subcounty,
            'parish' => $report->parish,
            'status' => $report->status,
            'category' => $report->user_category,
            'estimated_scale' => $report->estimated_scale,
            'longitude' => $report->points[0]['longitude'] ?? null,
            'latitude' => $report->points[0]['latitude'] ?? null,
            'earn_component' => $report->earn_component,
            'outcome_reason' => $report->outcome_reason,
        ]);

        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            fputcsv($stream, array_keys($rows->first() ?? [
                'feature_id' => null, 'title' => null, 'district' => null, 'subcounty' => null,
                'parish' => null, 'status' => null, 'category' => null, 'estimated_scale' => null,
                'longitude' => null, 'latitude' => null, 'earn_component' => null, 'outcome_reason' => null,
            ]));
            foreach ($rows as $row) {
                fputcsv($stream, array_map(fn ($v) => is_string($v) && preg_match('/^[\s]*[=+@-]/', $v) ? "'".$v : $v, $row));
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            fclose($stream);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="earn-community-reports.csv"',
            ]);
        }

        $features = $rows->filter(fn (array $row): bool => $row['longitude'] !== null && $row['latitude'] !== null)->map(fn (array $row): array => [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [(float) $row['longitude'], (float) $row['latitude']]],
            'properties' => $row,
        ]);
        if (in_array($format, ['gpkg', 'shp', 'gdb'], true)) {
            return ReportExport::vector($format, $features->values()->all());
        }
        if ($format === 'geojson') {
            return response()->json(['type' => 'FeatureCollection', 'features' => $features->values()], 200, [
                'Content-Disposition' => 'attachment; filename="earn-community-reports.geojson"',
            ]);
        }

        $placemarks = $features->map(function (array $feature): string {
            $row = $feature['properties'];
            $coordinates = $feature['geometry']['coordinates'];
            $name = htmlspecialchars((string) $row['title'], ENT_XML1);
            $description = htmlspecialchars((string) ($row['outcome_reason'] ?? $row['status']), ENT_XML1);

            return "<Placemark><name>{$name}</name><description>{$description}</description><Point><coordinates>{$coordinates[0]},{$coordinates[1]},0</coordinates></Point></Placemark>";
        })->implode('');
        $kml = '<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"><Document>'.$placemarks.'</Document></kml>';

        if ($format === 'kmz') {
            return ReportExport::kmz($kml);
        }

        return response($kml, 200, [
            'Content-Type' => 'application/vnd.google-earth.kml+xml',
            'Content-Disposition' => 'attachment; filename="earn-community-reports.kml"',
        ]);
    }

    public function resubmit(Request $request, SurveyReport $report): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['community', 'district'], true), 403);
        abort_unless($report->user_id === $user->id && $report->district === $user->district, 404);
        $data = SurveyCapture::data($request, $user);
        $photo = $this->photoUpload($request);

        $request->validate(['offline_id' => ['sometimes', 'uuid']]);
        $id = $request->input('offline_id');
        DB::transaction(function () use ($user, $report, $data, $photo, $id): void {
            $record = $this->visibleReports($user)->whereKey($report)->lockForUpdate()->firstOrFail();
            if ($id && in_array($id, array_column($record->history, 'offline_id'), true)) {
                return;
            }
            abort_unless($record->status === 'returned', 403);
            $record->update($data + [
                'status' => 'submitted',
                'history' => [...$record->history, SurveyCapture::event($user, 'submitted') + ['offline_id' => $id]],
            ]);
            if ($photo) {
                DB::table('survey_report_photos')->updateOrInsert(
                    ['survey_report_id' => $record->id],
                    ['mime_type' => $photo['mime_type'], 'encoded_bytes' => $photo['encoded_bytes']],
                );
            }
            $record->status_reply = $this->statusReply($record);
            $record->status_reply_at = now();
            $record->save();
        });

        if ($request->expectsJson()) {
            return response()->json(['received' => $id]);
        }

        return redirect()->route('workspace', ['report' => $report->id])->with('notice', 'Corrections sent for intake validation.');
    }

    private function visibleReports(User $user): Builder
    {
        $query = SurveyReport::query();
        if ($user->role === 'central-admin') {
            return $query;
        }

        if ($user->role === 'community') {
            $query->where('district', $user->district);

            return $query->where('user_id', $user->id);
        }

        if ($user->role === 'district') {
            return $query->where('district', $user->district)->where('user_id', $user->id);
        }

        return match ($user->role) {
            'memd', 'uedcl' => $query,
            'era', 'uetcl' => $query->whereIn('status', ['validated', 'shared', 'planned', 'referred', 'deferred', 'already_served', 'duplicate']),
            'off-grid' => $query->whereIn('status', ['validated', 'shared', 'referred']),
            default => $query->whereRaw('1 = 0'),
        };
    }

    private function reviewActions(User $user, SurveyReport $report): array
    {
        if ($report->status === 'submitted' && in_array($user->role, ['central-admin', 'memd', 'uedcl'], true)) {
            return [
                'validated' => 'Validate report',
                'already_served' => 'Mark already served',
                'duplicate' => 'Merge duplicate',
                'returned' => 'Request corrections',
            ];
        }

        if ($report->status === 'validated' && in_array($user->role, ['central-admin', 'district'], true)) {
            return ['shared' => 'Share with community'];
        }

        return [];
    }

    private function photoUpload(Request $request): ?array
    {
        $request->validate(['photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048']]);
        if (! $request->hasFile('photo')) {
            return null;
        }
        $file = $request->file('photo');
        $bytes = file_get_contents($file->getRealPath());

        return [
            'mime_type' => $file->getMimeType(),
            'encoded_bytes' => base64_encode($bytes),
        ];
    }

    private function statusReply(SurveyReport $report): string
    {
        $labels = SurveyReport::STATUSES;
        $timing = match ($report->status) {
            'planned' => 'Indicative timing: planning review',
            'referred' => 'Indicative timing: developer follow-up',
            'deferred' => 'Indicative timing: pending future programme review',
            default => 'Indicative timing: 48–72 hours for validation',
        };
        $reason = $report->outcome_reason ?: (collect($report->history)->last()['feedback'] ?? null) ?: 'Your report has been updated by the EARN technical team.';

        return implode("\n", [
            'Reference: '.$report->feature_id,
            'Outcome: '.($labels[$report->status] ?? $report->status),
            'Reason: '.$reason,
            $timing,
            'Contact: MEMD Rural Electrification Department',
        ]);
    }
}
