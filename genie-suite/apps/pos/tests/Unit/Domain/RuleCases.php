<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Bill\Bill;
use App\Domain\Bill\BillCalculator;
use App\Domain\Bill\Charges;
use App\Domain\Menu\ModifierGroup;
use App\Domain\Menu\ModifierOption;
use App\Domain\Menu\SelectedOption;
use App\Domain\Money\Money;
use App\Domain\Money\Rate;
use App\Domain\Order\Discount;
use App\Domain\Order\Line;
use App\Domain\Order\LineStatus;
use App\Domain\Order\OrderType;
use App\Domain\RuleViolation;

/**
 * Reads the shared rule cases in resources/contracts/rules (the same files any client tests its own copy against) and
 * builds the domain's objects from their JSON.
 */
final class RuleCases
{
    public const string DIRECTORY = __DIR__.'/../../../resources/contracts/rules';

    /** @return array<string, array{0: array<string, mixed>}> a Pest dataset, one case per name */
    public static function of(string $file): array
    {
        $cases = self::read($file)['cases'];

        return array_combine(array_column($cases, 'name'), array_map(fn (array $case) => [$case], $cases));
    }

    /** @return array{description: string, cases: list<array<string, mixed>>} */
    public static function read(string $file): array
    {
        return json_decode(file_get_contents(self::DIRECTORY."/{$file}.json"), true, flags: JSON_THROW_ON_ERROR);
    }

    /** The code of the rule `$rule` breaks, or null when it breaks none. */
    public static function violationOf(callable $rule): ?string
    {
        try {
            $rule();
        } catch (RuleViolation $violation) {
            return $violation->errorCode();
        }

        return null;
    }

    /** @param  array<string, mixed>  $line */
    public static function line(array $line): Line
    {
        return new Line(
            id: $line['id'],
            itemId: $line['item'],
            categoryId: $line['category'],
            unitPrice: Money::sen($line['unit_price']),
            quantity: $line['qty'],
            options: self::selection($line['options'] ?? []),
            note: $line['note'] ?? '',
            takeaway: $line['takeaway'] ?? false,
            discountId: $line['discount'] ?? null,
            status: LineStatus::from($line['status'] ?? 'unsent'),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return list<SelectedOption>
     */
    public static function selection(array $options): array
    {
        return array_map(fn (array $option) => new SelectedOption($option['group'], $option['option'], $option['qty'] ?? 1), $options);
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return list<ModifierGroup>
     */
    public static function groups(array $groups): array
    {
        return array_map(fn (array $group) => new ModifierGroup(
            $group['id'],
            $group['min'],
            $group['max'],
            $group['required'],
            array_map(fn (array $option) => new ModifierOption($option['id'], Money::sen($option['price']), $option['takes_quantity']), $group['options']),
        ), $groups);
    }

    /** @param  array<string, mixed>  $discount */
    public static function discount(array $discount): Discount
    {
        $cap = isset($discount['cap']) ? Money::sen($discount['cap']) : null;

        return match ([$discount['level'], isset($discount['percent_bp'])]) {
            ['bill', true] => Discount::billPercentage($discount['id'], Rate::basisPoints($discount['percent_bp']), $cap),
            ['bill', false] => Discount::billAmount($discount['id'], Money::sen($discount['amount'])),
            ['item', true] => Discount::itemPercentage($discount['id'], $discount['category'], Rate::basisPoints($discount['percent_bp']), $cap),
            ['item', false] => Discount::itemAmount($discount['id'], $discount['category'], Money::sen($discount['amount'])),
        };
    }

    /** @param  array<string, mixed>  $charges */
    public static function charges(array $charges): Charges
    {
        return new Charges(
            serviceChargeRate: Rate::basisPoints($charges['service_charge_bp']),
            serviceChargeOnTakeaway: $charges['service_charge_on_takeaway'],
            taxRate: Rate::basisPoints($charges['tax_bp']),
            taxOnTakeaway: $charges['tax_on_takeaway'],
        );
    }

    /**
     * The bill of a case's order: its order_type, charges, lines and discounts.
     *
     * @param  array<string, mixed>  $input
     */
    public static function bill(array $input): Bill
    {
        return (new BillCalculator(self::charges($input['charges'])))->calculate(
            OrderType::from($input['order_type']),
            array_map(self::line(...), $input['lines']),
            array_map(self::discount(...), $input['discounts']),
        );
    }
}
