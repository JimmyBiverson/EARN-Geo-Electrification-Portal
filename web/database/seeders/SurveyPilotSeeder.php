<?php

namespace Database\Seeders;

use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class SurveyPilotSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('The survey pilot seed is available only in local and testing environments.');
        }

        $password = getenv('SURVEY_PILOT_PASSWORD');
        if ($password === false || strlen($password) < 12) {
            throw new RuntimeException('Set SURVEY_PILOT_PASSWORD to at least 12 characters to create the local pilot accounts.');
        }

        foreach (config('survey.workspaces') as $role => $workspace) {
            $account = User::firstOrNew(['email' => $role.'@survey.test']);
            $account->forceFill([
                'name' => $workspace['role'],
                'role' => $role,
                'district' => $role === 'central-admin' ? null : 'Gulu',
                'password' => $password,
            ])->save();
        }

        $collector = User::where('email', 'community@survey.test')->firstOrFail();
        $reports = [
            ['id' => '01916db2-8f10-7b45-88c0-f31c54e79001', 'title' => 'Layibi crossing survey', 'status' => 'submitted'],
            ['id' => '01916db2-8f10-7b45-88c0-f31c54e79002', 'title' => 'Layibi access road survey', 'status' => 'validated'],
        ];

        foreach ($reports as $record) {
            if (SurveyReport::find($record['id'])) {
                $existing = SurveyReport::findOrFail($record['id']);
                $featureId = 'EARN-'.str_replace('-', '', $record['id']);
                if ($existing->feature_id !== $featureId) {
                    $existing->update([
                        'feature_id' => $featureId,
                        'status_reply' => 'Reference: '.$featureId."\nOutcome: ".($existing->status === 'validated' ? 'Validated' : 'Awaiting validation')."\nReason: Your report has been updated by the EARN technical team.\nIndicative timing: 48–72 hours for validation\nContact: MEMD Rural Electrification Department",
                        'status_reply_at' => now(),
                    ]);
                }

                continue;
            }

            $report = SurveyReport::factory()->make([
                'user_id' => $collector->id,
                'feature_id' => 'EARN-'.str_replace('-', '', $record['id']),
                'title' => $record['title'],
                'notes' => 'Illustrative pilot report.',
                'status' => $record['status'],
            ]);
            $report->id = $record['id'];
            $history = $report->history;
            $history[0]['user_id'] = $collector->id;
            if ($record['status'] === 'validated') {
                $history[] = ['user_id' => User::where('email', 'memd@survey.test')->value('id'), 'role' => 'memd', 'status' => 'validated', 'feedback' => null, 'at' => now()->toIso8601String()];
            }
            $report->history = $history;
            $report->save();
        }
    }
}
