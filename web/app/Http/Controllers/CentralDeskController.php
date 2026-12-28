<?php

namespace App\Http\Controllers;

use App\Models\SurveyReport;
use App\Models\User;
use App\PilotGeography;
use App\ReportVisibility;
use App\SurveyCapture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CentralDeskController extends Controller
{
    public const PAGES = [
        'intake' => 'Intake & Validation',
        'database' => 'Geodatabase',
        'analysis' => 'Map & Analysis',
        'handoff' => 'Agency Handoff',
        'reports' => 'Reports',
        'settings' => 'Settings',
    ];

    public static function guard(User $user): void
    {
        abort_unless($user->role === 'central-admin' && $user->hasVerifiedEmail(), 403);
    }

    public static function stats(User $user): array
    {
        self::guard($user);
        $query = ReportVisibility::query($user);
        $totals = (clone $query)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $recent = (clone $query)->latest('created_at')->orderByDesc('id')->first(['id', 'district', 'points', 'created_at']);
        $pending = DB::table('field_tokens')->where('expires_at', '>', now())->pluck('digest')
            ->map(fn ($digest) => cache()->get('field-pending:'.$digest))->filter(fn ($n) => is_int($n));

        return [
            'incoming' => $totals->sum(),
            'queue' => $totals['submitted'] ?? 0,
            'validated' => collect(['validated', 'shared', 'planned', 'referred', 'deferred'])->sum(fn ($k) => $totals[$k] ?? 0),
            'pending' => $pending->isEmpty() ? null : $pending->sum(),
            'devices' => $pending->count(),
            'ready' => ($totals['validated'] ?? 0) + ($totals['shared'] ?? 0),
            'recent' => $recent ? ['id' => $recent->id, 'district' => $recent->district, 'position' => $recent->points[0] ?? null, 'time' => $recent->created_at->toIso8601String()] : null,
            'weekly' => (clone $query)->where('created_at', '>=', now()->subDays(7))->count(),
            'byStatus' => $totals,
            'agencies' => (clone $query)->whereNotNull('intake_agency')->selectRaw('intake_agency,count(*) as n')->groupBy('intake_agency')->pluck('n', 'intake_agency'),
        ];
    }

    public static function queue(Request $request, User $user, string $section)
    {
        self::guard($user);
        $input = $request->validate([
            'q' => 'nullable|string|max:120',
            'district' => 'nullable|string|max:120',
            'status' => ['nullable', Rule::in(array_keys(SurveyReport::STATUSES))],
            'agency' => ['nullable', Rule::in([...array_keys(SurveyReport::INTAKE_AGENCIES), 'unassigned'])],
            'page' => 'nullable|integer|min:1|max:100000',
        ]);
        $query = ReportVisibility::query($user);
        if ($section === 'intake') {
            $query->where('status', 'submitted');
        }
        if ($section === 'handoff') {
            $query->whereIn('status', ['validated', 'shared', 'planned', 'referred', 'deferred']);
        }
        if ($section === 'database') {
            $query->whereIn('status', ['validated', 'shared', 'planned', 'referred', 'deferred']);
        }
        if ($district = $input['district'] ?? null) {
            $query->where('district', $district);
        }
        if ($status = $input['status'] ?? null) {
            $query->where('status', $status);
        }
        if ($agency = $input['agency'] ?? null) {
            $query->where('intake_agency', $agency === 'unassigned' ? null : $agency);
        }
        if ($term = $input['q'] ?? null) {
            $query->where(fn ($q) => $q->where('title', 'like', '%'.$term.'%')->orWhere('feature_id', 'like', '%'.$term.'%')->orWhere('district', 'like', '%'.$term.'%')->orWhere('id', 'like', '%'.$term.'%'));
        }
        if ($section === 'intake') {
            $query->oldest('created_at');
        } else {
            $query->latest('updated_at');
        }

        return $query->orderBy('id')->paginate(25, ['id', 'title', 'feature_id', 'district', 'location_code', 'status', 'intake_agency', 'created_at', 'updated_at', 'points', 'notes', 'history'])->withQueryString();
    }

    public function index(Request $request, string $section)
    {
        $user = $request->user();
        self::guard($user);
        abort_unless(isset(self::PAGES[$section]), 404);
        $stats = self::stats($user);
        $rows = $section === 'settings' ? null : self::queue($request, $user, $section);
        $districts = ReportVisibility::query($user)->distinct()->orderBy('district')->pluck('district');
        $locations = config('survey.locations');
        $layers = $section === 'database' ? app(PilotGeography::class)->mapLayers(SurveyCapture::locations($user), true) : [];
        $permissions = config('agency');
        $users = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return view('survey.central', compact('layers', 'user', 'stats', 'section', 'rows', 'districts', 'locations', 'permissions', 'users'));
    }

    public static function assign(Request $request, User $actor): int
    {
        self::guard($actor);
        $values = $request->validate([
            'ids' => 'required|array|list|min:1|max:25',
            'ids.*' => 'required|uuid|distinct',
            'agency' => ['required', Rule::in(array_keys(SurveyReport::INTAKE_AGENCIES))],
        ]);

        return DB::transaction(function () use ($actor, $values) {
            $records = ReportVisibility::query($actor)->whereIn('id', $values['ids'])->orderBy('id')->lockForUpdate()->get();
            if ($records->count() !== count($values['ids']) || $records->contains(fn ($r) => $r->status !== 'submitted')) {
                throw ValidationException::withMessages(['ids' => 'A report changed or is outside the queue. Refresh the queue and select again.']);
            }
            $count = 0;
            foreach ($records as $record) {
                if ($record->intake_agency === $values['agency']) {
                    continue;
                }
                $agency = SurveyReport::INTAKE_AGENCIES[$values['agency']];
                $record->intake_agency = $values['agency'];
                $record->history = [...($record->history ?? []), SurveyCapture::event($actor, $record->status, 'Intake assigned to '.$agency)];
                $record->save();
                $count++;
            }

            return $count;
        }, 3);
    }

    public function assignWeb(Request $request)
    {
        $count = self::assign($request, $request->user());

        return back()->with('notice', $count.' intake assignments updated.');
    }

    public function access(Request $request,User $account)
    {
        self::guard($request->user());
        abort_if($request->user()->is($account),403);
        $values=$request->validate(['access'=>['required',Rule::in(['suspend','restore'])]]);
        DB::transaction(function()use($account,$values){
            $locked=User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $suspend=$values['access']==='suspend';
            if($suspend===filled($locked->suspended_at))return;
            $locked->forceFill(['suspended_at'=>$suspend?now():null,'remember_token'=>null])->save();
        });
        return back()->with('notice','Access updated. Existing sessions must sign in again.');
    }

    public function revoke(Request $request, User $account)
    {
        self::guard($request->user());
        abort_if($request->user()->is($account), 403);
        DB::transaction(function () use ($account) {
            $account = User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $account->forceFill(['remember_token' => null])->save();
            DB::table('field_tokens')->where('user_id', $account->id)->delete();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id',$account->id)->delete();
            }
        });

        return back()->with('notice','Active mobile tokens and database sessions revoked. This user can sign in again.');
    }
}
