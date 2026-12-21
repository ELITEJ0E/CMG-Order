<?php

declare(strict_types=1);

namespace Genie\Shared\Mini;

/**
 * Color design tokens for the mini program theme.
 *
 * Single source of truth shared across:
 *   - portal : edits these tokens (draft -> publish)
 *   - api    : serves the published tokens to the mini program
 *   - mini   : renders them as CSS variables
 *
 * Each token maps to a CSS custom property used by the mini layout, so the same
 * layout re-themes per business. Keys are stable identifiers; do not rename
 * without migrating stored configs.
 */
final class MiniThemeTokens
{
    /**
     * token key => [label, default hex, css variable]
     *
     * @var array<string, array{label: string, default: string, css: string}>
     */
    public const TOKENS = [
        'background_page' => ['label' => 'Background / Page', 'default' => '#FAFAFA', 'css' => '--c-bg-page'],
        'surface_soft' => ['label' => 'Surface / Soft', 'default' => '#F0F0F0', 'css' => '--c-surface-soft'],
        'action_primary' => ['label' => 'Action / Primary', 'default' => '#121212', 'css' => '--c-action-primary'],
        'text_primary' => ['label' => 'Text / Primary', 'default' => '#171717', 'css' => '--c-text-primary'],
        'text_secondary' => ['label' => 'Text / Secondary', 'default' => '#626262', 'css' => '--c-text-secondary'],
        'surface_white' => ['label' => 'Surface / White', 'default' => '#FFFFFF', 'css' => '--c-surface-white'],
        // Highlights such as the Rewards points figure. Defaults to the Action / Primary
        // default so nothing is coloured unless the owner sets it.
        'accent' => ['label' => 'Accent / Highlight', 'default' => '#121212', 'css' => '--c-accent'],
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::TOKENS);
    }

    /**
     * Default token values (key => hex).
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return array_map(static fn (array $t) => $t['default'], self::TOKENS);
    }

    /**
     * Merge stored values over the defaults, keeping only known token keys and
     * valid hex values. Safe to feed arbitrary stored data.
     *
     * @param  array<string, mixed>|null  $values
     * @return array<string, string>
     */
    public static function resolve(?array $values): array
    {
        $resolved = self::defaults();

        foreach (self::keys() as $key) {
            $candidate = $values[$key] ?? null;
            if (is_string($candidate) && self::isValidHex($candidate)) {
                $resolved[$key] = strtoupper($candidate);
            }
        }

        return $resolved;
    }

    /**
     * Map resolved token values to their CSS variables (css var => hex).
     *
     * @param  array<string, string>  $resolved
     * @return array<string, string>
     */
    public static function toCssVariables(array $resolved): array
    {
        $vars = [];
        foreach (self::TOKENS as $key => $meta) {
            $vars[$meta['css']] = $resolved[$key] ?? $meta['default'];
        }

        return $vars;
    }

    public static function isValidHex(string $value): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $value);
    }

    /**
     * True when a hex colour is light (relative luminance > 0.5), i.e. it needs
     * dark text on top of it rather than white. Invalid input counts as dark.
     */
    public static function isLight(string $hex): bool
    {
        if (! preg_match('/^#?([0-9a-fA-F]{6})$/', trim($hex), $m)) {
            return false;
        }

        $channel = static function (int $v): float {
            $c = $v / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };
        [$r, $g, $b] = array_map('hexdec', str_split($m[1], 2));
        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);

        return $luminance > 0.5;
    }
}
