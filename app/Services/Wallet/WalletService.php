<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientFundsException;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * The only place a balance moves.
 *
 * Two guarantees live here: every change writes a ledger row in the same
 * transaction as the balance update, and a (wallet, type, reference) triple can
 * only ever be recorded once, so replaying a payment webhook cannot pay a
 * driver twice.
 */
final class WalletService
{
    public function walletFor(User $user): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['balance_minor' => 0, 'currency' => (string) config('ride.currency')],
        );
    }

    public function credit(
        User $user,
        int $amountMinor,
        string $referenceType,
        int $referenceId,
        string $description,
    ): WalletTransaction {
        return $this->record($user, WalletTransactionType::Credit, $amountMinor, $referenceType, $referenceId, $description);
    }

    public function debit(
        User $user,
        int $amountMinor,
        string $referenceType,
        int $referenceId,
        string $description,
    ): WalletTransaction {
        return $this->record($user, WalletTransactionType::Debit, $amountMinor, $referenceType, $referenceId, $description);
    }

    private function record(
        User $user,
        WalletTransactionType $type,
        int $amountMinor,
        string $referenceType,
        int $referenceId,
        string $description,
    ): WalletTransaction {
        if ($amountMinor <= 0) {
            throw new \InvalidArgumentException('Wallet movements must be positive amounts.');
        }

        $walletId = $this->walletFor($user)->id;

        return DB::transaction(function () use ($walletId, $type, $amountMinor, $referenceType, $referenceId, $description): WalletTransaction {
            /** @var Wallet $wallet */
            $wallet = Wallet::query()->whereKey($walletId)->lockForUpdate()->firstOrFail();

            $existing = WalletTransaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('type', $type->value)
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->first();

            if ($existing instanceof WalletTransaction) {
                return $existing;
            }

            $delta = $type === WalletTransactionType::Credit ? $amountMinor : -$amountMinor;
            $newBalance = $wallet->balance_minor + $delta;

            if ($newBalance < 0) {
                throw InsufficientFundsException::forAmount($amountMinor, $wallet->balance_minor);
            }

            $wallet->forceFill(['balance_minor' => $newBalance])->save();

            return WalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'type' => $type,
                'amount_minor' => $amountMinor,
                'balance_after_minor' => $newBalance,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
            ]);
        });
    }
}
