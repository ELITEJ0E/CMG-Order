<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;

// The manifest records every file's hash, so it pins the whole Demo Tenant. When a change to generation is
// intended, regenerate the snapshots (README.md says how) and review the diff.
it('generates kopitiam, seed 42, anchor 2026-11-30, 7 days, exactly as the committed snapshot', function (): void {
    $directory = generateTenant(42, '2026-11-30', 7);

    expect(file_get_contents("{$directory}/manifest.json"))
        ->toBe(file_get_contents(__DIR__.'/snapshots/kopitiam-42-2026-11-30-7.manifest.json'));
});

// hungry-house's files are extracted from raw_hh_eios (data-pipeline/scripts/hh_eios_archetype.py): a rerun that
// changes them changes this snapshot too.
it('generates hungry-house, seed 42, anchor 2026-11-30, 7 days, exactly as the committed snapshot', function (): void {
    $directory = generateTenant(42, '2026-11-30', 7, Archetype::named('hungry-house'));

    expect(file_get_contents("{$directory}/manifest.json"))
        ->toBe(file_get_contents(__DIR__.'/snapshots/hungry-house-42-2026-11-30-7.manifest.json'));
});

// Snapshots taken before orders had channels other than pos (slice 7h): a one-channel mix draws nothing, so each
// pos-only Archetype's files stay byte for byte what they were. kopitiam's pos-only twin is its file with the old
// mix, byte-identical to kopitiam.yaml before 7h, so its manifest is that kopitiam's snapshot. kopitiam-chain's was
// taken later, before a channel depended on the order type (slice 8c).
it('generates every pos-only Archetype exactly as before channels were drawn', function (string $name, ?string $path): void {
    $archetype = $path === null ? Archetype::named($name) : Archetype::fromFile($path);
    $directory = generateTenant(42, '2026-11-30', 7, $archetype);

    expect($archetype->channelMix())->toBe(['pos' => 1.0])
        ->and(file_get_contents("{$directory}/manifest.json"))
        ->toBe(file_get_contents(__DIR__."/snapshots/{$name}-42-2026-11-30-7.manifest.json"));
})->with([
    'bubble-tea' => ['bubble-tea', null],
    'cafe' => ['cafe', null],
    'family-restaurant' => ['family-restaurant', null],
    'kopitiam-chain' => ['kopitiam-chain', null],
    'mamak' => ['mamak', null],
    'kopitiam, pos only' => ['kopitiam-pos-only', fn (): string => posOnlyKopitiam()],
]);
