<?php

namespace App\Sync;

use App\Domain\Drawer\DrawerDocument;
use App\Domain\Drawer\DrawerSession;
use App\Domain\Drawer\Movement;
use App\Models\DrawerMovement as DrawerMovementRecord;
use App\Models\DrawerSession as DrawerSessionRecord;

/**
 * Drawer sessions as the server keeps them: the document the reducer answered, and its projection (the session's
 * columns and its movements), written together in the command's transaction.
 *
 * Read across Tenants on purpose, as orders are (OrderStore): session IDs are made by devices, so one could name
 * another Tenant's. The reducer refuses any session not at the device's outlet as not found.
 */
final class DrawerStore
{
    /** The session with the ID, locked for the rest of the transaction; null when there is none. */
    public function lockForUpdate(string $id): ?DrawerSession
    {
        $record = DrawerSessionRecord::query()->withoutGlobalScope('tenant')->lockForUpdate()->find($id);

        return $record === null ? null : DrawerDocument::fromArray($record->document);
    }

    /** The business date the session is filed under, without a lock (it never changes); null when there is none. */
    public function businessDateOf(string $id): ?string
    {
        $date = DrawerSessionRecord::query()->withoutGlobalScope('tenant')->whereKey($id)->value('business_date');

        return $date === null ? null : substr((string) $date, 0, 10);
    }

    /**
     * Writes the session as the reducer answered it. `$change` is the number of the feed change the write makes: kept
     * as `counted_change` when this write counts it, so the Z-report of that range counts it.
     */
    public function save(DrawerSession $drawer, ?DrawerSession $before, int $tenantId, int $change): void
    {
        $record = DrawerSessionRecord::query()->find($drawer->id) ?? (new DrawerSessionRecord)->forceFill(['id' => $drawer->id, 'tenant_id' => $tenantId]);
        $counted = ! $drawer->isOpen() && ($before === null || $before->isOpen());

        $record->forceFill([
            'outlet_id' => $drawer->outletId,
            'counter_id' => $drawer->counterId,
            'device_id' => $drawer->deviceId,
            'business_date' => $drawer->businessDate,
            'status' => $drawer->status,
            'opening_float' => $drawer->openingFloat->sen,
            'floats_added' => $drawer->floatsAdded->sen,
            'cash_sales' => $drawer->cashSales->sen,
            'cash_refunds' => $drawer->cashRefunds->sen,
            'pickups' => $drawer->pickups->sen,
            'expected' => $drawer->expected()->sen,
            'counted' => $drawer->counted?->sen,
            'variance' => $drawer->variance?->sen,
            'variance_reason' => $drawer->varianceReason,
            'flagged' => $drawer->flags !== [],
            'opened_by' => $drawer->openedBy,
            'opened_at' => $drawer->openedAt,
            'counted_by' => $drawer->countedBy,
            'counted_at' => $drawer->countedAt,
            'counted_change' => $counted ? $change : $record->counted_change,
            'changed_at' => $drawer->changedAt,
            'revision' => $drawer->revision,
            'document' => DrawerDocument::toArray($drawer),
        ])->save();

        if (count($drawer->movements) !== count($before?->movements ?? [])) {
            DrawerMovementRecord::query()->where('drawer_session_id', $drawer->id)->delete();
            DrawerMovementRecord::query()->insert(array_map(fn (Movement $movement, int $position) => [
                'drawer_session_id' => $drawer->id,
                'command_id' => $movement->commandId,
                'tenant_id' => $tenantId,
                'position' => $position,
                'kind' => $movement->kind->value,
                'amount' => $movement->amount->sen,
                'reason' => $movement->reason,
                'staff_id' => $movement->staffId,
                'approved_by' => $movement->approvedBy,
                'occurred_at' => $movement->occurredAt,
            ], $drawer->movements, array_keys($drawer->movements)));
        }
    }
}
