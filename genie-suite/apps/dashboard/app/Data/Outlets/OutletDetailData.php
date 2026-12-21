<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Outlet Details' Outlet Line (IA v0.3): the outlet's name, region, whether
 * it is trading, and the last day it sent sales.
 */
#[TypeScript(location: ['Outlets'])]
class OutletDetailData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $region,
        public readonly bool $trading,
        public readonly ?string $openedOn,
        public readonly ?string $lastReportedDay,
    ) {}
}
