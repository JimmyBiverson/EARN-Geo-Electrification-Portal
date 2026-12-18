<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('survey_reports', function (Blueprint $table) {
            $table->string('intake_agency', 12)->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('survey_reports', function (Blueprint $table) {
            $table->dropIndex(['intake_agency']);
            $table->dropColumn('intake_agency');
        });
    }
};
