<?php

declare(strict_types=1);

namespace App\Domain\Menu;

/**
 * The Tenant's own ordering channels, each with its own availability (the prototype's 86 screen, `p20chan`). Delivery
 * platforms keep their stock in the Back Office ("GrabFood and Foodpanda stock is managed in Back Office"), so they are
 * not channels here.
 */
enum Channel: string
{
    case Pos = 'pos';
    case Kiosk = 'kiosk';
    case MiniProgram = 'mini_program';
    case MobileApp = 'mobile_app';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $channel): string => $channel->value, self::cases());
    }
}
