<?php

namespace App\Segments;

/**
 * Genie's Prebuilt Segments (D7): their rules are data in resources/segments/prebuilt.json, the same format as a
 * Tenant's own, and their names and descriptions are translations keyed by `prebuilt_key`. A key is a contract:
 * removing one from the file archives its Segment for every Tenant.
 */
final class PrebuiltSegments
{
    public const FILE = 'segments/prebuilt.json';

    /**
     * @return array<string, Rules> by key, in the file's order
     */
    public static function definitions(): array
    {
        return collect(self::file())->mapWithKeys(fn (array $definition): array => [$definition['key'] => Rules::parse($definition['rules'])])->all();
    }

    /**
     * The family Genie files it under (HITL 21); null for a key Genie no longer has.
     */
    public static function family(string $key): ?SegmentFamily
    {
        $definition = collect(self::file())->firstWhere('key', $key);

        return $definition === null ? null : SegmentFamily::from($definition['family']);
    }

    /**
     * @return list<array{key: string, family: string, rules: array<string, mixed>}>
     */
    private static function file(): array
    {
        return once(fn (): array => json_decode((string) file_get_contents(resource_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * The name in the given language, or the current one; null for a key Genie no longer has.
     */
    public static function name(string $key, ?string $locale = null): ?string
    {
        return match ($key) {
            'weekly_regulars' => __('Weekly Regulars', [], $locale),
            'fortnightly_regulars' => __('Fortnightly Regulars', [], $locale),
            'monthly_regulars' => __('Monthly Regulars', [], $locale),
            'occasional_visitors' => __('Occasional Visitors', [], $locale),
            'new_joiners' => __('New Joiners', [], $locale),
            'lapsing' => __('Lapsing', [], $locale),
            'dormant' => __('Dormant', [], $locale),
            'single_outlet_loyalists' => __('Single Outlet Loyalists', [], $locale),
            'birthday_this_month' => __('Birthday This Month', [], $locale),
            'incomplete_profile' => __('Incomplete Profile', [], $locale),
            // v1.1's goal Segments (`seg-model.js` SEG-036 to SEG-038, SEG-041), named as v1.1 names them (CP-9).
            'active_members' => __('Active members', [], $locale),
            'all_consented_members' => __('All consented members', [], $locale),
            'orders_at_tea' => __('Orders at Tea (3pm to 5pm)', [], $locale),
            'new_members_one_order' => __('New members with one order', [], $locale),
            default => null,
        };
    }

    public static function description(string $key, ?string $locale = null): ?string
    {
        return match ($key) {
            'weekly_regulars' => __('Members who usually come back within a week.', [], $locale),
            'fortnightly_regulars' => __('Members who usually come back every 8 to 14 days.', [], $locale),
            'monthly_regulars' => __('Members who usually come back every 15 to 30 days.', [], $locale),
            'occasional_visitors' => __('Members who usually take more than 30 days to come back.', [], $locale),
            'new_joiners' => __('Members who joined in the last 90 days and have visited 3 times or fewer.', [], $locale),
            'lapsing' => __('Members quiet for more than twice their usual gap, up to three times it.', [], $locale),
            'dormant' => __('Members quiet for more than four times their usual gap, or more than 180 days.', [], $locale),
            'single_outlet_loyalists' => __('Members who made at least 90% of their Visits in the last 364 days at one outlet.', [], $locale),
            'birthday_this_month' => __('Members whose birthday is this month.', [], $locale),
            'incomplete_profile' => __('Members missing their name, email, birthday or gender: those a profile offer can reach.', [], $locale),
            'active_members' => __('Members in the Active stage with at least 2 Visits in the last 90 days.', [], $locale),
            'all_consented_members' => __('Members who agreed to marketing on WhatsApp, SMS or push.', [], $locale),
            'orders_at_tea' => __('Members who make most of their Visits at Tea, 3pm to 5pm.', [], $locale),
            'new_members_one_order' => __('Members who joined in the last 90 days and have visited once at most.', [], $locale),
            default => null,
        };
    }
}
