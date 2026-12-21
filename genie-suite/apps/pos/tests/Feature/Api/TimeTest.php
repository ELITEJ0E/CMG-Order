<?php

use Illuminate\Support\Carbon;

test('the time is the server\'s, in UTC to the millisecond', function () {
    $this->travelTo(Carbon::parse('2026-12-10 13:16:00.123456', 'Asia/Kuala_Lumpur'));

    $this->getJson('/api/terminal/v1/time')
        ->assertOk()
        ->assertExactJson(['now' => '2026-12-10T05:16:00.123Z']);
});

test('the time is RFC 3339', function () {
    $now = $this->getJson('/api/terminal/v1/time')->assertOk()->json('now');

    expect($now)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/')
        ->and(DateTimeImmutable::createFromFormat(DATE_RFC3339_EXTENDED, str_replace('Z', '+00:00', $now)))->not->toBeFalse();
});
