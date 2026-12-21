<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/** A trading area an Outlet can stand in. */
final readonly class Area
{
    public function __construct(
        public string $name,
        public string $code,
        public string $city,
        public string $state,
        public string $postcode,
        public string $country,
    ) {}
}
