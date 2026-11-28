<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('circuit_breakers', function (Blueprint $table): void {
            $table->string('name', 120)->primary();
            $table->string('state', 20)->default('closed');
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->unsignedInteger('cooldown_seconds')->default(30);
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('open_until')->nullable();
            $table->timestampTz('probe_started_at')->nullable();
            $table->timestampTz('last_failure_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('circuit_breakers');
    }
};
