<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

use App\Domain\Money\Money;
use App\Domain\Sync\Flag;
use App\Domain\Sync\Time;
use DateTimeImmutable;

/**
 * A drawer session as JSON (resources/contracts/sync/drawer-session.schema.json): what the change feed carries (record
 * type `drawer_session`), what the server keeps, and what the shared cases expect. Amounts are sen; `expected` is
 * worked out from the others.
 */
final class DrawerDocument
{
    /** @return array<string, mixed> */
    public static function toArray(DrawerSession $drawer): array
    {
        return [
            'id' => $drawer->id,
            'outlet_id' => $drawer->outletId,
            'counter_id' => $drawer->counterId,
            'device_id' => $drawer->deviceId,
            'business_date' => $drawer->businessDate,
            'status' => $drawer->status->value,
            'opening_float' => $drawer->openingFloat->sen,
            'floats_added' => $drawer->floatsAdded->sen,
            'cash_sales' => $drawer->cashSales->sen,
            'cash_refunds' => $drawer->cashRefunds->sen,
            'pickups' => $drawer->pickups->sen,
            'expected' => $drawer->expected()->sen,
            'counted' => $drawer->counted?->sen,
            'variance' => $drawer->variance?->sen,
            'variance_reason' => $drawer->varianceReason,
            'movements' => array_map(fn (Movement $movement) => [
                'command_id' => $movement->commandId,
                'kind' => $movement->kind->value,
                'amount' => $movement->amount->sen,
                'reason' => $movement->reason,
                'staff_id' => $movement->staffId,
                'approved_by' => $movement->approvedBy,
                'occurred_at' => Time::format($movement->occurredAt),
            ], $drawer->movements),
            'flags' => Flag::listToArray($drawer->flags),
            'opened_by' => $drawer->openedBy,
            'opened_at' => Time::format($drawer->openedAt),
            'counted_by' => $drawer->countedBy,
            'counted_at' => Time::nullable($drawer->countedAt),
            'changed_at' => Time::format($drawer->changedAt),
            'revision' => $drawer->revision,
        ];
    }

    /** @param  array<string, mixed>  $document  one this code wrote */
    public static function fromArray(array $document): DrawerSession
    {
        $money = fn (?int $sen) => $sen === null ? null : Money::sen($sen);

        return new DrawerSession(
            id: $document['id'],
            outletId: $document['outlet_id'],
            counterId: $document['counter_id'],
            deviceId: $document['device_id'],
            businessDate: $document['business_date'],
            status: DrawerStatus::from($document['status']),
            openingFloat: Money::sen($document['opening_float']),
            floatsAdded: Money::sen($document['floats_added']),
            cashSales: Money::sen($document['cash_sales']),
            cashRefunds: Money::sen($document['cash_refunds']),
            pickups: Money::sen($document['pickups']),
            counted: $money($document['counted']),
            variance: $money($document['variance']),
            varianceReason: $document['variance_reason'],
            movements: array_map(fn (array $movement) => new Movement(
                commandId: $movement['command_id'],
                kind: MovementKind::from($movement['kind']),
                amount: Money::sen($movement['amount']),
                reason: $movement['reason'],
                staffId: $movement['staff_id'],
                approvedBy: $movement['approved_by'],
                occurredAt: new DateTimeImmutable($movement['occurred_at']),
            ), $document['movements']),
            flags: Flag::listFromArray($document['flags']),
            openedBy: $document['opened_by'],
            openedAt: new DateTimeImmutable($document['opened_at']),
            countedBy: $document['counted_by'],
            countedAt: Time::parse($document['counted_at']),
            changedAt: new DateTimeImmutable($document['changed_at']),
            revision: $document['revision'],
        );
    }
}
