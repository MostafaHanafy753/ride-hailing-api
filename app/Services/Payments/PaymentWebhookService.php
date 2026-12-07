<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\TripStatus;
use App\Exceptions\TripNotFoundException;
use App\Models\PaymentEvent;
use App\Models\Trip;
use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies a payment provider webhook exactly once.
 *
 * Providers retry, sometimes concurrently, sometimes days later. Idempotency is
 * therefore enforced twice: a unique (provider, event_id) row stops a duplicate
 * event being processed at all, and the wallet ledger's unique reference stops
 * a second credit even if an event slips past that check.
 */
final class PaymentWebhookService
{
    public function __construct(private readonly WalletService $wallets) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $provider, array $payload): PaymentEvent
    {
        $eventId = (string) ($payload['id'] ?? '');
        $type = (string) ($payload['type'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        try {
            return DB::transaction(function () use ($provider, $payload, $eventId, $type, $data): PaymentEvent {
                $trip = $this->lockTrip($data);

                $event = PaymentEvent::query()->create([
                    'provider' => $provider,
                    'event_id' => $eventId,
                    'type' => $type,
                    'status' => (string) ($data['status'] ?? 'unknown'),
                    'trip_id' => isset($data['trip_id']) ? (int) $data['trip_id'] : null,
                    'amount_minor' => isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
                    'currency' => isset($data['currency']) ? (string) $data['currency'] : null,
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                if ($type === 'payment.succeeded') {
                    $this->applySuccessfulPayment($event, $trip);
                }

                return $event;
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent delivery of the same event won the race. Returning
            // the stored event keeps the endpoint idempotent for the provider.
            Log::info('Duplicate payment webhook ignored.', ['provider' => $provider, 'event_id' => $eventId]);

            return PaymentEvent::query()
                ->where('provider', $provider)
                ->where('event_id', $eventId)
                ->firstOrFail();
        }
    }

    /**
     * Resolve and lock the trip the event is about before anything is written,
     * so an unknown trip is a clean 404 rather than a foreign key failure.
     *
     * @param  array<string, mixed>  $data
     */
    private function lockTrip(array $data): ?Trip
    {
        if (! isset($data['trip_id'])) {
            return null;
        }

        return Trip::query()->whereKey((int) $data['trip_id'])->lockForUpdate()->first()
            ?? throw TripNotFoundException::withId((int) $data['trip_id']);
    }

    private function applySuccessfulPayment(PaymentEvent $event, ?Trip $trip): void
    {
        if (! $trip instanceof Trip) {
            throw TripNotFoundException::withId('(none)');
        }

        if ($trip->isPaid()) {
            return;
        }

        $trip->forceFill(['paid_at' => now()])->save();

        if ($trip->status !== TripStatus::Completed || $trip->driver_id === null) {
            // A payment can land before the trip finishes; the payout waits.
            return;
        }

        $driver = User::query()->find($trip->driver_id);
        $earnings = (int) ($trip->driver_earnings_minor ?? 0);

        if ($driver instanceof User && $earnings > 0) {
            $this->wallets->credit(
                $driver,
                $earnings,
                'trip',
                $trip->id,
                sprintf('Earnings for trip #%d', $trip->id),
            );
        }
    }
}
