<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('line_proposals', function (Blueprint $table) {
            $table->uuid('id');
            $table->unsignedInteger('revision');
            $table->foreignId('author_id')->constrained('users');
            $table->string('name', 120);
            $table->unsignedInteger('volts');
            $table->json('vertices');
            $table->timestamp('created_at');
            $table->primary(['id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('line_proposals');
    }
};
