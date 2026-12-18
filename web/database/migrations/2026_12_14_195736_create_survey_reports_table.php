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
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable();
            $table->string('district')->nullable();
        });

        Schema::create('survey_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('location_code');
            $table->string('district');
            $table->string('title');
            $table->text('notes')->nullable();
            $table->json('points');
            $table->string('status')->default('submitted');
            $table->json('history');
            $table->timestamps();
            $table->index(['district', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('survey_reports');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'district']);
        });
    }
};
