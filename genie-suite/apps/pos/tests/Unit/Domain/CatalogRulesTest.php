<?php

declare(strict_types=1);

use App\Domain\Menu\Channel;
use App\Domain\Menu\Daypart;
use App\Domain\Order\DiscountSchedule;
use App\Domain\Table\FloorBoard;
use App\Domain\Table\TableShape;

/*
 * The catalogue's own rules: when an item is sold, which days a discount is offered on, and where a table fits on the
 * floor plan's board.
 */

it('sells a daypart\'s item from its start until before its end, past midnight when it ends earlier', function (string $starts, string $ends, string $at, bool $sold) {
    expect((new Daypart('Daypart', $starts, $ends))->includes(new DateTimeImmutable("2026-12-10 {$at}")))->toBe($sold);
})->with([
    'breakfast at 07:00' => ['07:00', '11:00', '07:00', true],
    'breakfast at 10:59' => ['07:00', '11:00', '10:59', true],
    'breakfast at 11:00' => ['07:00', '11:00', '11:00', false],
    'breakfast at 06:59' => ['07:00', '11:00', '06:59', false],
    'supper at 23:30' => ['22:00', '02:00', '23:30', true],
    'supper at 01:59' => ['22:00', '02:00', '01:59', true],
    'supper at 02:00' => ['22:00', '02:00', '02:00', false],
    'supper at 12:00' => ['22:00', '02:00', '12:00', false],
]);

it('refuses a daypart that is not from one HH:MM time to another', function (string $starts, string $ends) {
    expect(fn () => new Daypart('Daypart', $starts, $ends))->toThrow(InvalidArgumentException::class);
})->with([
    'the same time' => ['07:00', '07:00'],
    '24:00' => ['22:00', '24:00'],
    'no leading zero' => ['7:00', '11:00'],
    'seconds' => ['07:00:00', '11:00'],
]);

it('offers a discount on its days of the week, or every day', function () {
    $tuesdays = new DiscountSchedule([2]);

    expect($tuesdays->isOfferedOn(new DateTimeImmutable('2026-12-08')))->toBeTrue()
        ->and($tuesdays->isOfferedOn(new DateTimeImmutable('2026-12-09')))->toBeFalse()
        ->and((new DiscountSchedule)->isEveryDay())->toBeTrue()
        ->and((new DiscountSchedule([7, 1, 2, 3, 4, 5, 6]))->isEveryDay())->toBeTrue()
        ->and((new DiscountSchedule([7, 6, 6]))->days)->toBe([6, 7])
        ->and(fn () => new DiscountSchedule([0]))->toThrow(InvalidArgumentException::class);
});

it('shapes a table for its seats, and sizes each shape as the prototype does', function () {
    expect(TableShape::forSeats(2))->toBe(TableShape::Square)
        ->and(TableShape::forSeats(3))->toBe(TableShape::Circle)
        ->and(TableShape::forSeats(4))->toBe(TableShape::Circle)
        ->and(TableShape::forSeats(6))->toBe(TableShape::Long)
        ->and(TableShape::Square->size())->toBe([104, 104])
        ->and(TableShape::Circle->size())->toBe([136, 136])
        ->and(TableShape::Long->size())->toBe([176, 104])
        ->and(TableShape::Long->size(90))->toBe([104, 176]);
});

it('fits a table on the 24 px grid and wholly on the 1600 × 1100 board; only a long one turns', function (TableShape $shape, int $x, int $y, int $rotation, array $problems) {
    expect(array_keys(FloorBoard::problems($shape, $x, $y, $rotation)))->toBe($problems);
})->with([
    'T1' => [TableShape::Square, 48, 48, 0, []],
    'the far corner' => [TableShape::Square, 1488, 984, 0, []],
    'past the right' => [TableShape::Square, 1512, 48, 0, ['x']],
    'past the bottom' => [TableShape::Circle, 48, 984, 0, ['y']],
    'off the grid' => [TableShape::Circle, 50, 47, 0, ['x', 'y']],
    'left of the board' => [TableShape::Square, -24, 0, 0, ['x']],
    'a long table stood up' => [TableShape::Long, 1488, 912, 90, []],
    'a long table stood up too low' => [TableShape::Long, 1488, 936, 90, ['y']],
    'a square turned' => [TableShape::Square, 48, 48, 90, ['rotation']],
    'a long table at 45' => [TableShape::Long, 48, 48, 45, ['rotation']],
]);

it('names the four channels an outlet sells on', function () {
    expect(Channel::values())->toBe(['pos', 'kiosk', 'mini_program', 'mobile_app']);
});
