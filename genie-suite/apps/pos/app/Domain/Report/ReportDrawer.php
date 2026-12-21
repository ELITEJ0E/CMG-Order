<?php

declare(strict_types=1);

namespace App\Domain\Report;

use App\Domain\Drawer\DrawerSession;
use App\Domain\Drawer\DrawerStatus;
use App\Domain\Money\Money;

/** A drawer session as a report reads it, with its counter. */
final readonly class ReportDrawer
{
    public function __construct(
        public string $id,
        public ReportCounter $counter,
        public DrawerStatus $status,
        public Money $openingFloat,
        public Money $floatsAdded,
        public Money $cashSales,
        public Money $cashRefunds,
        public Money $pickups,
        public ?Money $counted,
        public ?string $varianceReason,
    ) {}

    public static function of(DrawerSession $drawer, ReportCounter $counter): self
    {
        return new self(
            $drawer->id,
            $counter,
            $drawer->status,
            $drawer->openingFloat,
            $drawer->floatsAdded,
            $drawer->cashSales,
            $drawer->cashRefunds,
            $drawer->pickups,
            $drawer->counted,
            $drawer->varianceReason,
        );
    }

    /** @param  array<string, mixed>  $drawer  as the report cases give it */
    public static function fromArray(array $drawer): self
    {
        return new self(
            $drawer['id'],
            ReportCounter::fromArray($drawer['counter']),
            DrawerStatus::from($drawer['status']),
            Money::sen($drawer['opening_float']),
            Money::sen($drawer['floats_added']),
            Money::sen($drawer['cash_sales']),
            Money::sen($drawer['cash_refunds']),
            Money::sen($drawer['pickups']),
            $drawer['counted'] === null ? null : Money::sen($drawer['counted']),
            $drawer['variance_reason'],
        );
    }

    /** Float + floats added + cash sales − pickups − cash refunds, as DrawerSession works it out. */
    public function expected(): Money
    {
        return Money::sum([$this->openingFloat, $this->floatsAdded, $this->cashSales])->subtract($this->pickups)->subtract($this->cashRefunds);
    }

    public function variance(): ?Money
    {
        return $this->counted?->subtract($this->expected());
    }
}
