<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_event_id', 100)->unique();
            $table->string('type', 50);
            $table->string('provider_generation_id', 100)->nullable()->index();
            $table->string('generation_reference', 26)->nullable()->index();
            $table->unsignedSmallInteger('delivery_attempt')->default(1);
            $table->jsonb('payload');
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable()->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_events');
    }
};
