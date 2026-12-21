<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Format;

/**
 * The readable IDs a Demo Tenant's refs get in the apps, as Genie POS would send them: the CDP's pos_orders and lines,
 * the Dashboard's genie source (data-pipeline/genie keeps a copy of the rule, pinned by its own test) and both apps'
 * demo-tenant:check. One rule, so the IDs agree everywhere.
 */
final class GenieIds
{
    /**
     * An outlet's ID: its name in upper kebab case, `Kopi Lane Taman Tun Dr Ismail` giving
     * `KOPI-LANE-TAMAN-TUN-DR-ISMAIL`. The same as Laravel's `Str::upper(Str::slug($name))` for an ASCII name; a
     * name with other characters is refused rather than transliterated, so no app or loader can disagree on it.
     *
     * @throws \InvalidArgumentException for a name that is not ASCII, or that has no letter or digit
     */
    public static function outletId(string $name): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $name) !== 1) {
            throw new \InvalidArgumentException("Outlet name '{$name}' is not printable ASCII, so it has no outlet ID");
        }
        // As Str::slug: underscores are separators, '@' is the word 'at', anything else not a letter, digit,
        // hyphen or space is dropped, and each run of hyphens and spaces becomes one hyphen.
        $id = str_replace(['_', '@'], ['-', '-at-'], strtolower($name));
        $id = (string) preg_replace('/[^a-z0-9\-\s]+/', '', $id);
        $id = trim((string) preg_replace('/[\-\s]+/', '-', $id), '-');
        if ($id === '') {
            throw new \InvalidArgumentException("Outlet name '{$name}' has no letter or digit, so it has no outlet ID");
        }

        return strtoupper($id);
    }

    /** A menu item's ID: `itm-nasi-lemak-ayam` gives `NASI-LEMAK-AYAM`. */
    public static function itemId(string $itemRef): string
    {
        return strtoupper(self::after($itemRef, 'itm-'));
    }

    /** A menu category's ID: `cat-mains` gives `MAINS`. */
    public static function categoryId(string $categoryRef): string
    {
        return strtoupper(self::after($categoryRef, 'cat-'));
    }

    /** A POS order's ID: its order_ref, unchanged. */
    public static function posOrderId(string $orderRef): string
    {
        return $orderRef;
    }

    /** $ref after the first $prefix in it, or $ref whole without one (as Str::after). */
    private static function after(string $ref, string $prefix): string
    {
        $at = strpos($ref, $prefix);

        return $at === false ? $ref : substr($ref, $at + strlen($prefix));
    }
}
