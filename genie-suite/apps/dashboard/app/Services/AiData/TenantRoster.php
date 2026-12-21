<?php

namespace App\Services\AiData;

use App\Models\Core\BatchWatermark;
use App\Services\Warehouse\Warehouses;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A Tenant's outlets and products by Mask Token (ADR-042): what the AI
 * Engine's mask store loads through `masking/map` to mask the Question and
 * unmask the Answer. Read from the dims as the gateway's Mask Prepare read
 * them, so the names are the ones operators know.
 *
 * Read once per batch build and cached per Tenant: the dims are rebuilt only
 * by the nightly build, which writes the Tenant's Watermark last, so the key
 * holds the Watermark's `refreshed_at` and a build that passes moves it. A
 * Sync's speed refresh leaves the dims alone.
 */
final class TenantRoster
{
    /** A day at most between reads, for dims rebuilt outside the nightly build. */
    private const TTL_SECONDS = 86_400;

    public function __construct(
        private readonly MaskToken $tokens,
        private readonly Warehouses $warehouses,
    ) {}

    /**
     * Each outlet's name and place: the place is what get_weather and the
     * holiday lookups need. Coordinates keep the warehouse's numeric text,
     * never through a float.
     *
     * @return array<string, array{name: string, postcode: string|null, coordinate: array{latitude: string, longitude: string}|null}>
     */
    public function outlets(int $tenantId): array
    {
        return $this->roster($tenantId)['outlets'];
    }

    /**
     * The outlet ids behind the AI Engine's outlet tokens, in its order. A
     * token from another Tenant is refused exactly as a made-up one is: the
     * error says nothing about whose it was.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function outletIds(int $tenantId, array $tokens): array
    {
        $ids = $this->roster($tenantId)['outlet_ids'];

        $unknown = collect($tokens)
            ->reject(fn (string $token): bool => isset($ids[$token]))
            ->mapWithKeys(fn (string $token, int $index): array => [
                "outlet_tokens.{$index}" => ['The outlet token is not one of this Tenant\'s outlets.'],
            ]);

        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages($unknown->all());
        }

        return array_values(array_map(fn (string $token): string => $ids[$token], $tokens));
    }

    /**
     * Each product's name, by its source product code.
     *
     * @return array<string, array{name: string}>
     */
    public function products(int $tenantId): array
    {
        return $this->roster($tenantId)['products'];
    }

    /**
     * @return array{
     *     outlets: array<string, array{name: string, postcode: string|null, coordinate: array{latitude: string, longitude: string}|null}>,
     *     outlet_ids: array<string, string>,
     *     products: array<string, array{name: string}>,
     * }
     */
    private function roster(int $tenantId): array
    {
        $builtAt = BatchWatermark::forTenant($tenantId)->value('refreshed_at');
        $key = sprintf('ai-data:roster:%d:%s', $tenantId, $builtAt ?? 'never');

        return Cache::remember($key, self::TTL_SECONDS, fn (): array => $this->read($tenantId));
    }

    /**
     * @return array{
     *     outlets: array<string, array{name: string, postcode: string|null, coordinate: array{latitude: string, longitude: string}|null}>,
     *     outlet_ids: array<string, string>,
     *     products: array<string, array{name: string}>,
     * }
     */
    private function read(int $tenantId): array
    {
        // The Tenant's warehouse (its placement), and only the Tenant's rows there.
        $warehouse = DB::connection($this->warehouses->connectionFor($tenantId));

        $outlets = $warehouse
            ->table('core.dim_outlets as outlets')
            ->leftJoin('core.dim_outlet_geo as geo', 'geo.outlet_key', '=', 'outlets.outlet_key')
            ->where('outlets.tenant_id', $tenantId)
            ->orderBy('outlets.source_outlet_id')
            ->get([
                'outlets.source_outlet_id',
                DB::raw("coalesce(nullif(trim(outlets.display_name), ''), nullif(trim(outlets.outlet_name), ''), outlets.source_outlet_id) as name"),
                'geo.postcode_normalized',
                DB::raw('geo.latitude::text as latitude'),
                DB::raw('geo.longitude::text as longitude'),
            ])
            ->keyBy(fn (object $row): string => $this->tokens->for($tenantId, EntityKind::Outlet, (string) $row->source_outlet_id));

        $products = $warehouse
            ->table('core.dim_products')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('source_product_code')
            ->orderBy('source_product_code')
            ->get([
                'source_product_code',
                DB::raw("coalesce(nullif(trim(source_product_name), ''), nullif(trim(product_name), ''), source_product_code) as name"),
            ]);

        return [
            'outlets' => $outlets->map(fn (object $row): array => [
                'name' => $row->name,
                'postcode' => $row->postcode_normalized,
                'coordinate' => $row->latitude === null || $row->longitude === null
                    ? null
                    : ['latitude' => $row->latitude, 'longitude' => $row->longitude],
            ])->all(),
            'outlet_ids' => $outlets->map(fn (object $row): string => (string) $row->source_outlet_id)->all(),
            'products' => $products->mapWithKeys(fn (object $row): array => [
                $this->tokens->for($tenantId, EntityKind::Product, (string) $row->source_product_code) => [
                    'name' => $row->name,
                ],
            ])->all(),
        ];
    }
}
