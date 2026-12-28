<?php

use App\Arc1960;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_reports', fn (Blueprint $table) => $table->json('arc1960_points')->nullable());
        Schema::table('line_proposals', fn (Blueprint $table) => $table->json('arc1960_vertices')->nullable());
        Schema::table('field_fixes', function (Blueprint $table): void {
            $table->double('arc1960_easting')->nullable();
            $table->double('arc1960_northing')->nullable();
        });

        foreach (DB::table('survey_reports')->select('id', 'points')->lazyById(250) as $report) {
            DB::table('survey_reports')->where('id', $report->id)->update([
                'arc1960_points' => json_encode(Arc1960::reportPoints(json_decode($report->points, true) ?? []), JSON_THROW_ON_ERROR),
            ]);
        }
        foreach (DB::table('line_proposals')->select('id', 'revision', 'vertices')->orderBy('id')->orderBy('revision')->lazy(250) as $line) {
            DB::table('line_proposals')->where('id', $line->id)->where('revision', $line->revision)->update([
                'arc1960_vertices' => json_encode(Arc1960::vertices(json_decode($line->vertices, true, 512, JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR),
            ]);
        }
        foreach (DB::table('field_fixes')->select('id', 'longitude', 'latitude')->lazyById(250) as $fix) {
            [$east, $north] = Arc1960::project($fix->longitude, $fix->latitude) ?? [null, null];
            DB::table('field_fixes')->where('id', $fix->id)->update([
                'arc1960_easting' => $east, 'arc1960_northing' => $north,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('field_fixes', fn (Blueprint $table) => $table->dropColumn(['arc1960_easting', 'arc1960_northing']));
        Schema::table('line_proposals', fn (Blueprint $table) => $table->dropColumn('arc1960_vertices'));
        Schema::table('survey_reports', fn (Blueprint $table) => $table->dropColumn('arc1960_points'));
    }
};
