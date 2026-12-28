<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_mail_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('host', 253);
            $table->unsignedSmallInteger('port');
            $table->string('scheme', 8);
            $table->string('username');
            $table->text('encrypted_password');
            $table->string('from_address');
            $table->string('from_name', 120);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_mail_settings');
    }
};
