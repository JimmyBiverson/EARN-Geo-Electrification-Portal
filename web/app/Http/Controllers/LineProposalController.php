<?php

namespace App\Http\Controllers;

use App\Arc1960;
use App\NorthCatalogue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LineProposalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(config('agency.'.$request->user()->role.'.proposals'), 403);

        return response()->json(self::latest()->map(function ($row) {
            $row->vertices = json_decode($row->vertices);

            return $row;
        }));
    }

    public static function latest(): Collection
    {
        $latest = DB::table('line_proposals')->selectRaw('id, max(revision) AS rev')->groupBy('id');

        return DB::table('line_proposals as p')->joinSub($latest, 'latest', fn ($join) => $join->on('latest.id', '=', 'p.id')->on('latest.rev', '=', 'p.revision'))->orderBy('p.name')->get(['p.id', 'p.revision', 'p.name', 'p.volts', 'p.vertices', 'p.created_at']);
    }

    public function save(Request $request, string $id): JsonResponse
    {
        abort_unless(config('agency.'.$request->user()->role.'.proposals') === 'edit', 403);
        $data = $request->validate([
            'revision' => 'required|integer|min:0|max:1000000',
            'name' => 'required|string|max:120',
            'volts' => 'required|integer|in:240,415,11000,33000,66000,132000,220000,400000',
            'vertices' => 'required|array|list|min:2|max:500',
            'vertices.*' => 'array|list|size:2',
            'vertices.*.0' => 'required|numeric|between:30,36',
            'vertices.*.1' => 'required|numeric|between:0,5',
        ]);
        $id = strtolower($id);
        $points = array_map(fn ($p) => [(float) $p[0], (float) $p[1]], $data['vertices']);
        $units = NorthCatalogue::units();
        foreach ($points as $i => $point) {
            if (($i && $point === $points[$i - 1]) || ! NorthCatalogue::districtAt($point[0], $point[1], $units)) {
                throw ValidationException::withMessages(['vertices' => 'Point '.($i + 1).' repeats the preceding vertex or lies outside the northern reference boundaries.']);
            }
        }
        $revision = (int) $data['revision'];
        $record = ['id' => $id, 'revision' => $revision + 1, 'author_id' => $request->user()->id, 'name' => $data['name'], 'volts' => (int) $data['volts'], 'vertices' => json_encode($points, JSON_THROW_ON_ERROR), 'created_at' => now()];
        $record['arc1960_vertices'] = json_encode(Arc1960::vertices($points), JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($id, $revision, $record) {
            $latest = DB::table('line_proposals')->where('id', $id)->orderByDesc('revision')->first();
            abort_if(($latest->revision ?? 0) !== $revision, 409, 'A newer revision exists. Reload before editing.');
            try {
                DB::table('line_proposals')->insert($record);
            } catch (UniqueConstraintViolationException) {
                abort(409, 'A newer revision exists.');
            }
        }, 3);

        return response()->json(['id' => $id, 'revision' => $revision + 1], $revision ? 200 : 201);
    }
}
