<?php

namespace App\Models;

use App\Arc1960;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'id', 'user_id', 'location_code', 'district', 'subcounty', 'parish', 'title', 'notes',
    'points', 'status', 'history', 'upload_fingerprint', 'intake_agency', 'feature_id',
    'user_category', 'estimated_scale', 'distance_to_nearest_line_m', 'linked_record_id',
    'earn_component', 'donor_overlap', 'outcome_reason', 'referred_developer',
    'sensitivity_flag', 'reporter_contact', 'status_reply', 'status_reply_at',
])]
class SurveyReport extends Model
{
    use HasFactory, HasUuids;

    public const INTAKE_AGENCIES = ['memd' => 'MEMD', 'uedcl' => 'UEDCL'];

    public const STATUSES = [
        'submitted' => 'Awaiting validation',
        'returned' => 'Corrections requested',
        'validated' => 'Validated',
        'already_served' => 'Already served',
        'duplicate' => 'Duplicate (merged)',
        'planned' => 'Planned',
        'referred' => 'Referred',
        'deferred' => 'Deferred',
        'shared' => 'Shared with community',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $report): void {
            if ($report->isDirty('points')) {
                $report->arc1960_points = Arc1960::reportPoints($report->points ?? []);
            }
        });
    }

    protected function casts(): array
    {
        return ['points' => 'array', 'history' => 'array', 'arc1960_points' => 'array'];
    }
}
