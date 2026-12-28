<?php

namespace App;

use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ReportVisibility
{
    public static function query(User $user): Builder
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

        return match (config('agency.'.$user->role.'.reports')) {
            'edit' => $query,
            'view' => $query->whereIn('status', ['validated', 'shared', 'planned', 'referred', 'deferred', 'already_served', 'duplicate']),
            'unserved' => $query->whereIn('status', ['validated', 'shared', 'referred']),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
