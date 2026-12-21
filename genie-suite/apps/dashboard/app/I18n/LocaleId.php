<?php

namespace App\I18n;

use RuntimeException;

/**
 * The locale registry. lang/locales.json is the only list.
 * The active locale is never cached here.
 */
final class LocaleId
{
    public const COOKIE = 'locale';

    /** @var array<string, self>|null */
    private static ?array $registry = null;

    private function __construct(
        public readonly string $value,
        public readonly string $htmlLang,
        public readonly string $label,
    ) {}

    public static function tryParse(mixed $raw): ?self
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return self::registry()[$raw] ?? null;
    }

    public static function fromCookie(mixed $raw): self
    {
        return self::tryParse($raw) ?? self::registry()['en'];
    }

    public static function htmlLang(string $appLocale): string
    {
        return self::registry()[$appLocale]->htmlLang ?? 'en';
    }

    /** @return list<self> */
    public static function all(): array
    {
        return array_values(self::registry());
    }

    /** @return array<string, self> */
    private static function registry(): array
    {
        if (self::$registry !== null) {
            return self::$registry;
        }

        $decoded = json_decode((string) file_get_contents(lang_path('locales.json')), true);

        if (! is_array($decoded)) {
            throw new RuntimeException('lang/locales.json must be a list.');
        }

        $map = [];

        foreach ($decoded as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('lang/locales.json has a row that is not an object.');
            }

            $id = $row['id'] ?? null;
            $htmlLang = $row['htmlLang'] ?? null;
            $label = $row['label'] ?? null;

            if (! is_string($id) || $id === '' || ! is_string($htmlLang) || $htmlLang === '' || ! is_string($label) || $label === '') {
                throw new RuntimeException('lang/locales.json has a row missing id, htmlLang, or label.');
            }

            $map[$id] = new self($id, $htmlLang, $label);
        }

        if (! isset($map['en'])) {
            throw new RuntimeException('lang/locales.json must include en.');
        }

        return self::$registry = $map;
    }
}
