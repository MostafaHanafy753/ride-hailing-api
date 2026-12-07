<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('center_latitude', 10, 7);
            $table->decimal('center_longitude', 10, 7);
            $table->unsignedInteger('radius_meters');
            $table->unsignedInteger('base_fare_minor');
            $table->unsignedInteger('per_kilometer_minor');
            $table->unsignedInteger('per_minute_minor');
            // 10000 = 1.00x. Basis points keep surge multipliers exact.
            $table->unsignedInteger('multiplier_bp')->default(10000);
            $table->char('currency', 3)->default('USD');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zones');
    }
};
