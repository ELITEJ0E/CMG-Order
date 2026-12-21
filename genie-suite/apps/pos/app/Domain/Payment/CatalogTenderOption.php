<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/**
 * A tender option as the server's catalogue has it now (a card type or an e-wallet the till offers as a tile), to
 * check the `provider` a device's payment names: its code, its tender, its name, whether it is still active, and
 * whether the device's outlet offers it (an outlet may switch a Tenant's option off).
 */
final readonly class CatalogTenderOption
{
    /** A code: lowercase snake case (a payment-method identifier, as the Back Office's payment channels name them). */
    public const CODE = '/^[a-z0-9][a-z0-9_]*$/D';

    public const MAX_CODE = 30;

    /** A name fits a tile; it is a brand name, the same in every language, so it is not translated. */
    public const MAX_NAME = 50;

    public function __construct(
        public string $code,
        public Tender $tender,
        public string $name,
        public bool $active,
        public bool $offered,
    ) {}
}
