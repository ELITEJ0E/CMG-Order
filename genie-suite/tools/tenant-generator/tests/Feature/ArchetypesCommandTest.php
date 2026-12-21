<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;

it('shows every bundled Archetype side by side', function (): void {
    expect(Archetype::available())->toBe(['bubble-tea', 'cafe', 'family-restaurant', 'hungry-house', 'kopitiam', 'kopitiam-chain', 'mamak']);

    $command = $this->artisan('archetypes');
    foreach (Archetype::available() as $name) {
        $command->expectsOutputToContain($name);
    }

    $command
        ->expectsOutputToContain('Restaurant type')
        ->expectsOutputToContain('family_restaurant')
        ->expectsOutputToContain('Kopi Lane')
        ->expectsOutputToContain('MYR 180,000')
        ->expectsOutputToContain('MYR 42.00')
        ->expectsOutputToContain('08:00–22:00')
        ->expectsOutputToContain('Sat, Sun')
        ->expectsOutputToContain('Customers')
        ->expectsOutputToContain('400 · 30% of orders')
        ->expectsOutputToContain('1,500 · 35% of orders')
        ->assertExitCode(0);
});

it('shows hungry-house\'s delivery, channels and payments over all orders, and its customers\' share of all orders, not only of those off the platforms', function (): void {
    $this->artisan('archetypes')
        ->expectsOutputToContain('dine-in 53 · delivery 34 · takeaway 13')
        ->expectsOutputToContain('pos 42.2 · shopeefood 13.9 · grabfood 12.9')
        ->expectsOutputToContain('ewallet 60.7 · card 26.3 · cash 13.1')
        ->expectsOutputToContain('40,000 · 19.8% of orders')
        ->assertExitCode(0);
});

it('shows the mamak\'s around-the-clock hours and its after-midnight peak as clock times', function (): void {
    $this->artisan('archetypes')
        ->expectsOutputToContain('06:00–06:00')
        ->expectsOutputToContain('07:30 13:00 20:30 00:30')
        ->assertExitCode(0);
});
