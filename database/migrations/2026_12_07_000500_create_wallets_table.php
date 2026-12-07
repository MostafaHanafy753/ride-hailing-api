<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('balance_minor')->default(0);
            $table->char('currency', 3);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedBigInteger('amount_minor');
            $table->bigInteger('balance_after_minor');
            $table->string('reference_type', 64);
            $table->unsignedBigInteger('reference_id');
            $table->string('description', 191);
            $table->timestamps();

            // The ledger is the idempotency guarantee: one credit per reference.
            $table->unique(['wallet_id', 'type', 'reference_type', 'reference_id'], 'wallet_transactions_reference_unique');
            $table->index(['wallet_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
    }
};
