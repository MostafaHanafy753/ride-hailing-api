<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users');
            $table->foreignId('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('zone_id')->constrained();
            $table->string('status', 16)->default('requested')->index();

            $table->decimal('pickup_latitude', 10, 7);
            $table->decimal('pickup_longitude', 10, 7);
            $table->decimal('dropoff_latitude', 10, 7);
            $table->decimal('dropoff_longitude', 10, 7);

            $table->unsignedInteger('distance_meters');
            $table->unsignedInteger('estimated_duration_minutes');

            // Quoted at request time, frozen at completion. Minor units only.
            $table->unsignedInteger('quoted_fare_minor');
            $table->unsignedInteger('fare_minor')->nullable();
            $table->unsignedInteger('commission_minor')->nullable();
            $table->unsignedInteger('driver_earnings_minor')->nullable();
            $table->char('currency', 3);

            $table->timestamp('requested_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('cancellation_reason', 191)->nullable();
            $table->timestamps();

            $table->index(['rider_id', 'status']);
            $table->index(['driver_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
