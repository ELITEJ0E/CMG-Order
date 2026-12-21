<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Bill\Charges;
use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Sync\OutletContext;
use App\Domain\Table\CatalogTable;
use DateTimeZone;

/**
 * What OrderReducer reads besides the order and the command: what every reducer reads (the device, the staff, the
 * outlet's days and drawers), the outlet's settings and catalogue (its floor's tables and tender options too), the numbers its counter has
 * used each day, the e-receipt tokens taken, and the open orders at its tables. The server answers from its database
 * (App\Sync\DatabaseContext); a device from its catalogue and orders; the shared cases from their `context`.
 */
interface OrderContext extends OutletContext
{
    /** The outlet's service charge and tax. */
    public function charges(): Charges;

    /** The outlet's time zone: a discount's days are the outlet's. */
    public function timezone(): DateTimeZone;

    /** Whether the outlet rounds cash to 5 sen (its `cash_rounding` setting). */
    public function cashRounding(): bool;

    /** The outlet's order number prefix, "T" of T1-0421. */
    public function orderNumberPrefix(): string;

    /** The Tenant's item with the ID, active or not; null when there is none. */
    public function item(string $id): ?CatalogItem;

    /** The Tenant's discount with the ID, active or not; null when there is none. */
    public function discount(string $id): ?CatalogDiscount;

    /**
     * The Tenant's tender option with the code (a card type or an e-wallet a payment names as its provider), active
     * or not, with whether the device's outlet offers it; null when there is none.
     */
    public function tenderOption(string $code): ?CatalogTenderOption;

    /** The ID of another order of the counter and business day with the number, if any (the duplicate number flag). */
    public function orderNumbered(string $counterId, string $businessDate, int $number, string $exceptOrderId): ?string;

    /**
     * Whether another order, or a payment of one (B10), has the e-receipt token (a device's token is checked, never
     * trusted to be new).
     */
    public function receiptTokenTaken(string $token, string $exceptOrderId): bool;

    /** The outlet's table with the ID, active or not; null when the outlet has none (another outlet's included). */
    public function table(string $id): ?CatalogTable;

    /** The ID of another open order on the table, if any: a table two devices seated offline. */
    public function tableTaken(string $tableId, string $exceptOrderId): ?string;

    /** Whether the Tenant has the CDP (its `cdp` entitlement): an order takes a member only then (B11). */
    public function membersOffered(): bool;

    /** Whether the outlet issues full tax invoices: it has a supplier with e-invoicing on (B14a). */
    public function taxInvoicesOffered(): bool;
}
