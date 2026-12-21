<?php

namespace App\Services\Dashboard;

use App\Models\Core\DimEiosValueAlias;
use App\Models\Core\DimOutlet;
use App\Models\Marts\MonthlySalesByOutlet;
use Illuminate\Support\Collection;

class DashboardFilterOptions
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(?DashboardFilters $filters = null): array
    {
        $tenantId = $filters?->tenantId();

        return [
            'outlets' => self::outlets($tenantId),
            'channels' => self::channels($tenantId),
            'orderTypes' => self::orderTypes($tenantId),
            'periods' => self::periods(),
            'months' => self::months(),
            'years' => self::years(),
        ];
    }

    /**
     * @return list<array{id: string, label: string, region: string|null}>
     */
    public static function outlets(?int $tenantId = null): array
    {
        $allOutlets = [['id' => 'all-outlets', 'label' => 'All outlets', 'region' => null]];

        if ($tenantId === null) {
            return $allOutlets;
        }

        $options = DimOutlet::forTenant($tenantId)
            ->orderByRaw('coalesce(display_name, outlet_name)')
            ->get(['source_outlet_id', 'outlet_name', 'display_name', 'region_name'])
            ->map(fn (DimOutlet $outlet) => [
                'id' => $outlet->source_outlet_id,
                'label' => $outlet->display_name ?? $outlet->outlet_name ?? $outlet->source_outlet_id,
                'region' => filled($outlet->region_name) ? (string) $outlet->region_name : null,
            ])
            ->all();

        return array_merge($allOutlets, $options);
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function channels(?int $tenantId = null): array
    {
        return self::aliasFilterOptions('channel', $tenantId, 'all-channels', 'All channels');
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function orderTypes(?int $tenantId = null): array
    {
        return self::aliasFilterOptions('order_type', $tenantId, 'all-order-types', 'All order types');
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function periods(): array
    {
        return [
            ['id' => 'monthly', 'label' => 'Monthly'],
            ['id' => 'quarterly', 'label' => 'Quarterly'],
            ['id' => 'half-yearly', 'label' => 'Half-Yearly'],
            ['id' => 'yearly', 'label' => 'Yearly'],
            ['id' => 'custom', 'label' => 'Custom range'],
        ];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function months(): array
    {
        return [
            ['id' => '1', 'label' => 'Jan'],
            ['id' => '2', 'label' => 'Feb'],
            ['id' => '3', 'label' => 'Mar'],
            ['id' => '4', 'label' => 'Apr'],
            ['id' => '5', 'label' => 'May'],
            ['id' => '6', 'label' => 'Jun'],
            ['id' => '7', 'label' => 'Jul'],
            ['id' => '8', 'label' => 'Aug'],
            ['id' => '9', 'label' => 'Sep'],
            ['id' => '10', 'label' => 'Oct'],
            ['id' => '11', 'label' => 'Nov'],
            ['id' => '12', 'label' => 'Dec'],
        ];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    public static function years(): array
    {
        return [
            ['id' => '2026', 'label' => '2026'],
        ];
    }

    /**
     * @return list<array{id: string, label: string}>
     */
    private static function aliasFilterOptions(
        string $mapType,
        ?int $tenantId,
        string $allId,
        string $allLabel,
    ): array {
        // No Tenant, no warehouse to read: only "all", as for the outlets.
        if ($tenantId === null) {
            return [['id' => $allId, 'label' => $allLabel]];
        }

        $martColumn = $mapType === 'order_type' ? 'order_type' : 'channel';
        $present = self::presentMartValues($tenantId, $martColumn);

        // The aliases are the same for every Tenant (a dbt seed), in each warehouse: read the Tenant's.
        $options = DimEiosValueAlias::inWarehouseOf($tenantId)
            ->where('map_type', $mapType)
            ->orderBy('alias')
            ->get(['alias', 'display_value'])
            ->map(fn (DimEiosValueAlias $row) => [
                'id' => (string) $row->alias,
                'label' => (string) ($row->display_value ?: $row->alias),
            ])
            ->when($present->isNotEmpty(), fn (Collection $rows) => $rows->filter(
                fn (array $row) => $present->contains($row['id']),
            ))
            ->values()
            ->all();

        if ($options === [] && $present->isNotEmpty()) {
            $options = $present
                ->map(fn (string $value) => [
                    'id' => $value,
                    'label' => $value,
                ])
                ->all();
        }

        return array_merge(
            [['id' => $allId, 'label' => $allLabel]],
            $options,
        );
    }

    /**
     * @return Collection<int, string>
     */
    private static function presentMartValues(int $tenantId, string $column): Collection
    {
        return MonthlySalesByOutlet::forTenant($tenantId)
            ->distinct()
            ->orderBy($column)
            ->pluck($column)
            ->filter(fn ($value) => filled($value))
            ->map(fn ($value) => (string) $value)
            ->values();
    }
}
