<?php

namespace App\Http\Controllers;

use App\Arc1960;
use App\Models\User;
use App\NorthCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AgencyRecordController extends Controller
{
    public const LABELS = ['regulation' => 'Tariff and regulatory records', 'off-grid' => 'Off-grid and mini-grid sites'];

    public function index(Request $request, string $layer): View
    {
        $user = $request->user();
        $access = self::access($user, $layer);
        $records = self::latest($layer);
        $selected = $records->firstWhere('id', $request->query('record'));
        $canWrite = $access === 'edit' || ($access === 'edit-own' &&
            (! $selected || (int) $selected->owner_id === $user->id));
        $history = $selected ? DB::table('agency_records')->where('id', $selected->id)
            ->orderByDesc('revision')->get(['revision', 'created_at']) : collect();

        return view('survey.agency', compact('layer', 'records', 'selected', 'canWrite', 'history'));
    }

    public function save(Request $request, string $layer): RedirectResponse
    {
        $user = $request->user();
        $access = self::access($user, $layer);
        abort_unless(in_array($access, ['edit', 'edit-own'], true), 403);
        $data = $request->validate([
            'id' => 'required|uuid',
            'revision' => 'required|integer|min:0|max:1000000',
            'name' => 'required|string|max:120',
            'reference' => 'required|string|max:100',
            'status' => ['required', Rule::in($layer === 'regulation' ? ['draft', 'effective', 'superseded'] : ['proposed', 'operational', 'retired'])],
            'effective_date' => $layer === 'regulation' ? 'required|date_format:Y-m-d' : 'prohibited',
            'tariff_ugx_kwh' => $layer === 'regulation' ? 'nullable|numeric|min:0|max:1000000' : 'prohibited',
            'capacity_kw' => $layer === 'off-grid' ? 'nullable|numeric|min:0|max:1000000' : 'prohibited',
            'longitude' => 'required|numeric|between:30,36',
            'latitude' => 'required|numeric|between:0,5',
        ]);
        $id = strtolower($data['id']);
        $position = [(float) $data['longitude'], (float) $data['latitude']];
        $district = NorthCatalogue::districtAt(...$position);
        if (! $district) {
            throw ValidationException::withMessages(['longitude' => 'Choose a location inside the Northern Uganda reference boundaries.']);
        }
        $revision = (int) $data['revision'];

        DB::transaction(function () use ($data, $id, $layer, $user, $access, $position, $district, $revision): void {
            $latest = DB::table('agency_records')->where('id', $id)->orderByDesc('revision')->lockForUpdate()->first();
            abort_if($latest && $latest->layer !== $layer, 404);
            abort_if($latest && $access === 'edit-own' && (int) $latest->owner_id !== $user->id, 403);
            abort_if((int) ($latest->revision ?? 0) !== $revision, 409, 'This record changed. Reload its current revision before saving.');
            $properties = array_intersect_key($data, array_flip(['name', 'reference', 'status', 'effective_date', 'tariff_ugx_kwh', 'capacity_kw']));
            foreach (['tariff_ugx_kwh', 'capacity_kw'] as $number) {
                if (isset($properties[$number])) {
                    $properties[$number] = (float) $properties[$number];
                }
            }
            try {
                DB::table('agency_records')->insert([
                    'id' => $id, 'revision' => $revision + 1, 'layer' => $layer,
                    'owner_id' => $latest->owner_id ?? $user->id, 'editor_id' => $user->id,
                    'district' => $district, 'properties' => json_encode($properties, JSON_THROW_ON_ERROR),
                    'position' => json_encode($position, JSON_THROW_ON_ERROR),
                    'arc1960_position' => json_encode(Arc1960::project(...$position), JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                abort(409, 'This record changed. Reload its current revision before saving.');
            }
        }, 3);

        return redirect()->route('agency.index', ['layer' => $layer, 'record' => $id])->with('notice', 'Revision saved.');
    }

    public static function access(User $user, string $layer): string
    {
        abort_unless(isset(self::LABELS[$layer]), 404);
        $access = config("agency.{$user->role}.$layer");
        abort_unless($access, 403);

        return $access;
    }

    public static function latest(string $layer): Collection
    {
        $latest = DB::table('agency_records')->where('layer', $layer)->selectRaw('id, max(revision) as latest_revision')->groupBy('id');

        return DB::table('agency_records as record')->joinSub($latest, 'latest', fn ($join) => $join
            ->on('record.id', '=', 'latest.id')->on('record.revision', '=', 'latest.latest_revision'))
            ->orderBy('record.district')->orderBy('record.id')->get(['record.*'])
            ->map(function ($row) {
                $row->properties = json_decode($row->properties, true, 512, JSON_THROW_ON_ERROR);
                $row->position = json_decode($row->position, true, 512, JSON_THROW_ON_ERROR);

                return $row;
            });
    }

    public static function features(string $layer): array
    {
        return self::latest($layer)->map(fn ($row) => [
            'type' => 'Feature',
            'properties' => $row->properties + ['id' => $row->id, 'revision' => $row->revision, 'district' => $row->district],
            'geometry' => ['type' => 'Point', 'coordinates' => $row->position],
        ])->all();
    }
}
