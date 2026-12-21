<?php

use App\Segments\InvalidRules;
use App\Segments\Rules;

/**
 * @param  array<string, mixed>  $condition
 * @return array{all: list<array<string, mixed>>}
 */
function oneLine(array $condition): array
{
    return ['all' => [$condition]];
}

/**
 * The errors parsing the tree gives, by path.
 *
 * @return array<string, string>
 */
function ruleErrors(mixed $tree): array
{
    try {
        Rules::parse($tree);
    } catch (InvalidRules $invalid) {
        return $invalid->errors;
    }

    return [];
}

test('a valid tree parses into lines and groups, and keeps its meaning when stored and read again', function () {
    $tree = ['all' => [
        ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['lapsing', 'at_risk', 'lapsing']],
        ['any' => [
            ['fact' => 'visits', 'operator' => 'gte', 'value' => 3],
            ['fact' => 'spend', 'operator' => 'between', 'value' => [20000, 50000], 'days' => 91],
        ]],
        ['fact' => 'birthday_month', 'operator' => 'current_month'],
        ['fact' => 'consent', 'operator' => 'granted', 'value' => 'whatsapp'],
    ]];

    $rules = Rules::parse($tree);

    expect($rules->lines)->toHaveCount(4)
        ->and($rules->conditions())->toHaveCount(5)
        ->and($rules->toArray())->toBe(['all' => [
            ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['at_risk', 'lapsing']],
            ['any' => [
                ['fact' => 'visits', 'operator' => 'gte', 'value' => 3],
                ['fact' => 'spend', 'operator' => 'between', 'value' => [20000, 50000], 'days' => 91],
            ]],
            ['fact' => 'birthday_month', 'operator' => 'current_month'],
            ['fact' => 'consent', 'operator' => 'granted', 'value' => 'whatsapp'],
        ]])
        ->and(Rules::parse(json_decode(json_encode($rules->toArray()), true))->equals($rules))->toBeTrue();
});

test('no lines is valid, and matches every Member', function () {
    expect(Rules::parse(['all' => []])->lines)->toBe([]);
});

test('rules that do not fit the catalogue are refused, each at its path', function (mixed $tree, string $path) {
    expect(ruleErrors($tree))->toHaveKey($path);
})->with([
    'not rules at all' => ['all', 'all'],
    'no list of lines' => [['all' => ['fact' => 'visits']], 'all'],
    'an unknown fact' => [oneLine(['fact' => 'favourite_dish', 'operator' => 'in', 'value' => ['x']]), 'all.0.fact'],
    'an operator the fact does not take' => [oneLine(['fact' => 'lifecycle_stage', 'operator' => 'gte', 'value' => 1]), 'all.0.operator'],
    'an unknown operator' => [oneLine(['fact' => 'visits', 'operator' => 'like', 'value' => 1]), 'all.0.operator'],
    'a negative number' => [oneLine(['fact' => 'visits', 'operator' => 'gte', 'value' => -1]), 'all.0.value'],
    'a fraction' => [oneLine(['fact' => 'visits', 'operator' => 'gte', 'value' => 1.5]), 'all.0.value'],
    'a number as text' => [oneLine(['fact' => 'visits', 'operator' => 'gte', 'value' => '3']), 'all.0.value'],
    'a share over 100%' => [oneLine(['fact' => 'top_outlet_share', 'operator' => 'gte', 'value' => 101]), 'all.0.value'],
    'a range the wrong way round' => [oneLine(['fact' => 'visits', 'operator' => 'between', 'value' => [5, 2]]), 'all.0.value'],
    'a range of one number' => [oneLine(['fact' => 'visits', 'operator' => 'between', 'value' => [5]]), 'all.0.value'],
    'no values' => [oneLine(['fact' => 'favourite_outlet', 'operator' => 'in', 'value' => []]), 'all.0.value'],
    'an unknown stage' => [oneLine(['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['new']]), 'all.0.value'],
    'month 13' => [oneLine(['fact' => 'birthday_month', 'operator' => 'in', 'value' => [13]]), 'all.0.value'],
    'v1.1\'s Evening, not a Day Part' => [oneLine(['fact' => 'main_day_part', 'operator' => 'in', 'value' => ['evening']]), 'all.0.value'],
    'an unknown Visit Cadence' => [oneLine(['fact' => 'visit_cadence', 'operator' => 'in', 'value' => ['daily']]), 'all.0.value'],
    'a Visit Cadence compared as a number' => [oneLine(['fact' => 'visit_cadence', 'operator' => 'gte', 'value' => 7]), 'all.0.operator'],
    'none of nothing' => [oneLine(['fact' => 'main_day_part', 'operator' => 'not_in', 'value' => []]), 'all.0.value'],
    'none of, on a fact that offers only any of' => [oneLine(['fact' => 'main_channel', 'operator' => 'not_in', 'value' => ['pos']]), 'all.0.operator'],
    'none of an unknown stage' => [oneLine(['fact' => 'lifecycle_stage', 'operator' => 'not_in', 'value' => ['new']]), 'all.0.value'],
    'an unknown channel' => [oneLine(['fact' => 'consent', 'operator' => 'granted', 'value' => 'fax']), 'all.0.value'],
    'a value where none is taken' => [oneLine(['fact' => 'last_visit', 'operator' => 'never', 'value' => 3]), 'all.0.value'],
    'a yes-or-no fact with a value' => [oneLine(['fact' => 'profile_complete', 'operator' => 'yes', 'value' => true]), 'all.0.value'],
    'consent\'s operator on a yes-or-no fact' => [oneLine(['fact' => 'profile_complete', 'operator' => 'granted', 'value' => 'sms']), 'all.0.operator'],
    'a window of 0 days' => [oneLine(['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 0]), 'all.0.days'],
    'a window over 730 days' => [oneLine(['fact' => 'visits', 'operator' => 'gte', 'value' => 1, 'days' => 731]), 'all.0.days'],
    'points expiring over 365 days ahead' => [oneLine(['fact' => 'points_expiring', 'operator' => 'gte', 'value' => 1, 'days' => 366]), 'all.0.days'],
    'no window where one is needed' => [oneLine(['fact' => 'last_visit', 'operator' => 'within']), 'all.0.days'],
    'a window where none is taken' => [oneLine(['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => ['active'], 'days' => 28]), 'all.0.days'],
    'an empty group' => [['all' => [['any' => []]]], 'all.0'],
    'a group inside a group' => [['all' => [['any' => [['any' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 1]]]]]]], 'all.0.any.0'],
    'a bad condition in a group' => [['all' => [['any' => [['fact' => 'visits', 'operator' => 'gte', 'value' => 1], ['fact' => 'visits', 'operator' => 'gte']]]]], 'all.0.any.1.value'],
    'too many lines' => [['all' => array_fill(0, Rules::MAX_LINES + 1, ['fact' => 'visits', 'operator' => 'gte', 'value' => 1])], 'all'],
]);

test('every wrong line is reported, not only the first', function () {
    expect(ruleErrors(['all' => [
        ['fact' => 'visits', 'operator' => 'gte'],
        ['fact' => 'joined', 'operator' => 'within', 'days' => 28],
        ['fact' => 'lifecycle_stage', 'operator' => 'in', 'value' => []],
    ]]))->toHaveKeys(['all.0.value', 'all.2.value'])->not->toHaveKey('all.1.days');
});
