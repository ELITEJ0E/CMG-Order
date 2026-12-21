<?php

declare(strict_types=1);

namespace Genie\Shared\Mini;

/**
 * Bottom navigation bar of the mini program.
 *
 * The five tabs and where they go are fixed (layout is managed by Genie). Owners
 * may customise each tab's LABEL and ICON from the portal (draft -> publish),
 * stored in mini config settings as:
 *   nav_tabs: { home: { label?: "Shop", icon?: "/uploads/mini/nav-icons/x.png" }, ... }
 * Missing values fall back to the defaults below.
 *
 * Single source of truth for portal (editor + guidelines), api (resolve published
 * values) and mini (render).
 */
final class MiniNavTabs
{
    /** Max label length (characters). Five tabs share ~375px, so ~10 chars at 12px fit. */
    public const LABEL_MAX = 10;

    /** Uploaded icons are resized to a square of this many px (displayed at ICON_DISPLAY). */
    public const ICON_SIZE = 96;

    /** On-screen icon size in the nav bar (CSS px). ICON_SIZE = 4x for sharp high-DPI screens. */
    public const ICON_DISPLAY = 24;

    /** Max upload size in KB (before resizing). */
    public const ICON_MAX_KB = 2048;

    /**
     * tab key => default label, mini route name, default SVG path (24x24 stroke icon).
     *
     * @var array<string, array{label: string, route: string, icon_path: string}>
     */
    public const TABS = [
        'home' => ['label' => 'Home', 'route' => 'mini.home',
            'icon_path' => 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
        'menu' => ['label' => 'Menu', 'route' => 'mini.menu',
            'icon_path' => 'M4 6h16M4 12h16M4 18h10'],
        'rewards' => ['label' => 'Rewards', 'route' => 'mini.rewards',
            'icon_path' => 'M12 2l2.4 7.4H22l-6 4.6 2.3 7.4L12 17l-6.3 4.4L8 14 2 9.4h7.6z'],
        'orders' => ['label' => 'Orders', 'route' => 'mini.orders',
            'icon_path' => 'M6 2l1.5 2h9L18 2M5 6h14l-1 15H6zM9 10v7M15 10v7'],
        'profile' => ['label' => 'Profile', 'route' => 'mini.profile',
            'icon_path' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0'],
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::TABS);
    }

    /**
     * Normalise a label: collapse whitespace, trim, cap at LABEL_MAX chars.
     * Returns '' when nothing usable is left.
     */
    public static function cleanLabel(mixed $label): string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', (string) $label));

        return mb_substr($label, 0, self::LABEL_MAX);
    }

    /**
     * Resolve stored settings into the full, ordered tab list.
     *
     * @param  array<string, mixed>  $stored  the `nav_tabs` settings value
     * @param  (callable(string): ?string)|null  $iconUrl  maps a stored icon value to a URL
     * @return array<int, array{key: string, label: string, route: string, icon: ?string, icon_path: string}>
     */
    public static function resolve(array $stored, ?callable $iconUrl = null): array
    {
        $tabs = [];
        foreach (self::TABS as $key => $def) {
            $entry = is_array($stored[$key] ?? null) ? $stored[$key] : [];

            $label = self::cleanLabel($entry['label'] ?? '');
            $icon = is_string($entry['icon'] ?? null) && $entry['icon'] !== '' ? $entry['icon'] : null;
            if ($icon !== null && $iconUrl !== null) {
                $icon = $iconUrl($icon);
            }

            $tabs[] = [
                'key' => $key,
                'label' => $label !== '' ? $label : $def['label'],
                'route' => $def['route'],
                'icon' => $icon,               // custom icon URL, or null = default icon
                'icon_path' => $def['icon_path'],
            ];
        }

        return $tabs;
    }
}
