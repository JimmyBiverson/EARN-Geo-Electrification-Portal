<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_reports', function (Blueprint $table) {
            $table->string('feature_id')->nullable()->unique();
            $table->string('subcounty')->nullable();
            $table->string('parish')->nullable();
            $table->string('user_category')->nullable();
            $table->unsignedInteger('estimated_scale')->nullable();
            $table->decimal('distance_to_nearest_line_m', 10, 2)->nullable();
            $table->string('linked_record_id')->nullable()->index();
            $table->string('earn_component', 2)->nullable();
            $table->boolean('donor_overlap')->default(false);
            $table->text('outcome_reason')->nullable();
            $table->string('referred_developer')->nullable();
            $table->string('sensitivity_flag')->nullable();
            $table->string('reporter_contact')->nullable();
            $table->text('status_reply')->nullable();
            $table->timestamp('status_reply_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('survey_reports', function (Blueprint $table) {
            $table->dropUnique(['feature_id']);
            $table->dropColumn([
                'feature_id', 'subcounty', 'parish', 'user_category', 'estimated_scale',
                'distance_to_nearest_line_m', 'linked_record_id', 'earn_component',
                'donor_overlap', 'outcome_reason', 'referred_developer',
                'sensitivity_flag', 'reporter_contact', 'status_reply', 'status_reply_at',
            ]);
        });
    }
};
