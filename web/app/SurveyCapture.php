<?php

namespace App;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SurveyCapture
{
    public static function locations(User $user): array
    {
        $locations = config('survey.locations');

        if (in_array($user->role, ['central-admin', 'memd', 'uedcl', 'era', 'uetcl', 'off-grid'], true)) {
            return $locations + NorthCatalogue::villages(null);
        }

        if (! $user->district) {
            return [];
        }

        return NorthCatalogue::villages($user->district) + array_filter(
            $locations,
            fn (array $location): bool => $location['district'] === $user->district,
        );
    }

    public static function data(Request $request, User $user): array
    {
        $locations = self::locations($user);
        $data = $request->validate([
            'location_code' => ['required', Rule::in(array_keys($locations))],
            'title' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'user_category' => ['nullable', Rule::in(['Household cluster', 'Trading centre', 'Public institution', 'Productive-use site', 'Water pumping station'])],
            'estimated_scale' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'reporter_contact' => ['nullable', 'string', 'max:254'],
            'sensitivity_flag' => ['nullable', Rule::in(['None', 'Land tenure or dispute', 'Refugee or host-community context', 'Gender-related note'])],
            'points' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'points.*' => ['required', 'array:latitude,longitude,accuracy,captured_at'],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'numeric', 'gt:0', 'max:100000'],
            'points.*.captured_at' => ['nullable', 'date_format:Y-m-d\TH:i:s.v\Z'],
        ]);
        $data['district'] = $locations[$data['location_code']]['district'];
        $data['subcounty'] = $locations[$data['location_code']]['subcounty'];
        $data['parish'] = $locations[$data['location_code']]['parish'];
        $data['points'] = array_map(fn (array $point): array => [
            'latitude' => (float) $point['latitude'],
            'longitude' => (float) $point['longitude'],
            'accuracy' => isset($point['accuracy']) ? (float) $point['accuracy'] : null,
            'captured_at' => $point['captured_at'] ?? null,
        ], $data['points']);

        return $data;
    }

    public static function event(User $user, string $status, ?string $feedback = null): array
    {
        return [
            'user_id' => $user->id,
            'role' => $user->role,
            'status' => $status,
            'feedback' => $feedback,
            'at' => now()->toIso8601String(),
        ];
    }
}
