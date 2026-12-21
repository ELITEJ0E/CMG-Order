<?php

declare(strict_types=1);

namespace App\Domain\Drawer;

use App\Domain\Drawer\Commands\CashPickedUp;
use App\Domain\Drawer\Commands\DrawerCommand;
use App\Domain\Drawer\Commands\DrawerCounted;
use App\Domain\Drawer\Commands\DrawerOpened;
use App\Domain\Drawer\Commands\DrawerOpenedWithoutSale;
use App\Domain\Drawer\Commands\FloatAdded;
use App\Domain\Money\Money;
use App\Domain\Order\Commands\OrderRefunded;
use App\Domain\Order\Commands\PaymentRefunded;
use App\Domain\Order\Commands\PaymentTaken;
use App\Domain\Refund\RefundPart;
use App\Domain\Staff\Permission;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use App\Domain\Sync\OutletContext;
use App\Domain\Sync\RejectionCode;
use App\Domain\Sync\StaffChecks;
use LogicException;

/**
 * Applies a command to a drawer session: the same rules on a device and on the server (ADR-050), held by the shared
 * cases in resources/contracts/sync/cases/drawer.json.
 *
 * It refuses only what it cannot apply: an unknown staff member, a session that is not the outlet's, a session opened
 * twice, a second open session at a counter, a movement on a session already counted (its figures are final: the
 * till opens a new one), and any drawer command from a device in training mode (`training_mode`, B15). What the till did that the server disagrees with is applied and flagged: a movement without
 * the manager's approval it needs (`approval_missing`) or with an approver not permitted, a business day already
 * closed, and a variance with no reason.
 */
final readonly class DrawerReducer
{
    /**
     * @param  DrawerSession|null  $drawer  the session the command names, as the store has it; null when there is none
     *
     * @throws CommandRejected
     */
    public function apply(?DrawerSession $drawer, CommandEnvelope $envelope, DrawerCommand $command, OutletContext $context): DrawerSession
    {
        $staff = StaffChecks::actor($envelope, $context);
        $flags = StaffChecks::flags($staff, $envelope, $context);
        $terminal = $context->terminal();
        if ($terminal->trainingSessionId !== null) {
            throw CommandRejected::because(RejectionCode::TrainingMode, 'The counter is in training mode: the drawer is not touched.');
        }

        if ($command instanceof DrawerOpened) {
            if ($drawer !== null) {
                throw CommandRejected::because(RejectionCode::DrawerExists, "A drawer session {$command->drawerSessionId} was opened already.");
            }
            $open = $context->openDrawer($terminal->counterId);
            if ($open !== null) {
                throw CommandRejected::because(RejectionCode::DrawerAlreadyOpen, "The counter's drawer session {$open} is open: count it first.");
            }

            $movement = $this->movement($envelope, MovementKind::OpeningFloat, Money::sen($command->openingFloat), null);

            return new DrawerSession(
                id: $command->drawerSessionId,
                outletId: $terminal->outletId,
                counterId: $terminal->counterId,
                deviceId: $terminal->deviceId,
                businessDate: $command->businessDate,
                status: DrawerStatus::Open,
                openingFloat: Money::sen($command->openingFloat),
                floatsAdded: Money::zero(),
                cashSales: Money::zero(),
                cashRefunds: Money::zero(),
                pickups: Money::zero(),
                counted: null,
                variance: null,
                varianceReason: null,
                movements: [$movement],
                flags: [
                    ...$flags,
                    ...StaffChecks::approvalMissing($staff, $envelope, Permission::AddFloat),
                    ...StaffChecks::dayClosed($command->businessDate, $envelope, $context),
                ],
                openedBy: $envelope->staffId,
                openedAt: $envelope->occurredAt,
                countedBy: null,
                countedAt: null,
                changedAt: $envelope->occurredAt,
                revision: 1,
            );
        }

        if ($drawer === null || $drawer->outletId !== $terminal->outletId) {
            throw CommandRejected::because(RejectionCode::DrawerNotFound, "There is no drawer session {$command->drawerSessionId()} at this outlet.");
        }
        if (! $drawer->isOpen()) {
            throw CommandRejected::because(RejectionCode::DrawerClosed, "Drawer session {$drawer->id} was counted and closed.");
        }

        [$changed, $permission] = match (true) {
            $command instanceof FloatAdded => [$drawer->with(
                floatsAdded: $drawer->floatsAdded->add($command->amount),
                movements: [...$drawer->movements, $this->movement($envelope, MovementKind::FloatAdded, $command->amount, $command->reason)],
            ), Permission::AddFloat],
            $command instanceof CashPickedUp => [$drawer->with(
                pickups: $drawer->pickups->add($command->amount),
                movements: [...$drawer->movements, $this->movement($envelope, MovementKind::CashPickup, $command->amount, $command->reason)],
            ), Permission::CashPickup],
            $command instanceof DrawerOpenedWithoutSale => [$drawer->with(
                movements: [...$drawer->movements, $this->movement($envelope, MovementKind::NoSale, Money::zero(), $command->reason)],
            ), Permission::OpenDrawer],
            $command instanceof DrawerCounted => [$this->count($drawer, $command, $envelope, $flags), Permission::CloseDrawer],
            default => throw new LogicException('DrawerReducer does not apply '.$command::type().'.'),
        };

        return $changed->with(
            flags: [
                ...$drawer->flags,
                ...$flags,
                ...StaffChecks::approvalMissing($staff, $envelope, $permission),
                ...StaffChecks::dayClosed($drawer->businessDate, $envelope, $context),
            ],
            changedAt: $envelope->occurredAt,
            revision: $drawer->revision + 1,
        );
    }

    /**
     * A cash payment the order reducer filed to this drawer (`payment.drawer_session_id`): its amount and rounding are
     * now in it. Applied with the order's PaymentTaken, in the same transaction; any other tender leaves it as it is.
     */
    public function cashTaken(DrawerSession $drawer, CommandEnvelope $envelope, PaymentTaken $command): DrawerSession
    {
        if (! $command->tender->isCash()) {
            return $drawer;
        }

        return $drawer->with(
            cashSales: $drawer->cashSales->add($command->amount)->add($command->rounding),
            changedAt: $envelope->occurredAt,
            revision: $drawer->revision + 1,
        );
    }

    /**
     * The cash a refund paid back out of this drawer, as the order reducer filed it (`refund.drawer_session_id`): its
     * cash parts' amounts and rounding are now out of it. Applied with the order's OrderRefunded or PaymentRefunded,
     * in the same transaction; a refund with no cash leaves it as it is.
     */
    public function cashRefunded(DrawerSession $drawer, CommandEnvelope $envelope, OrderRefunded|PaymentRefunded $command): DrawerSession
    {
        $cash = RefundPart::cash($command->parts());
        if ($cash->isZero()) {
            return $drawer;
        }

        return $drawer->with(
            cashRefunds: $drawer->cashRefunds->add($cash),
            changedAt: $envelope->occurredAt,
            revision: $drawer->revision + 1,
        );
    }

    /** @param  list<Flag>  $flags */
    private function count(DrawerSession $drawer, DrawerCounted $command, CommandEnvelope $envelope, array &$flags): DrawerSession
    {
        $expected = $drawer->expected();
        $variance = $command->counted->subtract($expected);

        if (! $variance->isZero() && $command->reason === null) {
            $flags[] = new Flag(FlagCode::VarianceUnexplained, [
                'expected' => $expected->sen,
                'counted' => $command->counted->sen,
                'variance' => $variance->sen,
            ], $envelope->commandId);
        }

        return $drawer->with(
            status: DrawerStatus::Counted,
            counted: $command->counted,
            variance: $variance,
            varianceReason: $command->reason,
            movements: [...$drawer->movements, $this->movement($envelope, MovementKind::Count, $command->counted, $command->reason)],
            countedBy: $envelope->staffId,
            countedAt: $envelope->occurredAt,
        );
    }

    private function movement(CommandEnvelope $envelope, MovementKind $kind, Money $amount, ?string $reason): Movement
    {
        return new Movement(
            commandId: $envelope->commandId,
            kind: $kind,
            amount: $amount,
            reason: $reason,
            staffId: $envelope->staffId,
            approvedBy: $envelope->approval?->staffId,
            occurredAt: $envelope->occurredAt,
        );
    }
}
