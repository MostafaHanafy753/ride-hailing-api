<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('event_id', 128);
            $table->string('type', 64);
            $table->string('status', 32);
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // A provider may deliver the same event many times. The unique key
            // is what makes the handler idempotent under concurrency.
            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
