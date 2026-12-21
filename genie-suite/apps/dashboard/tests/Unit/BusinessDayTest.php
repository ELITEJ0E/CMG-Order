<?php

use App\Services\Dashboard\BusinessDay;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

test('today is the business date in Kuala Lumpur, not the UTC date', function () {
    // 07:30 on 15 May in Kuala Lumpur.
    Carbon::setTestNow(Carbon::parse('2026-05-14 23:30:00', 'UTC'));

    expect(BusinessDay::today()->toDateString())->toBe('2026-05-15')
        ->and(BusinessDay::today()->format('H:i:s'))->toBe('00:00:00');
});
