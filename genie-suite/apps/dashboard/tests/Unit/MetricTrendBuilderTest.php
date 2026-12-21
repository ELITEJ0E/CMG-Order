<?php

use App\Services\Dashboard\MetricTrendBuilder;

test('buildCurrencyTrend carries the previous value and a currency contextKind', function () {
    $trend = MetricTrendBuilder::buildCurrencyTrend(2179800);

    expect($trend['previousValue'])->toBe(2179800.0)
        ->and($trend['contextKind'])->toBe('currency');
});

test('buildPercentagePointTrend carries the previous value and a percentage-point contextKind', function () {
    $trend = MetricTrendBuilder::buildPercentagePointTrend(62.8);

    expect($trend['previousValue'])->toBe(62.8)
        ->and($trend['contextKind'])->toBe('percentage-point');
});

test('buildCountTrend carries the previous value and a count contextKind', function () {
    $trend = MetricTrendBuilder::buildCountTrend(42.0);

    expect($trend['previousValue'])->toBe(42.0)
        ->and($trend['contextKind'])->toBe('count');
});

test('buildPointsTrend carries the previous value and a points contextKind', function () {
    $trend = MetricTrendBuilder::buildPointsTrend(150.0);

    expect($trend['previousValue'])->toBe(150.0)
        ->and($trend['contextKind'])->toBe('points');
});

test('empty carries a null previous value', function () {
    $trend = MetricTrendBuilder::empty();

    expect($trend['previousValue'])->toBeNull()
        ->and($trend['contextKind'])->toBe('none');
});
