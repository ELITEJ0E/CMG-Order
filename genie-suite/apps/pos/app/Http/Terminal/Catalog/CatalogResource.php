<?php

namespace App\Http\Terminal\Catalog;

use App\Catalog\CatalogContents;
use App\Catalog\TerminalCatalog;
use App\Http\Terminal\TerminalStaffResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An outlet's catalogue: everything its devices need to sell offline, active records only, each list in order.
 *
 * @mixin CatalogContents
 */
final class CatalogResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * The SHA-256 of the rest of the document, and its `ETag`: the same content has the same version.
             *
             * @example 9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08
             */
            'version' => $this->version,
            /** The device's outlet. */
            'outlet' => [
                /** @format uuid */
                'id' => $this->outlet->id,
                /** @example MVM */
                'code' => $this->outlet->code,
                /** @example Mid Valley Megamall */
                'name' => $this->outlet->name,
                /**
                 * Its IANA time zone: dayparts and discount days run in it.
                 *
                 * @example Asia/Kuala_Lumpur
                 */
                'timezone' => $this->outlet->timezone,
            ],
            'settings' => new CatalogSettingsResource($this->settings),
            /** The menu rail, in order. */
            'categories' => CatalogCategoryResource::collection($this->categories),
            /** The menu, in order: the items of active categories. */
            'items' => CatalogItemResource::collection($this->items),
            /** Every active modifier group, by code, with its active options in order. */
            'modifier_groups' => CatalogModifierGroupResource::collection($this->modifierGroups),
            /** The discounts the POS owns, in the order the discount sheet lists them. */
            'discounts' => CatalogDiscountResource::collection($this->discounts),
            /** The reason lists, by kind and then in order. */
            'reasons' => CatalogReasonResource::collection($this->reasons),
            /**
             * The card types and e-wallets the record forms offer as tiles, by tender and then in order: a payment's
             * `provider` is one's `code`, and its `provider_name` that one's `name`. Empty when the outlet offers
             * none: the till then shows no tiles and sends `provider: null`.
             */
            'tender_options' => CatalogTenderOptionResource::collection($this->tenderOptions),
            /**
             * The SHA-256 of `areas`: it changes exactly when the floor plan does. The till's floor editor saves
             * against it (`PUT /floor`).
             *
             * @example 2c26b46b68ffc68ff99b453c1d30413413422d706483bfa0f98a5e886266e7ae
             */
            'floor_version' => TerminalCatalog::floorVersion($this->areas),
            /** The floor plan: the outlet's areas in order, each with its tables. */
            'areas' => CatalogAreaResource::collection($this->areas),
            /** The outlet's active staff, by name, as `GET /staff` lists them. */
            'staff' => TerminalStaffResource::collection($this->staff),
        ];
    }
}
