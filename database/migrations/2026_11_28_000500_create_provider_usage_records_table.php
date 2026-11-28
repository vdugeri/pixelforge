<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_usage_records', function (Blueprint $table): void {
            $table->id();
            $table->date('usage_date')->unique();
            $table->unsignedInteger('generations')->default(0);
            $table->unsignedBigInteger('input_text_tokens')->default(0);
            $table->unsignedBigInteger('input_image_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('reasoning_tokens')->default(0);
            $table->string('provider_cost_usd', 24);
            $table->bigInteger('provider_cost_nano_usd');
            $table->jsonb('raw');
            $table->timestampTz('synced_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_usage_records');
    }
};
