<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Prunable;

test('every prunable model is pruned on the schedule', function () {
    $prunable = collect(glob(app_path('Models/*.php')))
        ->map(fn (string $path) => 'App\\Models\\'.basename($path, '.php'))
        ->filter(fn (string $class) => array_intersect([Prunable::class, MassPrunable::class], class_uses_recursive($class)) !== [])
        ->values();

    $pruned = collect(app(Schedule::class)->events())
        ->map(fn (Event $event) => (string) $event->command)
        ->filter(fn (string $command) => str_contains($command, 'model:prune'))
        ->implode(' ');

    expect($prunable)->not->toBeEmpty()
        ->and($prunable->reject(fn (string $class) => str_contains($pruned, $class))->all())->toBe([]);
});
