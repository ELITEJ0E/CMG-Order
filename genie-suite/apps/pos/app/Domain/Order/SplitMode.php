<?php

declare(strict_types=1);

namespace App\Domain\Order;

/**
 * How a bill is split (B10): into equal parts, into checks by item, or by amount, each payment typed as it is paid.
 */
enum SplitMode: string
{
    case Equal = 'equal';
    case Item = 'item';
    case Amount = 'amount';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $mode) => $mode->value, self::cases());
    }
}
