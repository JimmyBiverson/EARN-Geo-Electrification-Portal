<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_fixes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('trip');
            $t->string('captured_at', 24)->index();
            foreach (['latitude', 'longitude', 'accuracy'] as $column) {
                $t->double($column);
            }
            $t->unique(['user_id', 'trip', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_fixes');
    }
};
