<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table): void {
            $table->string('provider_key_fingerprint', 12)
                ->nullable()
                ->after('provider_rates')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table): void {
            $table->dropIndex(['provider_key_fingerprint']);
            $table->dropColumn('provider_key_fingerprint');
        });
    }
};
