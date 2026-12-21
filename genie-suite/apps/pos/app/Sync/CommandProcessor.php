<?php

namespace App\Sync;

use App\Cdp\CdpOutbox;
use App\Cdp\MemberCaptures;
use App\Domain\BusinessDay\BusinessDay;
use App\Domain\BusinessDay\BusinessDayDocument;
use App\Domain\BusinessDay\BusinessDayReducer;
use App\Domain\BusinessDay\Commands\BusinessDayOpened;
use App\Domain\Clock\ClockDocument;
use App\Domain\Clock\ClockReducer;
use App\Domain\Clock\Commands\ClockCommand;
use App\Domain\Drawer\Commands\DrawerCommand;
use App\Domain\Drawer\Commands\DrawerOpened;
use App\Domain\Drawer\DrawerDocument;
use App\Domain\Drawer\DrawerReducer;
use App\Domain\Order\Commands\MemberCaptured;
use App\Domain\Order\Commands\OrderCommand;
use App\Domain\Order\Commands\OrderRefunded;
use App\Domain\Order\Commands\OrdersMerged;
use App\Domain\Order\Commands\PaymentRefunded;
use App\Domain\Order\Commands\PaymentTaken;
use App\Domain\Order\Commands\ReceiptRequested;
use App\Domain\Order\Commands\TaxInvoiceRequested;
use App\Domain\Order\OrderDocument;
use App\Domain\Order\OrderReducer;
use App\Domain\RuleViolation;
use App\Domain\Sync\Command;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\CommandTypes;
use App\Domain\Sync\DatedCommand;
use App\Domain\Sync\RejectionCode;
use App\Domain\Training\Commands\TrainingCommand;
use App\Domain\Training\TrainingDocument;
use App\Domain\Training\TrainingReducer;
use App\Einvoice\TaxInvoices;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Receipts\ReceiptEmails;
use App\Reports\ZReports;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Throwable;

/**
 * Takes a device's batch of commands (ADR-050), in sequence order, each in its own transaction: a command applied
 * stays applied whatever comes after it in the batch.
 *
 * Each command is answered once and for all. A command already taken is answered as the first time (`duplicate`).
 * One whose sequence number was used by another command is a `sequence_conflict`; one past the next expected is a
 * `sequence_gap`, which stops the batch. Otherwise it takes its sequence number, accepted or rejected: the reducer
 * answers first, and only an accepted command writes its records and their changes. An email receipt's address is
 * kept only for its mail (ReceiptEmails), never with the stored command; a member capture's phone, name and email only
 * until the CDP has the order (MemberCaptures), never with the stored command either.
 *
 * Each command goes to its record's reducer: an order's, a business day's, a drawer session's or a clock entry's. A
 * cash payment or a cash refund changes two records: its order, and the counter's open drawer session it was filed
 * to. An accepted order command keeps the order's revision it made, so the order's ledger lists its commands in the
 * order they were applied. A sale or drawer command (DatedCommand) holds its business day's row with a share lock first, so the day's close waits for
 * it (ZReports), and opens the day if the outlet has none for the date. One filed under a closed day marks the day
 * for a supplementary Z-report, which is issued once the batch is taken.
 *
 * For a Tenant with the CDP, an accepted order command queues the events it makes for the CDP in the same transaction
 * (CdpOutbox, B11): a sale, a member linked after it, a refund.
 *
 * A merge (OrdersMerged) changes two orders at once: the target, which takes the source's lines, and the source,
 * closed as merged; its command is the target's.
 *
 * A training session (B15) is the device's mode: its open one is on the device's row, which every reducer reads. Its
 * changes go on the outlet's feed like any other (B15r). Practice orders stay on the tablet: the reducer refuses any
 * `OrderOpened` naming a session, and OrderStore keeps none.
 *
 * Locks are taken in one order (the device, the orders by ID, the business day, the drawer session), so two commands
 * never wait on each other in a cycle. A record's change is appended to the feed before it is saved: the change's number
 * is what places a final record (a closed order, a payment, a counted drawer) in its day's Z-reports.
 */
final readonly class CommandProcessor
{
    public const MAX_BATCH = 100;

    public function __construct(
        private OrderStore $orders,
        private BusinessDayStore $days,
        private DrawerStore $drawers,
        private ClockStore $clockEntries,
        private TrainingStore $trainingSessions,
        private ChangeFeed $feed,
        private OrderReducer $orderReducer,
        private BusinessDayReducer $dayReducer,
        private DrawerReducer $drawerReducer,
        private ClockReducer $clockReducer,
        private TrainingReducer $trainingReducer,
        private ReceiptEmails $receiptEmails,
        private ZReports $zReports,
        private MemberCaptures $captures,
        private CdpOutbox $outbox,
        private TaxInvoices $taxInvoices,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $commands  each with a UUID `command_id` and an integer `sequence`, ascending
     */
    public function process(Device $device, array $commands): BatchResult
    {
        $results = [];

        foreach ($commands as $command) {
            $results[] = $result = $this->one($device, $command);

            if ($result->status === CommandOutcome::SequenceGap) {
                break;
            }
        }

        try {
            $this->zReports->issueDue($device->outlet_id);
        } catch (Throwable $exception) {
            // The commands stand; the day stays marked, and the next batch from the outlet issues its report.
            report($exception);
        }

        return new BatchResult($results, (int) Device::query()->whereKey($device->id)->value('last_sequence') + 1);
    }

    /** @param  array<string, mixed>  $command */
    private function one(Device $device, array $command): CommandResult
    {
        try {
            return DB::transaction(fn () => $this->take($device->id, $command));
        } catch (UniqueConstraintViolationException) {
            // Another request made a record with an ID this command makes (an order ID two devices chose): the second
            // try sees it, and answers as for any ID taken.
            return DB::transaction(fn () => $this->take($device->id, $command));
        }
    }

    /** @param  array<string, mixed>  $command */
    private function take(string $deviceId, array $command): CommandResult
    {
        // The device's row is the lock that puts its commands in order, whatever requests they come in.
        $device = Device::query()->lockForUpdate()->findOrFail($deviceId);
        $commandId = strtolower((string) $command['command_id']);
        $sequence = (int) $command['sequence'];

        // Across Tenants: command IDs are made by devices, and one taken anywhere cannot be stored again.
        $taken = DeviceCommand::query()->withoutGlobalScope('tenant')->find($commandId);
        if ($taken !== null) {
            return $taken->device_id === $device->id && $taken->sequence === $sequence
                ? new CommandResult($commandId, $sequence, CommandOutcome::Duplicate, $taken->code, $taken->message, $taken->problems ?? [], $taken->status)
                : new CommandResult($commandId, $sequence, CommandOutcome::Rejected, 'command_id_conflict', 'Another command has this command_id: send this one with a new ID. Its sequence number is not used.');
        }

        if ($sequence <= $device->last_sequence) {
            return new CommandResult($commandId, $sequence, CommandOutcome::SequenceConflict, 'sequence_conflict', "Sequence {$sequence} was used by another command.");
        }

        if ($sequence > $device->last_sequence + 1) {
            return new CommandResult($commandId, $sequence, CommandOutcome::SequenceGap, 'sequence_gap', 'Commands before this one are missing: send from next_sequence.');
        }

        $envelope = null;
        $parsed = null;

        try {
            $envelope = CommandEnvelope::fromArray($command);
            $parsed = CommandTypes::parse($envelope);
            $context = new DatabaseContext($device);

            $write = match (true) {
                $parsed instanceof OrdersMerged => $this->merged($device, $envelope, $parsed, $context),
                $parsed instanceof OrderCommand => $this->order($device, $envelope, $parsed, $context),
                $parsed instanceof BusinessDayOpened => $this->openDay($device, $envelope, $parsed, $context),
                $parsed instanceof DrawerCommand => $this->drawer($device, $envelope, $parsed, $context),
                $parsed instanceof ClockCommand => $this->clock($device, $envelope, $parsed, $context),
                $parsed instanceof TrainingCommand => $this->training($device, $envelope, $parsed, $context),
                default => throw new LogicException('CommandProcessor has no record for '.$parsed::type().'.'),
            };
        } catch (RuleViolation $violation) {
            $problems = $violation instanceof CommandRejected ? $violation->problems : [];
            $this->record($device, $command, $envelope, $parsed, CommandStatus::Rejected, $violation->errorCode(), $violation->getMessage(), $problems);

            return new CommandResult($commandId, $sequence, CommandOutcome::Rejected, $violation->errorCode(), $violation->getMessage(), $problems);
        }

        $written = $write();
        [$revision, $sourceRevision] = $parsed instanceof OrdersMerged ? $written : [$written, null];
        $this->record($device, $command, $envelope, $parsed, CommandStatus::Accepted, orderRevision: $parsed instanceof OrderCommand ? $revision : null, sourceRevision: $sourceRevision);

        if ($parsed instanceof ReceiptRequested && $parsed->email !== null) {
            $this->receiptEmails->queue($device->tenant_id, $parsed->orderId, $envelope->commandId, $parsed->email, $parsed->paymentId);
        }

        return new CommandResult($commandId, $sequence, CommandOutcome::Accepted);
    }

    /**
     * Applies an order command; answers what writes it, which answers the order's revision. A cash payment also goes
     * in the drawer session the reducer filed it to, and a cash refund comes out of it (locked by the context's read).
     *
     * @return Closure(): int
     *
     * @throws RuleViolation
     */
    private function order(Device $device, CommandEnvelope $envelope, OrderCommand $command, DatabaseContext $context): Closure
    {
        $before = $this->orders->lockForUpdate($command->orderId());
        $day = $this->enterDay($device, $command);
        $after = $this->orderReducer->apply($before, $envelope, $command, $context);
        // The device makes the invoice's ID: one another invoice has (any order, any Tenant) cannot be its (B14a).
        if ($command instanceof TaxInvoiceRequested && $this->taxInvoices->taken($command->taxInvoiceId)) {
            throw CommandRejected::because(RejectionCode::TaxInvoiceExists, 'Another tax invoice has that ID.');
        }

        $drawer = null;
        $drawerBefore = null;
        if ($command instanceof PaymentTaken) {
            $payment = $after->payment($command->paymentId);
            $drawerBefore = $payment?->drawerSessionId === null ? null : $this->drawers->lockForUpdate($payment->drawerSessionId);
            $drawer = $drawerBefore === null ? null : $this->drawerReducer->cashTaken($drawerBefore, $envelope, $command);
        }
        if ($command instanceof OrderRefunded || $command instanceof PaymentRefunded) {
            $refund = $after->refund($command->refundId);
            $drawerBefore = $refund?->drawerSessionId === null ? null : $this->drawers->lockForUpdate($refund->drawerSessionId);
            $drawer = $drawerBefore === null ? null : $this->drawerReducer->cashRefunded($drawerBefore, $envelope, $command);
        }

        return function () use ($device, $envelope, $command, $context, $day, $before, $after, $drawer, $drawerBefore): int {
            $day = $this->openedDay($device, $envelope, $command, $context, $day);
            $change = $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::ORDER, $after->id, OrderDocument::toArray($after), $envelope->commandId);
            $this->orders->save($after, $before, $device->tenant_id, $change);
            $this->captures->follow($device->tenant_id, $before, $after, $command, $envelope);
            $this->outbox->record($device->tenant_id, $before, $after, $envelope, $context);
            $this->taxInvoices->follow($device->tenant_id, $before, $after, $command, $envelope);

            if ($drawer !== null && $drawer !== $drawerBefore) {
                $change = $this->feed->append($device->tenant_id, $drawer->outletId, ChangeFeed::DRAWER_SESSION, $drawer->id, DrawerDocument::toArray($drawer), $envelope->commandId);
                $this->drawers->save($drawer, $drawerBefore, $device->tenant_id, $change);
            }

            $this->markIfClosed($device, $day);

            return $after->revision;
        };
    }

    /**
     * Merges two tables' orders: both locked in ID order (a merge the other way round waits, never deadlocks), each
     * saved with its own change on the feed. Answers what writes them, which answers the target's and the source's
     * revisions.
     *
     * @return Closure(): array{0: int, 1: int}
     *
     * @throws RuleViolation
     */
    private function merged(Device $device, CommandEnvelope $envelope, OrdersMerged $command, DatabaseContext $context): Closure
    {
        $locked = [];
        $ids = [$command->orderId, $command->sourceOrderId];
        sort($ids);
        foreach (array_unique($ids) as $id) {
            $locked[$id] = $this->orders->lockForUpdate($id);
        }

        $intoBefore = $locked[$command->orderId];
        $fromBefore = $locked[$command->sourceOrderId];
        [$into, $from] = $this->orderReducer->merge($intoBefore, $fromBefore, $envelope, $command, $context);

        return function () use ($device, $envelope, $context, $intoBefore, $fromBefore, $into, $from): array {
            foreach ([[$from, $fromBefore], [$into, $intoBefore]] as [$after, $before]) {
                $change = $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::ORDER, $after->id, OrderDocument::toArray($after), $envelope->commandId);
                $this->orders->save($after, $before, $device->tenant_id, $change);
            }
            $this->captures->merged($device->tenant_id, $fromBefore, $into);
            $this->outbox->record($device->tenant_id, $intoBefore, $into, $envelope, $context);

            return [$into->revision, $from->revision];
        };
    }

    /**
     * Opens the business day; another device's opening of the same date is a no-op.
     *
     * @return Closure(): void
     *
     * @throws RuleViolation
     */
    private function openDay(Device $device, CommandEnvelope $envelope, BusinessDayOpened $command, DatabaseContext $context): Closure
    {
        $before = $this->days->lockForUpdate($device->outlet_id, $command->businessDate);
        $after = $this->dayReducer->open($before, $envelope, $command, $context);

        return function () use ($device, $envelope, $before, $after): void {
            if ($after !== $before) {
                $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::BUSINESS_DAY, $after->id, BusinessDayDocument::toArray($after), $envelope->commandId);
                $this->days->save($after, $device->tenant_id);
            }
        };
    }

    /**
     * Applies a drawer command, under the session's business day (its date never changes, so it is read first).
     *
     * @return Closure(): void
     *
     * @throws RuleViolation
     */
    private function drawer(Device $device, CommandEnvelope $envelope, DrawerCommand $command, DatabaseContext $context): Closure
    {
        $businessDate = $command instanceof DrawerOpened ? $command->businessDate : $this->drawers->businessDateOf($command->drawerSessionId());
        $day = $businessDate === null ? null : $this->days->lockForShare($device->outlet_id, $businessDate);
        $before = $this->drawers->lockForUpdate($command->drawerSessionId());
        $after = $this->drawerReducer->apply($before, $envelope, $command, $context);

        return function () use ($device, $envelope, $command, $context, $day, $before, $after): void {
            $day = $this->openedDay($device, $envelope, $command, $context, $day);
            $change = $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::DRAWER_SESSION, $after->id, DrawerDocument::toArray($after), $envelope->commandId);
            $this->drawers->save($after, $before, $device->tenant_id, $change);
            $this->markIfClosed($device, $day);
        };
    }

    /**
     * Applies a clock command; clocking out an entry clocked out already is a no-op.
     *
     * @return Closure(): void
     *
     * @throws RuleViolation
     */
    private function clock(Device $device, CommandEnvelope $envelope, ClockCommand $command, DatabaseContext $context): Closure
    {
        $before = $this->clockEntries->lockForUpdate($command->clockEntryId());
        $after = $this->clockReducer->apply($before, $envelope, $command, $context);

        return function () use ($device, $envelope, $before, $after): void {
            if ($after !== $before) {
                $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::CLOCK_ENTRY, $after->id, ClockDocument::toArray($after), $envelope->commandId);
                $this->clockEntries->save($after, $device->tenant_id);
            }
        };
    }

    /**
     * Applies a training command (B15): the session, on the outlet's feed for every device (B15r), and the device's
     * open session on its row. Ending a session ended already is a no-op.
     *
     * @return Closure(): void
     *
     * @throws RuleViolation
     */
    private function training(Device $device, CommandEnvelope $envelope, TrainingCommand $command, DatabaseContext $context): Closure
    {
        $before = $this->trainingSessions->lockForUpdate($command->trainingSessionId());
        $after = $this->trainingReducer->apply($before, $envelope, $command, $context);

        return function () use ($device, $envelope, $before, $after): void {
            if ($after !== $before) {
                $this->feed->append($device->tenant_id, $after->outletId, ChangeFeed::TRAINING_SESSION, $after->id, TrainingDocument::toArray($after), $envelope->commandId);
                $this->trainingSessions->save($after, $device->tenant_id);
            }
        };
    }

    /** The business day a dated command is filed under, share-locked; null when the outlet has none for its date. */
    private function enterDay(Device $device, Command $command): ?BusinessDay
    {
        return $command instanceof DatedCommand ? $this->days->lockForShare($device->outlet_id, $command->businessDate()) : null;
    }

    /**
     * The day a dated command is filed under: the one it found, or else one it opens (flagged), written before the
     * command's own record so the feed has the day first. Null for a command with no date.
     */
    private function openedDay(Device $device, CommandEnvelope $envelope, Command $command, DatabaseContext $context, ?BusinessDay $day): ?BusinessDay
    {
        if ($day !== null || ! $command instanceof DatedCommand) {
            return $day;
        }

        $day = $this->dayReducer->openedByRecord($command->businessDate(), $envelope, $context);
        $this->feed->append($device->tenant_id, $day->outletId, ChangeFeed::BUSINESS_DAY, $day->id, BusinessDayDocument::toArray($day), $envelope->commandId);
        $this->days->save($day, $device->tenant_id);

        return $day;
    }

    /** A record filed under a closed day is in none of its Z-reports yet: the day is due a supplementary one. */
    private function markIfClosed(Device $device, ?BusinessDay $day): void
    {
        if ($day?->isClosed()) {
            $this->zReports->markDue($day, $device->tenant_id);
        }
    }

    /**
     * Keeps the command as sent, but for an email receipt's address, a capture's phone, name and email, and a tax
     * invoice's buyer (PDPA), and moves the device's sequence on to it.
     *
     * @param  array<string, mixed>  $command
     * @param  array<string, string>  $problems
     */
    private function record(
        Device $device,
        array $command,
        ?CommandEnvelope $envelope,
        ?Command $parsed,
        CommandStatus $status,
        ?string $code = null,
        ?string $message = null,
        array $problems = [],
        ?int $orderRevision = null,
        ?int $sourceRevision = null,
    ): void {
        (new DeviceCommand)->forceFill([
            'id' => strtolower((string) $command['command_id']),
            'tenant_id' => $device->tenant_id,
            'device_id' => $device->id,
            'outlet_id' => $device->outlet_id,
            'sequence' => (int) $command['sequence'],
            'type' => $envelope?->type,
            'staff_id' => $envelope?->staffId,
            'occurred_at' => $envelope?->occurredAt,
            'envelope' => TaxInvoiceRequested::withoutBuyer(MemberCaptured::withoutPersonalData(ReceiptRequested::withoutAddress($command))),
            'status' => $status,
            'code' => $code,
            'message' => $message === null ? null : mb_substr($message, 0, 500),
            'problems' => $problems === [] ? null : $problems,
            'order_id' => $parsed instanceof OrderCommand ? $parsed->orderId() : self::orderIdOf($command),
            'order_revision' => $orderRevision,
            // A merge names a second order, the one merged away: its ledger lists the merge too.
            'source_order_id' => $parsed instanceof OrdersMerged ? $parsed->sourceOrderId : null,
            'source_order_revision' => $sourceRevision,
            'received_at' => now(),
        ])->save();

        $device->forceFill(['last_sequence' => (int) $command['sequence']])->save();
    }

    /**
     * The order a malformed command names, when its payload has a well-formed `order_id`: so the order's log lists it.
     *
     * @param  array<string, mixed>  $command
     */
    private static function orderIdOf(array $command): ?string
    {
        $orderId = is_array($command['payload'] ?? null) ? ($command['payload']['order_id'] ?? null) : null;

        return is_string($orderId) && Str::isUuid($orderId) ? strtolower($orderId) : null;
    }
}
