<?php

namespace Database\Factories;

use App\Models\SurveyReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SurveyReport>
 */
class SurveyReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'community', 'district' => 'Gulu']),
            'location_code' => 'gulu-layibi',
            'district' => 'Gulu',
            'title' => fake()->sentence(4),
            'status' => 'submitted',
            'points' => [
                ['latitude' => 2.751, 'longitude' => 32.2885, 'accuracy' => 4.6, 'captured_at' => null],
                ['latitude' => 2.751009, 'longitude' => 32.2885, 'accuracy' => 4.2, 'captured_at' => null],
            ],
            'history' => [
                ['user_id' => null, 'role' => 'community', 'status' => 'submitted', 'feedback' => null, 'at' => now()->toIso8601String()],
            ],
        ];
    }
}
