<?php

declare(strict_types=1);

use App\Support\Coordinates;

it('measures distance along a meridian to the meter', function () {
    $origin = new Coordinates(30.0444, 31.2357);
    $oneKilometreNorth = new Coordinates(30.0444 + (1000 / 111320), 31.2357);

    // One degree of latitude is a fixed distance, so this is 1 km to within the
    // 0.5% accuracy of the spherical model.
    expect($origin->distanceInMetersTo($oneKilometreNorth))->toBeGreaterThan(995.0)->toBeLessThan(1005.0);
});

it('is symmetric', function () {
    $a = new Coordinates(30.0444, 31.2357);
    $b = new Coordinates(30.0626, 31.2497);

    expect($a->distanceInMetersTo($b))->toEqualWithDelta($b->distanceInMetersTo($a), 0.001);
});

it('returns zero for the same point', function () {
    $point = new Coordinates(30.0444, 31.2357);

    expect($point->distanceInMetersTo($point))->toBe(0.0);
});

it('builds a bounding box that contains the radius in both axes', function () {
    $box = (new Coordinates(30.0444, 31.2357))->boundingBox(5000);
    $northEdge = new Coordinates($box['max_lat'], 31.2357);
    $eastEdge = new Coordinates(30.0444, $box['max_lng']);

    expect($box['max_lat'])->toBeGreaterThan($box['min_lat'])
        ->and($box['max_lng'])->toBeGreaterThan($box['min_lng'])
        ->and($northEdge->distanceInMetersTo(new Coordinates(30.0444, 31.2357)))->toBeGreaterThanOrEqual(4990.0)
        ->and($eastEdge->distanceInMetersTo(new Coordinates(30.0444, 31.2357)))->toBeGreaterThanOrEqual(4990.0);
});
