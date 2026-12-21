<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Format\Reader;
use Illuminate\Support\Carbon;

afterEach(fn () => Carbon::setTestNow());

it('generates a Demo Tenant that verify accepts', function (): void {
    $out = tempPath();

    $this->artisan('generate', ['--seed' => 42, '--anchor' => '2026-11-30', '--days' => 3, '--out' => $out])
        ->expectsOutputToContain('Demo Tenant written to')
        ->expectsOutputToContain('Customers')
        ->expectsOutputToContain('% of completed)')
        ->assertExitCode(0);

    $manifest = Reader::open($out)->manifest();
    expect($manifest->archetypeName())->toBe('kopitiam')
        ->and($manifest->restaurantType())->toBe('kopitiam')
        ->and($manifest->randomSeed())->toBe(42)
        ->and($manifest->periodFrom())->toBe('2026-11-28')
        ->and($manifest->periodTo())->toBe('2026-11-30');

    $this->artisan('verify', ['dir' => $out])
        ->expectsOutputToContain('400 customers')
        ->expectsOutputToContain('is valid')
        ->assertExitCode(0);
});

it('resolves --anchor=yesterday in the Archetype\'s time zone', function (): void {
    // 2025-06-30 20:00 UTC is already 1 July in Kuala Lumpur (UTC+8), so yesterday there is 30 June (in UTC, 29 June).
    Carbon::setTestNow(Carbon::parse('2025-06-30 20:00:00', 'UTC'));
    $out = tempPath();

    $this->artisan('generate', ['--anchor' => 'yesterday', '--days' => 1, '--out' => $out])->assertExitCode(0);

    expect(Reader::open($out)->manifest()->anchorDate())->toBe('2025-06-30');
});

it('resolves --anchor=today in the Archetype\'s time zone', function (): void {
    // 2025-06-30 20:00 UTC is already 1 July in Kuala Lumpur, so the period ends on 1 July there.
    Carbon::setTestNow(Carbon::parse('2025-06-30 20:00:00', 'UTC'));
    $out = tempPath();

    $this->artisan('generate', ['--anchor' => 'today', '--days' => 1, '--out' => $out])->assertExitCode(0);

    expect(Reader::open($out)->manifest()->anchorDate())->toBe('2025-07-01');
});

it('takes an Archetype by path', function (): void {
    $out = tempPath();
    $archetype = dirname(__DIR__, 2).'/core/resources/archetypes/kopitiam.yaml';

    $this->artisan('generate', ['--archetype' => $archetype, '--anchor' => '2026-11-30', '--days' => 1, '--out' => $out])->assertExitCode(0);

    expect(Reader::open($out)->manifest()->archetypeName())->toBe('kopitiam');
});

it('refuses a directory that is not empty, unless forced', function (): void {
    $out = tempPath();
    mkdir($out);
    file_put_contents("{$out}/notes.txt", 'keep me');
    $arguments = ['--anchor' => '2026-11-30', '--days' => 1, '--out' => $out];

    $this->artisan('generate', $arguments)
        ->expectsOutputToContain('is not empty')
        ->assertExitCode(1);
    expect(file_exists("{$out}/manifest.json"))->toBeFalse();

    $this->artisan('generate', [...$arguments, '--force' => true])->assertExitCode(0);
    expect(file_exists("{$out}/manifest.json"))->toBeTrue();
});

it('refuses a period that starts on or before 2024-12-31, when customers are still joining', function (): void {
    $out = tempPath();

    $this->artisan('generate', ['--anchor' => '2025-01-01', '--days' => 2, '--out' => $out])
        ->expectsOutputToContain('The period starts on 2024-12-31, but customers join up to 2024-12-31: start it on 2025-01-01 or later')
        ->assertExitCode(1);
    expect(file_exists("{$out}/manifest.json"))->toBeFalse();
});

it('rejects bad input with a clear message', function (array $arguments, string $message): void {
    $this->artisan('generate', [...$arguments, '--out' => tempPath()])
        ->expectsOutputToContain($message)
        ->assertExitCode(1);
})->with([
    'an unknown Archetype' => [['--archetype' => 'no-such-place'], "Unknown Archetype 'no-such-place'"],
    'a malformed anchor' => [['--anchor' => '30/11/2026'], 'The anchor date must be a date YYYY-MM-DD'],
    'zero days' => [['--anchor' => '2026-11-30', '--days' => 0], 'days must be at least 1'],
    'a seed that is not a number' => [['--anchor' => '2026-11-30', '--seed' => 'abc'], '--seed must be a whole number'],
]);
