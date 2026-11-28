<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('reference')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('prompt');
            $table->string('size', 20);
            $table->string('quality', 20);
            $table->jsonb('reference_image_urls')->default('[]');
            $table->string('status', 20)->index();

            $table->string('provider_generation_id', 100)->nullable()->unique();
            $table->jsonb('provider_rates')->nullable();
            $table->unsignedSmallInteger('submit_attempts')->default(0);

            $table->bigInteger('estimated_provider_cost_nano_usd');
            $table->bigInteger('estimated_user_cost_nano_usd');
            $table->bigInteger('actual_provider_cost_nano_usd')->nullable();
            $table->bigInteger('actual_user_cost_nano_usd')->nullable();

            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->unsignedInteger('total_tokens')->nullable();

            $table->text('image_url')->nullable();
            $table->timestampTz('image_url_expires_at')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->text('failure_message')->nullable();

            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('provider_started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
