<?php

declare(strict_types=1);

namespace Genie\Shared\Enums;

/**
 * Fulfilment service types a store can offer. A store may support several, and
 * each enabled type can have its own open/close times per day of week.
 *
 * Shared so api, portal, and mini all agree on identifiers.
 */
enum ServiceType: string
{
    case PickUp = 'pick_up';
    case DineIn = 'dine_in';
    case EatIn = 'eat_in';
    case Takeaway = 'takeaway';
    case Delivery = 'delivery';

    public function label(): string
    {
        return match ($this) {
            self::PickUp => 'Pick up',
            self::DineIn => 'Dine in',
            self::EatIn => 'Eat in',
            self::Takeaway => 'Takeaway',
            self::Delivery => 'Delivery',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
