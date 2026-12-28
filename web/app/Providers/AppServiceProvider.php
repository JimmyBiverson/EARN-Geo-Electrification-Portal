<?php

namespace App\Providers;

use App\Mail\ReportStatus;
use App\Models\SurveyReport;
use App\Models\User;
use App\PortalMail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->beforeResolving('mail.manager', fn () => PortalMail::apply());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('portal-login', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';
            $ip = $request->ip();
            $channel = $request->is('api/*') ? 'field' : 'web';

            return [
                Limit::perMinute(6)->by($channel.':login:email:'.hash('sha256', $email).'|'.$ip),
                Limit::perMinute(120)->by($channel.':login:ip:'.$ip),
            ];
        });

        User::updated(function (User $user) {
            if ($user->wasChanged(['password', 'email', 'role', 'district', 'suspended_at'])) {
                DB::table('field_tokens')->where('user_id', $user->id)->delete();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))
                        ->where('user_id', $user->id)->delete();
                }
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
