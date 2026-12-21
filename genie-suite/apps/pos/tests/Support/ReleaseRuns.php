<?php

namespace Tests\Support;

use App\Models\Category;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Table;
use App\Tenancy\CurrentTenant;

final class ReleaseRuns
{
    public static function root(): string
    {
        return dirname(__DIR__, 2).'/resources/contracts/terminal/releases';
    }

    /** @return list<string> */
    public static function versions(): array
    {
        $folders = glob(self::root().'/*', GLOB_ONLYDIR) ?: [];
        sort($folders, SORT_NATURAL);

        return array_map('basename', $folders);
    }

    /** @return array<string, mixed> */
    public static function manifest(string $version): array
    {
        return self::read(self::root()."/$version/manifest.json");
    }

    /** @return list<array{file: string, description: string, commands: list<array<string, mixed>>, flags: list<string>}> */
    public static function runs(string $version): array
    {
        $runs = [];
        foreach (self::manifest($version)['runs'] as $file) {
            $run = self::read(self::root()."/$version/$file");
            $runs[] = ['file' => $file, 'description' => $run['description'], 'commands' => $run['commands'], 'flags' => $run['flags'] ?? []];
        }

        return $runs;
    }

    /** @param  array<string, string>  $ids */
    public static function resolve(mixed $value, array $ids): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($entry) => self::resolve($entry, $ids), $value);
        }
        if (is_string($value) && str_starts_with($value, '{{') && str_ends_with($value, '}}')) {
            return $ids[$value] ?? throw new \RuntimeException("No id for the placeholder $value");
        }

        return $value;
    }

    /**
     * @param  list<array{file: string, commands: list<array<string, mixed>>}>  $runs
     * @return list<string>
     */
    public static function placeholders(array $runs): array
    {
        preg_match_all('/"(\{\{[^}"]+\}\})"/', json_encode($runs), $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * @param  list<string>  $placeholders
     * @param  array<string, string>  $fixed
     * @return array<string, string>
     */
    public static function ids(int $tenantId, array $placeholders, array $fixed): array
    {
        $ids = $fixed;

        return CurrentTenant::run($tenantId, function () use ($placeholders, $ids) {
            foreach ($placeholders as $placeholder) {
                if (isset($ids[$placeholder]) || ! preg_match('/^\{\{(item|category|group|option|discount|table):(.+)\}\}$/', $placeholder, $match)) {
                    continue;
                }
                [, $kind, $key] = $match;
                $id = match ($kind) {
                    'item' => Item::query()->where('code', $key)->value('id'),
                    'category' => Category::query()->where('code', $key)->value('id'),
                    'group' => ModifierGroup::query()->where('code', $key)->value('id'),
                    'option' => ModifierOption::query()->where('code', $key)->value('id'),
                    'discount' => Discount::query()->where('code', $key)->value('id'),
                    'table' => Table::query()->where('name', $key)->value('id'),
                };
                $ids[$placeholder] = $id ?? throw new \RuntimeException("The world has no $kind with the code $key");
            }

            return $ids;
        });
    }

    /** @return array<string, mixed> */
    private static function read(string $path): array
    {
        return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }
}
