<?php

namespace App\Providers;

use App\Mail\ReportStatus;
use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        User::updated(function (User $user) {
            if ($user->wasChanged(['password', 'role', 'district'])) {
                DB::table('field_tokens')->where('user_id', $user->id)->delete();
            }
        });

        SurveyReport::saved(function (SurveyReport $report) {
            if (! config('survey.status_email') || ! $report->status_reply ||
                (! $report->wasRecentlyCreated && ! $report->wasChanged('status_reply'))) {
                return;
            }
            $user = User::find($report->user_id);
            if ($user?->email_verified_at && in_array($user->role, ['community', 'district'], true)) {
                Mail::to($user->email)->queue(new ReportStatus($report->status_reply));
            }
        });
    }
}
