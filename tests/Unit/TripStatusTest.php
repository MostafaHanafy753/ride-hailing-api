<?php

declare(strict_types=1);

use App\Enums\TripStatus;

it('allows only the edges of the lifecycle', function (TripStatus $from, TripStatus $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'requested to accepted' => [TripStatus::Requested, TripStatus::Accepted, true],
    'requested to cancelled' => [TripStatus::Requested, TripStatus::Cancelled, true],
    'requested to completed' => [TripStatus::Requested, TripStatus::Completed, false],
    'requested to started' => [TripStatus::Requested, TripStatus::Started, false],
    'accepted to started' => [TripStatus::Accepted, TripStatus::Started, true],
    'accepted to completed' => [TripStatus::Accepted, TripStatus::Completed, false],
    'started to completed' => [TripStatus::Started, TripStatus::Completed, true],
    'completed to cancelled' => [TripStatus::Completed, TripStatus::Cancelled, false],
    'cancelled to accepted' => [TripStatus::Cancelled, TripStatus::Accepted, false],
]);

it('treats completed and cancelled as final', function () {
    expect(TripStatus::Completed->allowedTransitions())->toBeEmpty()
        ->and(TripStatus::Cancelled->allowedTransitions())->toBeEmpty();
});

it('knows which statuses are still open', function () {
    expect(TripStatus::Requested->isOpen())->toBeTrue()
        ->and(TripStatus::Accepted->isOpen())->toBeTrue()
        ->and(TripStatus::Started->isOpen())->toBeTrue()
        ->and(TripStatus::Completed->isOpen())->toBeFalse()
        ->and(TripStatus::Cancelled->isOpen())->toBeFalse();
});
