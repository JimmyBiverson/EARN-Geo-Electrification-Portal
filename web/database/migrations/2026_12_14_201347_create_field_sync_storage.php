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
        Schema::create('field_tokens', function (Blueprint $table) {
            $table->string('digest', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at');
        });

        Schema::table('survey_reports', function (Blueprint $table) {
            $table->string('upload_fingerprint', 64)->nullable();
        });

        Schema::create('survey_report_photos', function (Blueprint $table) {
            $table->foreignUuid('survey_report_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('mime_type');
            $table->longText('encoded_bytes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('survey_report_photos');
        Schema::table('survey_reports', function (Blueprint $table) {
            $table->dropColumn('upload_fingerprint');
        });
        Schema::dropIfExists('field_tokens');
    }
};
