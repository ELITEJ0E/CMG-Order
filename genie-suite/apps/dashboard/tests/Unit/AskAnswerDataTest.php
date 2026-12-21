<?php

use App\Data\Ask\AnswerKind;
use App\Data\Ask\AnswerStatus;
use App\Data\Ask\AskAnswerData;
use App\Data\Ask\EvidenceKind;

test('an engine answer with nothing to show is no answer', function (mixed $answer) {
    expect(AskAnswerData::parseEngine($answer))->toBeNull();
})->with([
    'none' => [null],
    'not an object' => ['card'],
    'an unknown kind' => [['kind' => 'table', 'point' => 'Sales fell.']],
    'a card without a point or text' => [['kind' => 'card', 'point' => ' ', 'text' => null, 'why' => ['A reason.']]],
]);

test('an engine card leaves out what is malformed inside it', function () {
    $answer = AskAnswerData::parseEngine([
        'kind' => 'card',
        'status' => 'Favorable',
        'point' => ' Sales fell. ',
        'why' => ['A reason.', '', 42, ' Another. '],
        'evidence' => [
            ['type' => 'outlet', 'name' => 'Nilai'],
            ['type' => 'channel', 'name' => 'GrabFood'],
            ['type' => 'product', 'name' => ''],
            'Imago KK',
            ['type' => 'product', 'name' => 'Classic Beef Burger', 'value' => 'RM 7,956.14'],
        ],
        'follow_up' => ['question' => 'By outlet or by item?', 'options' => ['By outlet']],
    ]);

    expect($answer->kind)->toBe(AnswerKind::Card)
        ->and($answer->status)->toBeNull()
        ->and($answer->point)->toBe('Sales fell.')
        ->and($answer->why)->toBe(['A reason.', 'Another.'])
        ->and(array_map(fn ($evidence) => [$evidence->kind, $evidence->name, $evidence->value], $answer->evidence))->toBe([
            [EvidenceKind::Outlet, 'Nilai', null],
            [EvidenceKind::Item, 'Classic Beef Burger', 'RM 7,956.14'],
        ])
        ->and($answer->followUp)->toBeNull()
        ->and($answer->plainText())->toBe("Sales fell.\n\n- A reason.\n- Another.");
});

test('a quick answer reads as its text', function () {
    $answer = AskAnswerData::parseEngine(['kind' => 'quick', 'text' => 'RM 71,035.46 this week.', 'status' => 'Normal']);

    expect($answer->status)->toBe(AnswerStatus::Normal)
        ->and($answer->plainText())->toBe('RM 71,035.46 this week.');
});
