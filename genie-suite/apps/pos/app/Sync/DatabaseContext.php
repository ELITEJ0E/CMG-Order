<?php

namespace App\Sync;

use App\Domain\Bill\Charges;
use App\Domain\BusinessDay\BusinessDayStatus;
use App\Domain\Drawer\DrawerStatus;
use App\Domain\Menu\Channel;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\CatalogDiscount;
use App\Domain\Order\CatalogItem;
use App\Domain\Order\DiscountTerms;
use App\Domain\Order\OrderContext;
use App\Domain\Order\OrderStatus;
use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Sync\StaffMember;
use App\Domain\Sync\Terminal;
use App\Domain\Table\CatalogTable;
use App\Models\BusinessDay;
use App\Models\ClockEntry;
use App\Models\Device;
use App\Models\Discount;
use App\Models\DrawerSession;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\ItemModifierGroup;
use App\Models\Order;
use App\Models\OutletSettings;
use App\Models\Payment;
use App\Models\Staff;
use App\Models\Table;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use App\Tenancy\PosTenants;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * What the reducers read, from the database, for one device's commands: its outlet's settings and catalogue as they
 * are now, the Tenant's staff, and the outlet's business days, open drawer sessions and clock entries. Inactive
 * items, discounts, tender options and staff are found too, so the reducers can flag them. Within the current Tenant
 * (the device's), but for receipt tokens, which are unique across Tenants. The device's mode is its row's open
 * training session (B15). The outlet issues tax invoices when its supplier has e-invoicing on (B14a).
 *
 * A counter's open drawer is locked for the rest of the transaction when read: a cash payment filed to it, and its
 * count on another device, take their turns.
 */
final class DatabaseContext implements OrderContext
{
    private ?OutletSettings $settings = null;

    private ?bool $membersOffered = null;

    private ?bool $taxInvoicesOffered = null;

    public function __construct(private readonly Device $device) {}

    public function terminal(): Terminal
    {
        return new Terminal($this->device->id, $this->device->outlet_id, $this->device->counter_id, $this->device->counter->number, $this->device->training_session_id);
    }

    public function charges(): Charges
    {
        return $this->settings()->charges();
    }

    public function timezone(): DateTimeZone
    {
        return new DateTimeZone($this->device->outlet->timezone);
    }

    public function cashRounding(): bool
    {
        return $this->settings()->cash_rounding;
    }

    public function orderNumberPrefix(): string
    {
        return $this->settings()->order_number_prefix;
    }

    public function item(string $id): ?CatalogItem
    {
        $item = Item::query()
            ->with([
                'category',
                // As the catalogue offers them: active groups, each with its active options (ModifierGroup::toDomain).
                'modifierGroupLinks' => fn (Relation $query) => $query->whereHas('modifierGroup', fn (Builder $group) => $group->where('active', true)),
                'modifierGroupLinks.modifierGroup.options',
            ])
            ->find($id);

        if ($item === null) {
            return null;
        }

        $available = ItemAvailability::query()
            ->where(['outlet_id' => $this->device->outlet_id, 'item_id' => $item->id, 'channel' => Channel::Pos])
            ->value('available');

        return new CatalogItem(
            id: $item->id,
            price: Money::sen($item->price),
            modifierGroups: $item->modifierGroupLinks
                ->map(fn (ItemModifierGroup $link) => $link->modifierGroup->toDomain($link->required))
                ->all(),
            active: $item->active && $item->category->active,
            availableAtPos: $available ?? true,
        );
    }

    public function discount(string $id): ?CatalogDiscount
    {
        $discount = Discount::query()->find($id);

        return $discount === null ? null : new CatalogDiscount(
            id: $discount->id,
            terms: new DiscountTerms(
                level: $discount->level,
                rate: $discount->percent_bp === null ? null : Rate::basisPoints($discount->percent_bp),
                amount: $discount->amount === null ? null : Money::sen($discount->amount),
                cap: $discount->cap === null ? null : Money::sen($discount->cap),
                categoryId: $discount->category_id,
            ),
            requiresPermission: $discount->requires_permission,
            schedule: $discount->schedule(),
            active: $discount->active,
        );
    }

    public function tenderOption(string $code): ?CatalogTenderOption
    {
        $option = TenderOption::query()->where('code', $code)->first();

        return $option === null ? null : new CatalogTenderOption(
            code: $option->code,
            tender: $option->tender,
            name: $option->name,
            active: $option->active,
            offered: TenderOptionOutlet::query()
                ->where(['outlet_id' => $this->device->outlet_id, 'tender_option_id' => $option->id, 'offered' => false])
                ->doesntExist(),
        );
    }

    public function staff(string $id): ?StaffMember
    {
        $staff = Staff::query()->find($id);

        return $staff === null ? null : new StaffMember(
            id: $staff->id,
            role: $staff->role,
            active: $staff->active,
            worksAtOutlet: $staff->outlets()->whereKey($this->device->outlet_id)->exists(),
        );
    }

    public function orderNumbered(string $counterId, string $businessDate, int $number, string $exceptOrderId): ?string
    {
        return Order::query()
            ->where('counter_id', $counterId)
            ->where('business_date', $businessDate)
            ->where('number', $number)
            ->whereKeyNot($exceptOrderId)
            ->orderBy('opened_at')
            ->value('id');
    }

    public function receiptTokenTaken(string $token, string $exceptOrderId): bool
    {
        // Across Tenants: the token is the e-receipt's only key, an order's or a payment's (B10).
        return Order::query()
            ->withoutGlobalScope('tenant')
            ->where('receipt_token', $token)
            ->whereKeyNot($exceptOrderId)
            ->exists()
            || Payment::query()
                ->withoutGlobalScope('tenant')
                ->where('receipt_token', $token)
                ->where('order_id', '!=', $exceptOrderId)
                ->exists();
    }

    public function table(string $id): ?CatalogTable
    {
        $table = Table::query()->where('outlet_id', $this->device->outlet_id)->find($id);

        return $table === null ? null : new CatalogTable($table->id, $table->name, $table->seats, $table->active);
    }

    public function tableTaken(string $tableId, string $exceptOrderId): ?string
    {
        return Order::query()
            ->where(['outlet_id' => $this->device->outlet_id, 'table_id' => $tableId, 'status' => OrderStatus::Open])
            ->whereKeyNot($exceptOrderId)
            ->orderBy('seated_at')
            ->value('id');
    }

    public function membersOffered(): bool
    {
        return $this->membersOffered ??= app(PosTenants::class)->hasCdp($this->device->tenant_id);
    }

    public function taxInvoicesOffered(): bool
    {
        return $this->taxInvoicesOffered ??= $this->device->outlet->offersTaxInvoices();
    }

    public function dayClosed(string $businessDate): bool
    {
        return BusinessDay::query()
            ->where(['outlet_id' => $this->device->outlet_id, 'business_date' => $businessDate, 'status' => BusinessDayStatus::Closed])
            ->exists();
    }

    public function openDayBefore(string $businessDate): ?string
    {
        $date = BusinessDay::query()
            ->where(['outlet_id' => $this->device->outlet_id, 'status' => BusinessDayStatus::Open])
            ->where('business_date', '<', $businessDate)
            ->max('business_date');

        return $date === null ? null : substr((string) $date, 0, 10);
    }

    public function openDrawer(string $counterId): ?string
    {
        return DrawerSession::query()
            ->where(['counter_id' => $counterId, 'status' => DrawerStatus::Open])
            ->lockForUpdate()
            ->value('id');
    }

    public function openClockEntry(string $staffId, string $exceptId): ?string
    {
        return ClockEntry::query()
            ->where(['outlet_id' => $this->device->outlet_id, 'staff_id' => $staffId])
            ->whereNull('clocked_out_at')
            ->whereKeyNot($exceptId)
            ->orderBy('clocked_in_at')
            ->value('id');
    }

    private function settings(): OutletSettings
    {
        return $this->settings ??= OutletSettings::of($this->device->outlet);
    }
}
