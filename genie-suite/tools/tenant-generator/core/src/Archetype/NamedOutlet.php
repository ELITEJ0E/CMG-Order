<?php

declare(strict_types=1);

namespace Genie\TenantGenerator\Core\Archetype;

/** A store an Archetype lists by name (business.outlets), rather than one placed in an Area. */
final readonly class NamedOutlet
{
    /** Every listed store is in Malaysia: the Archetype's currency is MYR and the postcode Malaysia's five digits. */
    public const COUNTRY = 'MY';

    /**
     * @param  string  $storeType  a record of where the volume comes from; no generated file carries it
     * @param  float  $volume  the store's orders against the mean store's, 1 being monthly_revenue_per_outlet
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $storeType,
        public string $city,
        public string $state,
        public string $postcode,
        public float $volume,
    ) {}
}
