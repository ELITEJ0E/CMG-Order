<?php

use App\Customer\Members\MalaysianPhone;

test('phones normalise as ADR-013 and dbt\'s normalize_malaysian_phone do', function (string $input, ?string $expected) {
    expect(MalaysianPhone::normalize($input))->toBe($expected);
})->with([
    ['012-345 6789', '60123456789'],
    ['+60 12-345 6789', '60123456789'],
    ['60123456789', '60123456789'],
    ['(011) 2345 6789', '601123456789'],
    ['03-1234 5678', '60312345678'],
    ['123456789', '123456789'],
    ['+65 9123 4567', '6591234567'],
    ['', null],
    ['n/a', null],
]);

test('only a Malaysian mobile is a Member\'s phone', function (string $input, ?string $expected) {
    expect(MalaysianPhone::mobile($input))->toBe($expected);
})->with([
    ['012-345 6789', '60123456789'],
    ['011-2345 6789', '601123456789'],
    ['+6019 876 5432', '60198765432'],
    ['03-1234 5678', null],
    ['012-345 678', null],
    ['0112-345 67890', null],
    ['+65 9123 4567', null],
    ['', null],
]);

test('a stored phone is shown in E.164', function () {
    expect(MalaysianPhone::e164('60123456789'))->toBe('+60123456789');
});
