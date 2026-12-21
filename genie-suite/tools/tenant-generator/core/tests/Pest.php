<?php

declare(strict_types=1);

use Genie\TenantGenerator\Core\Archetype\Archetype;
use Genie\TenantGenerator\Core\Format\Manifest;
use Genie\TenantGenerator\Core\Generation\GenerationRequest;
use Genie\TenantGenerator\Core\Generation\Generator;

/** A fresh empty directory, removed when the test run ends. */
function tempDir(): string
{
    static $directories = [];
    if ($directories === []) {
        register_shutdown_function(static function () use (&$directories): void {
            foreach ($directories as $directory) {
                removeDir($directory);
            }
        });
    }
    $directory = sys_get_temp_dir().'/tenant-generator-test-'.bin2hex(random_bytes(6));
    mkdir($directory);
    $directories[] = $directory;

    return $directory;
}

function removeDir(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    ) as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($directory);
}

/** Generates a Demo Tenant into a new temp directory and returns the directory. */
function generateTenant(int $seed = 42, string $anchor = '2026-11-30', int $days = 7, ?Archetype $archetype = null): string
{
    $directory = tempDir();
    (new Generator)->generate(
        new GenerationRequest($archetype ?? Archetype::named('kopitiam'), $seed, $anchor, $days),
        $directory,
    );

    return $directory;
}

/**
 * The bundled kopitiam.yaml with text replaced (one search and replace, or an array of search => replace), written
 * to a temp file; returns its path. Each search must occur exactly once.
 *
 * @param  string|array<string, string>  $search
 */
function editedArchetype(string|array $search, string $replace = ''): string
{
    $yaml = file_get_contents(dirname(__DIR__).'/resources/archetypes/kopitiam.yaml');
    foreach (is_array($search) ? $search : [$search => $replace] as $from => $to) {
        if (substr_count($yaml, $from) !== 1) {
            throw new LogicException("'{$from}' is not in kopitiam.yaml exactly once");
        }
        $yaml = str_replace($from, $to, $yaml);
    }
    $path = tempDir().'/kopitiam.yaml';
    file_put_contents($path, $yaml);

    return $path;
}

/** kopitiam.yaml with its channel mix set back to pos only: byte for byte the file before slice 7h. Returns its path. */
function posOnlyKopitiam(): string
{
    return editedArchetype('channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }', 'channel_mix: { pos: 1.0 }');
}

/**
 * kopitiam.yaml with delivery orders, and its channels by order type: three of them dining in, the till alone for
 * takeaway, the three platforms for delivery. Returns its path.
 *
 * @param  array<string, string>  $edits  more of the file to replace
 */
function deliveryKopitiam(array $edits = []): string
{
    return editedArchetype([
        'channel_mix: { pos: 0.85, mini_program: 0.10, app: 0.05 }' => 'channel_mix: { dine_in: { pos: 0.70, qr: 0.20, kiosk: 0.10 }, takeaway: { pos: 1.0 }, delivery: { grabfood: 0.50, shopeefood: 0.30, foodpanda: 0.20 } }',
        'order_type_mix: { dine_in: 0.65, takeaway: 0.35 }' => 'order_type_mix: { dine_in: 0.50, takeaway: 0.20, delivery: 0.30 }',
        ...$edits,
    ]);
}

/**
 * The edit to deliveryKopitiam() that has its deliveries paid by e-wallet only, and the rest as before.
 *
 * @return array<string, string>
 */
function ewalletDeliveries(): array
{
    $mix = '{ card: 0.45, ewallet: 0.35, cash: 0.20 }';

    return ["payment_mix: {$mix}" => "payment_mix: { dine_in: {$mix}, takeaway: {$mix}, delivery: { ewallet: 1.0 } }"];
}

/**
 * kopitiam.yaml with a list of named Outlets in place of its count. Returns its path.
 *
 * @param  list<string>  $outlets  each a YAML flow mapping
 */
function namedOutletsKopitiam(array $outlets): string
{
    return editedArchetype('outlets: 1', $outlets === [] ? 'outlets: []' : "outlets:\n".implode("\n", array_map(static fn (string $outlet): string => "    - {$outlet}", $outlets)));
}

/**
 * Three named Outlets, whose volumes must average 1.
 *
 * @return list<string>
 */
function threeOutlets(string $first = '1.2', string $second = '0.6', string $third = '1.2'): array
{
    return [
        "{ code: \"140001\", name: Suria KLCC, store_type: Premium Flagship, city: Kuala Lumpur, state: Kuala Lumpur, postcode: \"50088\", volume: {$first} }",
        "{ code: \"140002\", name: Gurney Plaza, store_type: Mall Inline, city: George Town, state: Penang, postcode: \"10250\", volume: {$second} }",
        "{ code: \"140003\", name: KLIA Terminal 1, store_type: Airport Terminal, city: Sepang, state: Selangor, postcode: \"64000\", volume: {$third} }",
    ];
}

/** @return list<array<string, mixed>> every line of a JSONL file, decoded */
function jsonl(string $path): array
{
    return array_map(
        static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        file($path, FILE_IGNORE_NEW_LINES),
    );
}

/** Rewrites one file of a Demo Tenant and, optionally, the manifest's hash for it (so only deeper checks can catch it). */
function tamper(string $directory, string $file, callable $edit, bool $rehash = false): void
{
    $path = "{$directory}/{$file}";
    file_put_contents($path, $edit(file_get_contents($path)));
    if ($rehash) {
        $manifest = json_decode(file_get_contents("{$directory}/manifest.json"), true);
        $key = array_search($file, array_column($manifest['files'], 'path', null), true);
        $name = array_keys($manifest['files'])[$key];
        $manifest['files'][$name]['sha256'] = hash_file('sha256', $path);
        file_put_contents("{$directory}/manifest.json", Manifest::fromArray($manifest)->toJson());
    }
}

/**
 * The first few places where two lists of orders differ, none when they are equal. To compare with toBe([]): on the
 * lists themselves, a failing toBe takes minutes to print its difference.
 *
 * @param  list<array<string, mixed>>  $actual
 * @param  list<array<string, mixed>>  $expected
 * @return list<int>
 */
function differingOrders(array $actual, array $expected): array
{
    $places = array_keys($actual + $expected);

    return array_slice(array_values(array_filter($places, static fn (int $i): bool => ($actual[$i] ?? null) !== ($expected[$i] ?? null))), 0, 5);
}
