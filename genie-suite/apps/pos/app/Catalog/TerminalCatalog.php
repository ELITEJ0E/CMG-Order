<?php

namespace App\Catalog;

use App\Http\Terminal\Catalog\CatalogAreaResource;
use App\Http\Terminal\Catalog\CatalogResource;
use App\Models\Area;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Reason;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;

/**
 * An outlet's catalogue, the one document its devices sync (GET /api/terminal/v1/catalog): built from the active
 * records, with `version` the SHA-256 of the rest, and kept in the cache with the outlet's catalogue revision. A
 * stored document is served only while its revision is the outlet's now, so it is never older than the data, and a
 * write needs no cache call: raising the revision (CatalogRevision) is enough. One key per outlet, overwritten.
 */
final class TerminalCatalog
{
    /** Raise when the document's shape or what it is built from changes (a role's permissions), to drop every stored one. */
    private const SHAPE = 4;

    public function __construct(
        private readonly Cache $cache,
        private readonly CatalogRevision $revision,
    ) {}

    /**
     * The outlet's catalogue as JSON, with its version.
     *
     * @return array{version: string, json: string}
     */
    public function of(Outlet $outlet): array
    {
        $key = 'pos:catalog:v'.self::SHAPE.':'.$outlet->id;
        // Read before the data: a write committed in between leaves a newer document under an older revision, which
        // the next read rebuilds; never the other way round.
        $revision = $this->revision->of($outlet->id);
        $stored = $this->cache->get($key);

        if (is_array($stored) && ($stored['revision'] ?? null) === $revision) {
            return ['version' => $stored['version'], 'json' => $stored['json']];
        }

        $document = $this->document($outlet);
        $json = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->cache->forever($key, ['revision' => $revision, 'version' => $document['version'], 'json' => $json]);

        return ['version' => $document['version'], 'json' => $json];
    }

    /**
     * The document, built now.
     *
     * @return array<string, mixed> with `version` first
     */
    public function document(Outlet $outlet): array
    {
        $document = (new CatalogResource($this->contents($outlet)))->resolve(new Request);
        unset($document['version']);

        return ['version' => hash('sha256', json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), ...$document];
    }

    /**
     * The outlet's floor plan as the catalogue has it (`areas`), with its version (`floor_version`): what the till's
     * floor editor saves against (App\Catalog\FloorLayout).
     *
     * @return array{floor_version: string, areas: list<array<string, mixed>>}
     */
    public function floor(Outlet $outlet): array
    {
        $areas = $this->areas($outlet);

        return [
            'floor_version' => self::floorVersion($areas),
            'areas' => json_decode(json_encode(CatalogAreaResource::collection($areas), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * The SHA-256 of the floor plan section of the catalogue: it changes exactly when the floor does, not when the
     * menu does.
     *
     * @param  Collection<int, Area>  $areas  with their active tables
     */
    public static function floorVersion(Collection $areas): string
    {
        return hash('sha256', json_encode(CatalogAreaResource::collection($areas), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * The outlet's active areas in order, each with its active tables in order.
     *
     * @return Collection<int, Area>
     */
    private function areas(Outlet $outlet): Collection
    {
        return Area::query()
            ->where('outlet_id', $outlet->id)
            ->where('active', true)
            ->with(['tables' => fn (Relation $query) => $query->where('active', true)->orderBy('sort')->orderBy('name')])
            ->orderBy('sort')
            ->orderBy('name')
            ->get();
    }

    /** The outlet's active records, in their orders. */
    public function contents(Outlet $outlet): CatalogContents
    {
        $active = fn (Builder|Relation $query) => $query->where('active', true);
        $activeOptions = fn (Relation $query) => $query->where('active', true);

        $categories = Category::query()->where('active', true)->orderBy('sort')->orderBy('code')->get();

        return new CatalogContents(
            outlet: $outlet,
            settings: OutletSettings::of($outlet),
            categories: $categories,
            items: Item::query()
                ->inMenuOrder()
                ->where('items.active', true)
                ->where('categories.active', true)
                ->with([
                    'modifierGroupLinks' => fn (Relation $query) => $query->whereHas('modifierGroup', $active),
                    'modifierGroupLinks.modifierGroup.options' => $activeOptions,
                    'availability' => fn (Relation $query) => $query->where('outlet_id', $outlet->id),
                ])
                ->get(),
            modifierGroups: ModifierGroup::query()->where('active', true)->with(['options' => $activeOptions])->orderBy('code')->get(),
            discounts: Discount::query()
                ->where('active', true)
                ->where(fn (Builder $query) => $query->whereNull('category_id')->orWhereIn('category_id', $categories->modelKeys()))
                ->orderBy('sort')
                ->orderBy('code')
                ->get(),
            reasons: Reason::query()->where('active', true)->orderBy('kind')->orderBy('sort')->orderBy('text')->get(),
            tenderOptions: TenderOption::query()
                ->where('active', true)
                ->whereNotIn('id', array_keys(TenderOptionOutlet::offAt($outlet->id)))
                ->inTillOrder()
                ->get(),
            areas: $this->areas($outlet),
            staff: $outlet->staff()->where('staff.active', true)->orderBy('staff.name')->orderBy('staff.id')->get(),
        );
    }
}
