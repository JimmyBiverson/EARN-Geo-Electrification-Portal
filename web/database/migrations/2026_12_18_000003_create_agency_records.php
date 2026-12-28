<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_records', function (Blueprint $table): void {
            $table->uuid('id');
            $table->unsignedInteger('revision');
            $table->string('layer', 20)->index();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('editor_id')->constrained('users')->restrictOnDelete();
            $table->string('district', 120)->index();
            $table->json('properties');
            $table->json('position');
            $table->json('arc1960_position');
            $table->timestamp('created_at');
            $table->primary(['id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_records');
    }
};
