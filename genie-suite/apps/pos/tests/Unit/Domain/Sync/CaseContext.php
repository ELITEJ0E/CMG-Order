<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Sync;

use App\Domain\Bill\Charges;
use App\Domain\Menu\ModifierGroup;
use App\Domain\Menu\ModifierOption;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\CatalogDiscount;
use App\Domain\Order\CatalogItem;
use App\Domain\Order\DiscountLevel;
use App\Domain\Order\DiscountSchedule;
use App\Domain\Order\DiscountTerms;
use App\Domain\Order\OrderContext;
use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Payment\Tender;
use App\Domain\Staff\Permission;
use App\Domain\Staff\Role;
use App\Domain\Sync\StaffMember;
use App\Domain\Sync\Terminal;
use App\Domain\Table\CatalogTable;
use DateTimeZone;

/** A shared case's `context` (resources/contracts/sync/README.md) as the reducers read it. */
final readonly class CaseContext implements OrderContext
{
    /** @param  array<string, mixed>  $context */
    public function __construct(private array $context) {}

    public function terminal(): Terminal
    {
        $terminal = $this->context['terminal'];

        return new Terminal($terminal['device_id'], $terminal['outlet_id'], $terminal['counter_id'], $terminal['counter_number'], $terminal['training_session_id'] ?? null);
    }

    public function charges(): Charges
    {
        $settings = $this->context['settings'];

        return new Charges(
            Rate::basisPoints($settings['service_charge_bp']),
            $settings['service_charge_on_takeaway'],
            Rate::basisPoints($settings['tax_bp']),
            $settings['tax_on_takeaway'],
        );
    }

    public function timezone(): DateTimeZone
    {
        return new DateTimeZone($this->context['settings']['timezone']);
    }

    public function cashRounding(): bool
    {
        return $this->context['settings']['cash_rounding'];
    }

    public function orderNumberPrefix(): string
    {
        return $this->context['settings']['order_number_prefix'];
    }

    public function item(string $id): ?CatalogItem
    {
        foreach ($this->context['items'] as $item) {
            if ($item['id'] === $id) {
                return new CatalogItem(
                    id: $item['id'],
                    price: Money::sen($item['price']),
                    modifierGroups: array_map(fn (array $link) => $this->group($link['modifier_group_id'], $link['required']), $item['modifier_groups']),
                    active: $item['active'],
                    availableAtPos: $item['available'],
                );
            }
        }

        return null;
    }

    public function discount(string $id): ?CatalogDiscount
    {
        foreach ($this->context['discounts'] as $discount) {
            if ($discount['id'] === $id) {
                return new CatalogDiscount(
                    id: $discount['id'],
                    terms: new DiscountTerms(
                        level: DiscountLevel::from($discount['level']),
                        rate: $discount['percent_bp'] === null ? null : Rate::basisPoints($discount['percent_bp']),
                        amount: $discount['amount'] === null ? null : Money::sen($discount['amount']),
                        cap: $discount['cap'] === null ? null : Money::sen($discount['cap']),
                        categoryId: $discount['category_id'],
                    ),
                    requiresPermission: $discount['requires_permission'] === null ? null : Permission::from($discount['requires_permission']),
                    schedule: new DiscountSchedule($discount['days'] ?? []),
                    active: $discount['active'],
                );
            }
        }

        return null;
    }

    public function tenderOption(string $code): ?CatalogTenderOption
    {
        foreach ($this->context['tender_options'] ?? [] as $option) {
            if ($option['code'] === $code) {
                return new CatalogTenderOption(
                    code: $option['code'],
                    tender: Tender::from($option['tender']),
                    name: $option['name'],
                    active: $option['active'],
                    offered: $option['offered'] ?? true,
                );
            }
        }

        return null;
    }

    public function staff(string $id): ?StaffMember
    {
        foreach ($this->context['staff'] as $staff) {
            if ($staff['id'] === $id) {
                return new StaffMember($staff['id'], Role::from($staff['role']), $staff['active'], $staff['works_at_outlet']);
            }
        }

        return null;
    }

    public function orderNumbered(string $counterId, string $businessDate, int $number, string $exceptOrderId): ?string
    {
        foreach ($this->context['orders'] ?? [] as $order) {
            if ($order['counter_id'] === $counterId && $order['business_date'] === $businessDate && $order['number'] === $number && $order['id'] !== $exceptOrderId) {
                return $order['id'];
            }
        }

        return null;
    }

    public function dayClosed(string $businessDate): bool
    {
        foreach ($this->context['business_days'] ?? [] as $day) {
            if ($day['business_date'] === $businessDate) {
                return $day['status'] === 'closed';
            }
        }

        return false;
    }

    public function openDayBefore(string $businessDate): ?string
    {
        $open = array_filter(
            array_column(array_filter($this->context['business_days'] ?? [], fn (array $day) => $day['status'] === 'open'), 'business_date'),
            fn (string $date) => $date < $businessDate,
        );

        return $open === [] ? null : max($open);
    }

    public function openDrawer(string $counterId): ?string
    {
        foreach ($this->context['drawers'] ?? [] as $drawer) {
            if ($drawer['counter_id'] === $counterId && $drawer['status'] === 'open') {
                return $drawer['id'];
            }
        }

        return null;
    }

    public function openClockEntry(string $staffId, string $exceptId): ?string
    {
        foreach ($this->context['clock_entries'] ?? [] as $entry) {
            if ($entry['staff_id'] === $staffId && ! $entry['clocked_out'] && $entry['id'] !== $exceptId) {
                return $entry['id'];
            }
        }

        return null;
    }

    public function receiptTokenTaken(string $token, string $exceptOrderId): bool
    {
        foreach ($this->context['orders'] ?? [] as $order) {
            if ($order['id'] === $exceptOrderId) {
                continue;
            }
            if (($order['receipt_token'] ?? null) === $token || in_array($token, $order['payment_receipt_tokens'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    public function table(string $id): ?CatalogTable
    {
        foreach ($this->context['tables'] ?? [] as $table) {
            if ($table['id'] === $id) {
                return new CatalogTable($table['id'], $table['name'], $table['seats'], $table['active']);
            }
        }

        return null;
    }

    public function tableTaken(string $tableId, string $exceptOrderId): ?string
    {
        foreach ($this->context['orders'] ?? [] as $order) {
            if (($order['table_id'] ?? null) === $tableId && ($order['status'] ?? 'open') === 'open' && $order['id'] !== $exceptOrderId) {
                return $order['id'];
            }
        }

        return null;
    }

    public function membersOffered(): bool
    {
        return (bool) ($this->context['cdp'] ?? false);
    }

    public function taxInvoicesOffered(): bool
    {
        return (bool) ($this->context['tax_invoices'] ?? false);
    }

    private function group(string $id, bool $required): ModifierGroup
    {
        foreach ($this->context['modifier_groups'] as $group) {
            if ($group['id'] === $id) {
                return new ModifierGroup($id, $group['min'], $group['max'], $required, array_map(
                    fn (array $option) => new ModifierOption($option['id'], Money::sen($option['price']), $option['takes_quantity']),
                    $group['options'],
                ));
            }
        }

        throw new \LogicException("The case's context has no modifier group {$id}.");
    }
}
