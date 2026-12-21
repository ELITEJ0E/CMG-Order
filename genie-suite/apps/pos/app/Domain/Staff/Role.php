<?php

declare(strict_types=1);

namespace App\Domain\Staff;

/**
 * A POS staff member's role, as the prototype's staff list names them. The managers can do every gated action and
 * approve it for others; the prototype's approval dialog offers only them (`mgr` set: the outlet and the assistant
 * manager), and gives them no finer split. Everyone else needs a manager's PIN for every `Permission`.
 */
enum Role: string
{
    case Cashier = 'cashier';
    case KitchenCrew = 'kitchen_crew';
    case AssistantManager = 'assistant_manager';
    case OutletManager = 'outlet_manager';

    /** Whether the role may do the action on its own, and approve it for someone else. */
    public function can(Permission $permission): bool
    {
        return $this->isManager();
    }

    /** Whether the role approves gated actions: the prototype's `mgr`. */
    public function isManager(): bool
    {
        return match ($this) {
            self::AssistantManager, self::OutletManager => true,
            self::Cashier, self::KitchenCrew => false,
        };
    }

    /**
     * Every permission the role has, in the enum's order.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return array_values(array_filter(Permission::cases(), $this->can(...)));
    }

    public function label(): string
    {
        return match ($this) {
            self::Cashier => 'Cashier',
            self::KitchenCrew => 'Kitchen Crew',
            self::AssistantManager => 'Assistant Manager',
            self::OutletManager => 'Outlet Manager',
        };
    }
}
