<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Bill\AppliedDiscount;
use App\Domain\Bill\Bill;
use App\Domain\Bill\BillCalculator;
use App\Domain\Kitchen\KitchenStatus;
use App\Domain\Menu\ModifierSelection;
use App\Domain\Menu\ModifierViolation;
use App\Domain\Money\CashRounding;
use App\Domain\Money\Money;
use App\Domain\Order\Commands\BillPrinted;
use App\Domain\Order\Commands\DiscountApplied;
use App\Domain\Order\Commands\DiscountRemoved;
use App\Domain\Order\Commands\LineChanged;
use App\Domain\Order\Commands\LinesAdded;
use App\Domain\Order\Commands\LinesRemoved;
use App\Domain\Order\Commands\LinesTakeawaySet;
use App\Domain\Order\Commands\LineVoided;
use App\Domain\Order\Commands\MemberCaptured;
use App\Domain\Order\Commands\MemberLinked;
use App\Domain\Order\Commands\MemberUnlinked;
use App\Domain\Order\Commands\NewLine;
use App\Domain\Order\Commands\OrderCancelled;
use App\Domain\Order\Commands\OrderCommand;
use App\Domain\Order\Commands\OrderCompleted;
use App\Domain\Order\Commands\OrderHeld;
use App\Domain\Order\Commands\OrderMoved;
use App\Domain\Order\Commands\OrderNoteSet;
use App\Domain\Order\Commands\OrderOpened;
use App\Domain\Order\Commands\OrderRefunded;
use App\Domain\Order\Commands\OrderResumed;
use App\Domain\Order\Commands\OrderSeated;
use App\Domain\Order\Commands\OrdersMerged;
use App\Domain\Order\Commands\OrderVoided;
use App\Domain\Order\Commands\PaymentRefunded;
use App\Domain\Order\Commands\PaymentTaken;
use App\Domain\Order\Commands\ReceiptRequested;
use App\Domain\Order\Commands\RoundSent;
use App\Domain\Order\Commands\RoundStatusSet;
use App\Domain\Order\Commands\RoundUncollected;
use App\Domain\Order\Commands\SplitCleared;
use App\Domain\Order\Commands\SplitSet;
use App\Domain\Order\Commands\TaxInvoiceRequested;
use App\Domain\Payment\Payment;
use App\Domain\Receipt\ReceiptRequest;
use App\Domain\Refund\Refund;
use App\Domain\Refund\RefundCalculator;
use App\Domain\Refund\RefundedLine;
use App\Domain\Refund\RefundKind;
use App\Domain\Refund\RefundPart;
use App\Domain\RuleViolation;
use App\Domain\Split\Check;
use App\Domain\Split\CheckLine;
use App\Domain\Split\LineShare;
use App\Domain\Split\SplitCalculator;
use App\Domain\Staff\Permission;
use App\Domain\State\IllegalTransition;
use App\Domain\Sync\CommandEnvelope;
use App\Domain\Sync\CommandRejected;
use App\Domain\Sync\Flag;
use App\Domain\Sync\FlagCode;
use App\Domain\Sync\RejectionCode;
use App\Domain\Sync\StaffChecks;
use App\Domain\Sync\StaffMember;
use App\Domain\Table\CatalogTable;
use DateTimeImmutable;
use LogicException;

/**
 * Applies a command to an order: the same rules on the device that made it and on the server (ADR-050), held by the
 * shared cases in resources/contracts/sync/cases. It answers the new order, or refuses the command with a
 * RuleViolation (CommandRejected, or B2's IllegalTransition), having changed nothing.
 *
 * It refuses only what it cannot apply: an unknown staff member, an order that is not the outlet's, an order that is
 * closed or held for a ticket change, an illegal move of the order's state, a line, an item, a discount, a payment, a
 * table, a split or a kitchen round that does not exist, the Undo of a round the kitchen has not made, a second bill
 * discount, a change to the lines, discounts or split while the
 * order holds a payment (or a void: it is refunded), a payment, a refund or a kitchen round sent twice, a table's
 * command for an order not at a table, a sent line changed or a voided one touched, a split B2's rules refuse, a refund
 * of an order not paid, and a refund of more than is left to refund or by a tender it cannot go back by. A payment is
 * never refused otherwise: on an order since completed or cancelled it is kept and flagged, as is one naming a split
 * part the order does not have. What the till did that the server disagrees with (a price, an option, an item since
 * taken off, a discount's terms, days or approval, the bill's figures, a split's or a refund's, cash rounding, payments
 * short of the bill or of a part, a refund paid back otherwise than the rule's, a staff member since deactivated, an
 * approver without the permission or no approval, a number already used that business day, a business day already
 * closed, cash taken or paid back with no drawer open at the counter, a table another device seated meanwhile or since
 * taken off the floor, an order cancelled with lines the kitchen has, an e-receipt token taken) is applied and
 * flagged. A kitchen move behind the round's status (another device moved it first) is accepted and changes nothing.
 *
 * Two tables merged are one command over two orders (`merge()`), so it never half-applies.
 *
 * Tax invoices (B14a): an order holds one request from the till (`tax_invoice`: who asked, who approved; never the
 * buyer), on an open, held or sold order not refunded in whole, at an outlet whose supplier issues e-invoices; the
 * server numbers and submits the invoice itself (App\Einvoice\TaxInvoices). A merge's source holding one is refused.
 *
 * Training (B15, B15r): a device in a training session touches no real order, and opens none: refused `training_mode`.
 * Practice orders stay on the tablet, which applies them with its own copy of this reducer, so an `OrderOpened` naming
 * a training session is `training_mode` here, from any device; any later command on a practice order names an order
 * the server never stored (`order_not_found`).
 */
final readonly class OrderReducer
{
    /**
     * @param  Order|null  $order  the order the command names, as the store has it; null when there is none
     *
     * @throws CommandRejected
     * @throws RuleViolation
     */
    public function apply(?Order $order, CommandEnvelope $envelope, OrderCommand $command, OrderContext $context): Order
    {
        $staff = StaffChecks::actor($envelope, $context);
        $flags = StaffChecks::flags($staff, $envelope, $context);

        if ($command instanceof OrdersMerged) {
            throw new LogicException('An OrdersMerged changes two orders: apply it with merge().');
        }

        if ($command instanceof OrderOpened) {
            if ($order !== null) {
                throw CommandRejected::because(RejectionCode::OrderExists);
            }
            if ($command->trainingSessionId !== null) {
                throw CommandRejected::because(RejectionCode::TrainingMode, 'Practice orders stay on the tablet: the server takes no training order.');
            }
            if ($context->terminal()->trainingSessionId !== null) {
                throw CommandRejected::because(RejectionCode::TrainingMode, 'The counter is in training mode: it opens no real order.');
            }

            return $this->open($command, $envelope, $context, $flags);
        }

        $forMember = $command instanceof MemberLinked || $command instanceof MemberCaptured || $command instanceof MemberUnlinked;
        if ($forMember && ! $context->membersOffered()) {
            throw CommandRejected::because(RejectionCode::MembersNotOffered);
        }
        if ($command instanceof TaxInvoiceRequested && ! $context->taxInvoicesOffered()) {
            throw CommandRejected::because(RejectionCode::TaxInvoicesNotOffered);
        }

        if ($order === null || $order->outletId !== $context->terminal()->outletId) {
            throw CommandRejected::because(RejectionCode::OrderNotFound, "There is no order {$command->orderId()} at this outlet.");
        }
        $this->assertMode($order, $context);

        $changed = match (true) {
            $command instanceof ReceiptRequested => $this->receiptRequested($order, $command, $envelope),
            // A full tax invoice: before payment or after, until nothing is left to invoice.
            $command instanceof TaxInvoiceRequested => $this->taxInvoiceRequested($order, $command, $envelope, $flags, $staff),
            // Money the till took: kept whatever another device did to the order meanwhile.
            $command instanceof PaymentTaken => $this->takePayment($order, $command, $envelope, $context, $flags),
            // Money paid back on a paid order, at the checkout or once closed.
            $command instanceof OrderRefunded => $this->refundSale($order, $command, $envelope, $context, $flags, $staff),
            $command instanceof PaymentRefunded => $this->refundPayment($order, $command, $envelope, $context, $flags, $staff),
            // The member the order earns for: on a sold order too, until its closing business day closes.
            $forMember => $this->member($order, $command, $envelope, $context),
            // The kitchen's moves on the Queue: on a sold order too, as a takeaway is paid before it is made.
            $command instanceof RoundStatusSet, $command instanceof RoundUncollected => $this->kitchen($order, $command, $envelope),
            default => $this->change($order, $command, $envelope, $context, $flags, $staff),
        };

        return $changed->with(
            flags: [...$order->flags, ...$flags],
            changedAt: $envelope->occurredAt,
            revision: $order->revision + 1,
        );
    }

    /**
     * A change to an order not yet closed, by `$staff`: its status, or its ticket. Flags are added to `$flags`.
     *
     * @param  list<Flag>  $flags
     */
    private function change(Order $order, OrderCommand $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Held], true)) {
            throw CommandRejected::because(RejectionCode::OrderClosed, "Order {$order->displayNumber} is {$order->status->value}.");
        }

        return match (true) {
            $command instanceof OrderHeld => $this->hold($order, $envelope),
            $command instanceof OrderResumed => $order->with(status: $order->status->transitionTo(OrderStatus::Open), heldAt: null),
            $command instanceof OrderCancelled => $this->cancel($order, $command, $envelope, $context, $flags),
            $command instanceof OrderVoided => $this->void($order, $command, $envelope, $context, $flags, $staff),
            default => $this->changeTicket($this->assertOpen($order), $command, $envelope, $context, $flags, $staff),
        };
    }

    /** A walk-in order put aside. A table's order is not held (the prototype offers Hold for walk-in orders only). */
    private function hold(Order $order, CommandEnvelope $envelope): Order
    {
        if ($order->tableId !== null) {
            throw CommandRejected::because(RejectionCode::OrderAtTable, "Order {$order->displayNumber} is at a table: a table's order is not held.");
        }

        return $order->with(status: $order->status->transitionTo(OrderStatus::Held), heldAt: $envelope->occurredAt);
    }

    /**
     * An open or held order dropped. One with lines the kitchen has (sent or served, not voided) is cancelled all the
     * same, as the till did it, and flagged `sent_lines_cancelled`: it should have been voided with a manager's
     * approval (OrderVoided).
     *
     * @param  list<Flag>  $flags
     */
    private function cancel(Order $order, OrderCancelled $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $this->assertNoPayment($order, 'refund it instead');
        array_push($flags, ...StaffChecks::dayClosed($command->businessDate, $envelope, $context));

        $sent = array_values(array_map(
            fn (OrderLine $line) => $line->id,
            array_filter($order->lines, fn (OrderLine $line) => in_array($line->status, [LineStatus::Sent, LineStatus::Served], true)),
        ));
        if ($sent !== []) {
            $flags[] = new Flag(FlagCode::SentLinesCancelled, ['line_ids' => $sent], $envelope->commandId);
        }

        return $order->with(
            status: $order->status->transitionTo(OrderStatus::Cancelled),
            closedBusinessDate: $command->businessDate,
            cancelReason: $command->reason,
            closedAt: $envelope->occurredAt,
            closedBy: $envelope->staffId,
        );
    }

    /**
     * An unpaid open order closed because the kitchen has it (B8), with the manager's `void_unpaid_order`: without it,
     * flagged. A held order is cancelled, not voided (B2's machine); a paid one is refunded.
     *
     * @param  list<Flag>  $flags
     */
    private function void(Order $order, OrderVoided $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        $this->assertNoPayment($order, 'refund it instead');
        $status = $order->status->transitionTo(OrderStatus::Voided);
        array_push(
            $flags,
            ...StaffChecks::approvalMissing($staff, $envelope, Permission::VoidUnpaidOrder),
            ...StaffChecks::dayClosed($command->businessDate, $envelope, $context),
        );

        return $order->with(
            status: $status,
            closedBusinessDate: $command->businessDate,
            voidReason: $command->reason,
            closedAt: $envelope->occurredAt,
            closedBy: $envelope->staffId,
        );
    }

    /**
     * A change at the till: the note, lines, discounts, the split, kitchen rounds, the table's bill and seat, or
     * completing it.
     * Flags for what the catalogue disagrees with are added to `$flags`. Any change to the bill drops the split: its
     * parts point at the bill as it was (B10).
     *
     * @param  list<Flag>  $flags
     */
    private function changeTicket(Order $order, OrderCommand $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        if ($command instanceof OrderNoteSet) {
            return $order->with(note: $command->note);
        }

        if ($command instanceof OrderCompleted) {
            return $this->complete($order, $command, $envelope, $context, $flags);
        }

        // Commands that leave the bill as it is: a part-paid table still sends, prints and moves, and a paid takeaway
        // sends its round (B12a).
        if ($command instanceof RoundSent) {
            return $this->sendRound($order, $command, $envelope, $context);
        }
        if ($command instanceof BillPrinted) {
            return $this->atTable($order)->with(billPrintedAt: $envelope->occurredAt, billPrintedBy: $envelope->staffId);
        }
        if ($command instanceof OrderMoved) {
            return $this->move($order, $command, $envelope, $context, $flags);
        }

        // The rest change the bill or its split, which a payment has settled (in part): refused, never merged (ADR-050).
        $this->assertNoPayment($order, 'its lines, discounts and split are fixed');

        if ($command instanceof SplitSet) {
            return $this->setSplit($order, $command, $envelope, $context, $flags);
        }
        if ($command instanceof SplitCleared) {
            return $this->clearSplit($order, $command);
        }

        $changed = match (true) {
            $command instanceof LinesAdded => $this->addLines($order, $command, $envelope, $context, $flags),
            $command instanceof LineChanged => $this->changeLine($order, $command, $envelope, $context, $flags),
            $command instanceof LinesRemoved => $this->removeLines($order, $command),
            $command instanceof DiscountApplied => $this->applyDiscount($order, $command, $envelope, $context, $flags, $staff),
            $command instanceof DiscountRemoved => $this->removeDiscount($order, $command),
            $command instanceof LineVoided => $this->voidLine($order, $command, $envelope, $flags, $staff),
            $command instanceof LinesTakeawaySet => $this->setTakeaway($order, $command),
            $command instanceof OrderSeated => $this->seat($order, $command, $envelope, $context, $flags),
            default => throw new LogicException('OrderReducer does not apply '.$command::type().'.'),
        };

        return $this->billed($changed->with(split: null), $command->bill, $envelope, $context, $flags);
    }

    /** @param  list<Flag>  $flags */
    private function open(OrderOpened $command, CommandEnvelope $envelope, OrderContext $context, array $flags): Order
    {
        $terminal = $context->terminal();
        $duplicate = $context->orderNumbered($terminal->counterId, $command->businessDate, $command->number, $command->orderId);

        if ($duplicate !== null) {
            $flags[] = new Flag(FlagCode::NumberDuplicate, ['number' => $command->number, 'order_id' => $duplicate], $envelope->commandId);
        }
        array_push($flags, ...StaffChecks::dayClosed($command->businessDate, $envelope, $context));
        if ($command->tableId !== null) {
            array_push($flags, ...$this->tableFlags($this->table($context, $command->tableId), $command->orderId, $envelope, $context));
        }

        return new Order(
            id: $command->orderId,
            outletId: $terminal->outletId,
            counterId: $terminal->counterId,
            deviceId: $terminal->deviceId,
            type: $command->orderType,
            number: $command->number,
            displayNumber: OrderNumber::format($context->orderNumberPrefix(), $terminal->counterNumber, $command->number),
            businessDate: $command->businessDate,
            closedBusinessDate: null,
            status: OrderStatus::Open,
            note: '',
            lines: [],
            discounts: [],
            payments: [],
            bill: BillTotals::zero(),
            serverBill: BillTotals::zero(),
            flags: $flags,
            cancelReason: null,
            voidReason: null,
            receiptToken: null,
            receipts: [],
            refunds: [],
            split: null,
            member: null,
            taxInvoice: null,
            trainingSessionId: $command->trainingSessionId,
            tableId: $command->tableId,
            guests: $command->guests,
            seatedAt: $command->tableId === null ? null : $envelope->occurredAt,
            rounds: [],
            billPrintedAt: null,
            billPrintedBy: null,
            mergedInto: null,
            openedBy: $envelope->staffId,
            openedAt: $envelope->occurredAt,
            heldAt: null,
            closedAt: null,
            closedBy: null,
            changedAt: $envelope->occurredAt,
            revision: 1,
        );
    }

    /** @param  list<Flag>  $flags */
    private function addLines(Order $order, LinesAdded $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $lines = $order->lines;

        foreach ($command->lines as $new) {
            if ($order->line($new->lineId) !== null) {
                throw CommandRejected::because(RejectionCode::LineExists, "Order {$order->displayNumber} already has a line {$new->lineId}.");
            }

            $item = $this->item($context, $new->itemId);
            [$lines, $lineId] = $this->added($order, $lines, $new->toOrderLine());
            // On the line the order has: a merged line is the one it merged into.
            $flags = [...$flags, ...$this->itemFlags($new, $lineId, $item, $envelope), ...$this->optionFlags($lineId, $new->options, $item, $envelope)];
        }

        return $order->with(lines: $lines);
    }

    /**
     * The lines with `$line` merged into the first like unsent one, or added at the end; and the ID of the line it is in.
     * A line the kitchen has never takes a new unit: rounds only append.
     *
     * @param  list<OrderLine>  $lines
     * @return array{list<OrderLine>, string}
     */
    private function added(Order $order, array $lines, OrderLine $line): array
    {
        if ($order->mergesLines()) {
            foreach ($lines as $index => $existing) {
                if ($existing->status === LineStatus::Unsent && $existing->canMergeWith($line)) {
                    $lines[$index] = $existing->with(quantity: $existing->quantity + $line->quantity);

                    return [$lines, $existing->id];
                }
            }
        }

        return [[...$lines, $line], $line->id];
    }

    /** @param  list<Flag>  $flags */
    private function changeLine(Order $order, LineChanged $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $line = $this->unsentLine($order, $command->lineId);
        $item = $this->item($context, $line->itemId);
        $flags = [...$flags, ...$this->optionFlags($line->id, $command->options, $item, $envelope)];
        $changed = $line->with(quantity: $command->quantity, options: $command->options, note: $command->note, takeaway: $command->takeaway);

        return $order->with(lines: array_map(fn (OrderLine $each) => $each->id === $line->id ? $changed : $each, $order->lines));
    }

    private function removeLines(Order $order, LinesRemoved $command): Order
    {
        foreach ($command->lineIds as $lineId) {
            $this->unsentLine($order, $lineId);
        }

        return $order->with(lines: array_values(array_filter($order->lines, fn (OrderLine $line) => ! in_array($line->id, $command->lineIds, true))));
    }

    /**
     * The order with the device's bill, and the server's working of its lines and discounts (with what each discount
     * takes, and from which line); flagged when the two bills differ. A changed bill is no longer the one printed: the
     * table leaves its Bill state.
     *
     * @param  list<Flag>  $flags
     */
    private function billed(Order $order, BillTotals $sold, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $bill = $this->calculate($order, $context);
        $calculated = BillTotals::of($bill);

        if (! $sold->equals($calculated)) {
            $flags[] = new Flag(FlagCode::BillDiffers, ['sold' => $sold->toArray(), 'calculated' => $calculated->toArray()], $envelope->commandId);
        }

        return $order->with(
            bill: $sold,
            serverBill: $calculated,
            billPrintedAt: null,
            billPrintedBy: null,
            // The bill lists the discounts in the order given.
            discounts: array_map(
                fn (OrderDiscount $discount, AppliedDiscount $applied) => $discount->taking($applied->amount, $applied->lineId),
                $order->discounts,
                $bill->discounts,
            ),
        );
    }

    /** The server's working of the order's lines and discounts, with the outlet's charges now. */
    private function calculate(Order $order, OrderContext $context): Bill
    {
        return (new BillCalculator($context->charges()))->calculate(
            $order->type,
            array_map(fn (OrderLine $line) => $line->toLine(), $order->lines),
            array_map(fn (OrderDiscount $discount) => $discount->toDiscount(), $order->discounts),
        );
    }

    /**
     * The bill split as the device set it (B10), replacing any split: each part's amount fixed now (C8). A check's
     * lines are the order's and on the bill; B2's rules refuse what they cannot split (2 to 6 equal parts, at least 2
     * checks, each line on a check, no empty check), and the parts must add up to the order's bill, each above zero.
     * The device's parts stand; parts other than the server's working (`SplitCalculator::equally`, or `byItem` of the
     * server's bill with the device's weights) are flagged `split_differs`. A split by amount sets no parts.
     *
     * @param  list<Flag>  $flags
     */
    private function setSplit(Order $order, SplitSet $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        foreach ($command->parts as $part) {
            foreach ($part->lines as $share) {
                $line = $order->line($share->lineId)
                    ?? throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$share->lineId}.");
                if ($line->status === LineStatus::Voided) {
                    throw CommandRejected::because(RejectionCode::LineVoided, "Line {$line->id} is voided: it is on no check.");
                }
            }
        }

        $calculated = match ($command->mode) {
            SplitMode::Equal => $this->equalParts($order, $command),
            SplitMode::Item => $this->checks($order, $command, $context),
            SplitMode::Amount => [],
        };
        if ($command->mode !== SplitMode::Amount) {
            SplitCalculator::byAmount($order->bill->total, array_map(fn (SplitPart $part) => $part->amount, $command->parts));
        }

        $sold = array_map(fn (SplitPart $part) => $part->toArray(), $command->parts);
        if ($sold !== $calculated) {
            $flags[] = new Flag(FlagCode::SplitDiffers, ['split_id' => $command->splitId, 'sold' => $sold, 'calculated' => $calculated], $envelope->commandId);
        }

        return $order->with(split: new OrderSplit($command->splitId, $command->mode, $command->parts, $envelope->occurredAt, $envelope->staffId));
    }

    /**
     * The equal parts the server works out of the order's bill: the even share, the last taking the sen left (C8).
     *
     * @return list<array<string, mixed>> as the document writes parts
     */
    private function equalParts(Order $order, SplitSet $command): array
    {
        $amounts = SplitCalculator::equally($order->bill->total, count($command->parts));

        return array_map(
            fn (SplitPart $part, Money $amount) => (new SplitPart($part->id, $amount, [], null))->toArray(),
            $command->parts,
            $amounts,
        );
    }

    /**
     * The checks the server works out of its own bill with the device's weights (B2's `byItem`): each check's amount,
     * bill and line figures, its lines in the order the device gave them.
     *
     * @return list<array<string, mixed>> as the document writes parts
     */
    private function checks(Order $order, SplitSet $command, OrderContext $context): array
    {
        $shares = [];
        foreach ($command->parts as $part) {
            foreach ($part->lines as $line) {
                $shares[] = new LineShare($line->lineId, $part->id, $line->weight);
            }
        }
        $checks = SplitCalculator::byItem($this->calculate($order, $context), array_map(fn (SplitPart $part) => $part->id, $command->parts), $shares);

        return array_map(function (SplitPart $part, Check $check): array {
            $lines = [];
            foreach ($part->lines as $line) {
                $share = array_values(array_filter($check->lines, fn (CheckLine $each) => $each->lineId === $line->lineId))[0];
                $lines[] = new SplitPartLine($line->lineId, $line->weight, $share->gross, $share->discount, $share->net);
            }

            return (new SplitPart(
                $part->id,
                $check->total,
                $lines,
                new BillTotals($check->gross, $check->discount, $check->net, $check->serviceCharge, $check->tax, $check->total),
            ))->toArray();
        }, $command->parts, $checks);
    }

    /**
     * The member the order earns for, linked, captured or taken off (B11): on an open or held order, or on a sold one
     * until its closing business day is closed (the CDP's contract §4: the POS enforces the window). The bill is
     * unchanged. The document keeps no personal data: a capture is only marked.
     */
    private function member(Order $order, MemberLinked|MemberCaptured|MemberUnlinked $command, CommandEnvelope $envelope, OrderContext $context): Order
    {
        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Held], true) && ! $order->status->isSold()) {
            throw CommandRejected::because(RejectionCode::OrderClosed, "Order {$order->displayNumber} is {$order->status->value}.");
        }
        if ($order->status->isSold() && $order->closedBusinessDate !== null && $context->dayClosed($order->closedBusinessDate)) {
            throw CommandRejected::because(RejectionCode::MemberWindowClosed, "Order {$order->displayNumber}'s business day {$order->closedBusinessDate} is closed.");
        }

        if ($command instanceof MemberUnlinked) {
            if ($order->member === null) {
                throw CommandRejected::because(RejectionCode::MemberNotLinked, "Order {$order->displayNumber} has no member.");
            }

            return $order->with(member: null);
        }

        return $order->with(member: new OrderMember(
            memberId: $command instanceof MemberLinked ? $command->memberId : null,
            captured: $command instanceof MemberCaptured,
            commandId: $envelope->commandId,
            linkedAt: $envelope->occurredAt,
            linkedBy: $envelope->staffId,
        ));
    }

    /**
     * A round moved on the Queue (B12a), on an open, held or sold order; a cancelled, voided or merged one is off the
     * board (`order_closed`). Forward only: a move to the round's status or behind it is accepted and changes nothing
     * (another device was there first), a skip is applied. Reaching Ready or Collected serves the round's sent lines (a
     * voided one stays voided). The Undo takes a collected round back to Ready, its lines still served; on a round at
     * Ready it changes nothing, and before Ready it cannot apply (`illegal_transition`). The bill is unchanged.
     */
    private function kitchen(Order $order, RoundStatusSet|RoundUncollected $command, CommandEnvelope $envelope): Order
    {
        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Voided, OrderStatus::Merged], true)) {
            throw CommandRejected::because(RejectionCode::OrderClosed, "Order {$order->displayNumber} is {$order->status->value}.");
        }
        $round = $order->round($command->roundId)
            ?? throw CommandRejected::because(RejectionCode::RoundNotFound, "Order {$order->displayNumber} has no round {$command->roundId}.");

        if ($command instanceof RoundUncollected) {
            if (! $round->status->isServed()) {
                throw IllegalTransition::between($round->status, KitchenStatus::Ready);
            }
            if ($round->status === KitchenStatus::Ready) {
                return $order;
            }

            return $order->with(rounds: $this->replaceRound($order, $round->with(KitchenStatus::Ready, $envelope->occurredAt)));
        }

        if (! $command->status->isAfter($round->status)) {
            return $order;
        }

        $lines = $order->lines;
        if ($command->status->isServed() && ! $round->status->isServed()) {
            $lines = array_map(
                fn (OrderLine $line) => $line->roundId === $round->id && $line->status === LineStatus::Sent ? $line->served() : $line,
                $lines,
            );
        }

        return $order->with(lines: $lines, rounds: $this->replaceRound($order, $round->with($command->status, $envelope->occurredAt)));
    }

    /** @return list<Round> the order's rounds, with `$round` in place of the one of its ID */
    private function replaceRound(Order $order, Round $round): array
    {
        return array_map(fn (Round $each) => $each->id === $round->id ? $round : $each, $order->rounds);
    }

    /** The order's split dropped (Back to full bill, Discard these checks): the one the device names. */
    private function clearSplit(Order $order, SplitCleared $command): Order
    {
        if ($order->split === null || $order->split->id !== $command->splitId) {
            throw CommandRejected::because(RejectionCode::SplitNotFound, "Order {$order->displayNumber} has no split {$command->splitId}.");
        }

        return $order->with(split: null);
    }

    /**
     * A catalogue discount on the order, as the device sold it. What cannot apply is refused: a discount the catalogue
     * never had, the same one twice, a second bill discount, an item discount on a line that is not there, is of
     * another category or has one already. Its eligibility now is flagged.
     *
     * @param  list<Flag>  $flags
     */
    private function applyDiscount(Order $order, DiscountApplied $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        $catalog = $context->discount($command->discountId)
            ?? throw CommandRejected::because(RejectionCode::DiscountNotFound, "There is no discount {$command->discountId}.");
        $discount = $command->terms->toDiscount($command->discountId);

        if ($order->discount($command->discountId) !== null) {
            throw DiscountAppliedTwice::of($command->discountId);
        }

        foreach ($order->discounts as $applied) {
            if ($applied->isBillLevel() && $discount->isBillLevel()) {
                throw TooManyBillDiscounts::of([$applied->discountId, $command->discountId]);
            }
        }

        $lines = $order->lines;
        if ($command->lineId !== null) {
            $line = $order->line($command->lineId)
                ?? throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$command->lineId}.");

            if ($line->status === LineStatus::Voided) {
                throw CommandRejected::because(RejectionCode::LineVoided, "Line {$line->id} is voided.");
            }
            if ($line->categoryId !== $command->terms->categoryId) {
                throw DiscountNotEligible::forLine($discount, $line->toLine());
            }
            if ($line->discountId !== null) {
                throw CommandRejected::because(RejectionCode::LineHasDiscount, "Line {$line->id} has discount {$line->discountId}.");
            }

            $lines = array_map(fn (OrderLine $each) => $each->id === $line->id ? $each->pinnedTo($command->discountId) : $each, $lines);
        }

        $flags = [...$flags, ...$this->discountFlags($command, $catalog, $envelope, $context, $staff)];

        return $order->with(
            lines: $lines,
            discounts: [...$order->discounts, new OrderDiscount($command->discountId, $command->code, $command->name, $command->terms, Money::zero(), null)],
        );
    }

    /**
     * What the server's catalogue says now of a discount the till applied: deactivated, other terms, not offered on
     * the day (in the outlet's time), or applied without the manager's approval it needs (a staff member whose role
     * holds the permission needs none).
     *
     * @return list<Flag>
     */
    private function discountFlags(DiscountApplied $command, CatalogDiscount $catalog, CommandEnvelope $envelope, OrderContext $context, StaffMember $staff): array
    {
        $about = ['discount_id' => $command->discountId];
        $flags = [];

        if (! $catalog->active) {
            $flags[] = new Flag(FlagCode::DiscountInactive, $about, $envelope->commandId);
        }

        if (! $command->terms->equals($catalog->terms)) {
            $flags[] = new Flag(FlagCode::DiscountDiffers, [...$about, 'sold' => $command->terms->toArray(), 'catalog' => $catalog->terms->toArray()], $envelope->commandId);
        }

        $localTime = $envelope->occurredAt->setTimezone($context->timezone());
        if (! $catalog->schedule->isOfferedOn($localTime)) {
            $flags[] = new Flag(FlagCode::DiscountNotOffered, [...$about, 'day' => (int) $localTime->format('N'), 'days' => $catalog->schedule->days], $envelope->commandId);
        }

        $required = $catalog->requiresPermission;
        if ($required !== null) {
            array_push($flags, ...StaffChecks::approvalMissing($staff, $envelope, $required));
        }

        return $flags;
    }

    private function removeDiscount(Order $order, DiscountRemoved $command): Order
    {
        if ($order->discount($command->discountId) === null) {
            throw CommandRejected::because(RejectionCode::DiscountNotApplied, "Order {$order->displayNumber} has no discount {$command->discountId}.");
        }

        return $order->with(
            lines: array_map(fn (OrderLine $line) => $line->discountId === $command->discountId ? $line->pinnedTo(null) : $line, $order->lines),
            discounts: array_values(array_filter($order->discounts, fn (OrderDiscount $discount) => $discount->discountId !== $command->discountId)),
        );
    }

    /**
     * A payment, as the device took it, on the order whatever its state: the money has moved. One on an order another
     * device has since completed or cancelled is kept and flagged, the order's state unchanged, for the Back Office to
     * refund or reconcile (B8, B7); one on a held order is kept as on an open one. Only the same payment twice is
     * refused. Its cash rounding is checked against the outlet's rule and flagged. On a split bill (B10) it names its
     * part: one the order's split does not have, or more than the part has left, is flagged; `part_id` null is the
     * rest paid as one. Its e-receipt token, taken by another order or payment already, is flagged and dropped. Its
     * provider, a code the catalogue's tender options do not offer as the device's outlet has them, is flagged and kept
     * with the name as sold.
     *
     * @param  list<Flag>  $flags
     */
    private function takePayment(Order $order, PaymentTaken $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        if ($order->payment($command->paymentId) !== null) {
            throw CommandRejected::because(RejectionCode::PaymentExists, "Order {$order->displayNumber} has a payment {$command->paymentId}.");
        }

        $rounding = $command->tender->isCash() && $context->cashRounding()
            ? CashRounding::toFiveSen($command->amount)->adjustment
            : Money::zero();

        $settled = $order->settled()->add($command->amount);
        $closed = match ($order->status) {
            OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded => FlagCode::PaymentAfterCompletion,
            OrderStatus::Cancelled, OrderStatus::Voided, OrderStatus::Merged => FlagCode::PaymentOnCancelledOrder,
            OrderStatus::Open, OrderStatus::Held => null,
        };
        if ($closed !== null) {
            $flags[] = new Flag($closed, [
                'payment_id' => $command->paymentId,
                'status' => $order->status->value,
                'total' => $order->bill->total->sen,
                'settled' => $settled->sen,
            ], $envelope->commandId);
        }

        $counterId = $context->terminal()->counterId;
        $drawer = $command->tender->isCash() ? $context->openDrawer($counterId) : null;
        if ($command->tender->isCash() && $drawer === null) {
            $flags[] = new Flag(FlagCode::CashWithoutDrawer, ['payment_id' => $command->paymentId, 'counter_id' => $counterId], $envelope->commandId);
        }
        array_push($flags, ...StaffChecks::dayClosed($command->businessDate, $envelope, $context, ['payment_id' => $command->paymentId]));

        if (! $command->rounding->equals($rounding)) {
            $flags[] = new Flag(FlagCode::RoundingDiffers, [
                'payment_id' => $command->paymentId,
                'sold' => $command->rounding->sen,
                'calculated' => $rounding->sen,
            ], $envelope->commandId);
        }

        if ($command->provider !== null) {
            $flag = $this->providerFlag($command, $context);
            if ($flag !== null) {
                $flags[] = new Flag($flag[0], $flag[1], $envelope->commandId);
            }
        }

        if ($command->partId !== null) {
            $part = $order->split?->part($command->partId);
            $about = ['payment_id' => $command->paymentId, 'part_id' => $command->partId];
            if ($part === null) {
                $flags[] = new Flag(FlagCode::SplitPartUnknown, $about, $envelope->commandId);
            } else {
                $left = $part->amount->subtract($order->partPaid($part->id))->max(Money::zero());
                if ($command->amount->isGreaterThan($left)) {
                    $flags[] = new Flag(FlagCode::SplitPartOverpaid, [...$about, 'amount' => $command->amount->sen, 'left' => $left->sen], $envelope->commandId);
                }
            }
        }

        $token = $command->receiptToken;
        if ($token !== null && $this->receiptTokenTaken($order, $token, $context)) {
            $flags[] = new Flag(FlagCode::ReceiptTokenTaken, ['receipt_token' => $token, 'payment_id' => $command->paymentId], $envelope->commandId);
            $token = null;
        }

        return $order->with(payments: [...$order->payments, new Payment(
            id: $command->paymentId,
            tender: $command->tender,
            amount: $command->amount,
            rounding: $command->rounding,
            received: $command->received,
            offline: $command->offline,
            reason: $command->reason,
            provider: $command->provider,
            providerName: $command->providerName,
            approvalCode: $command->approvalCode,
            traceNumber: $command->traceNumber,
            reference: $command->reference,
            staffId: $envelope->staffId,
            takenAt: $envelope->occurredAt,
            businessDate: $command->businessDate,
            counterId: $counterId,
            drawerSessionId: $drawer,
            partId: $command->partId,
            receiptToken: $token,
        )]);
    }

    /**
     * What is wrong with the provider a payment names, against the catalogue's tender options, or null when nothing:
     * no option has the code, or one of another tender has it; the option is deactivated; the outlet has switched it
     * off. Flagged, never refused: the money has moved (ADR-050 §5). The name is not checked: it is the name as sold.
     *
     * @return array{0: FlagCode, 1: array<string, mixed>}|null
     */
    private function providerFlag(PaymentTaken $command, OrderContext $context): ?array
    {
        $option = $context->tenderOption((string) $command->provider);
        if ($option === null || $option->tender !== $command->tender) {
            return [FlagCode::ProviderUnknown, ['payment_id' => $command->paymentId, 'tender' => $command->tender->value, 'provider' => $command->provider]];
        }
        if (! $option->active) {
            return [FlagCode::ProviderInactive, ['payment_id' => $command->paymentId, 'provider' => $command->provider]];
        }
        if (! $option->offered) {
            return [FlagCode::ProviderNotOffered, ['payment_id' => $command->paymentId, 'provider' => $command->provider]];
        }

        return null;
    }

    /** Whether another order, this order or one of its payments has the e-receipt token already. */
    private function receiptTokenTaken(Order $order, string $token, OrderContext $context): bool
    {
        if ($order->receiptToken === $token || $context->receiptTokenTaken($token, $order->id)) {
            return true;
        }

        foreach ($order->payments as $payment) {
            if ($payment->receiptToken === $token) {
                return true;
            }
        }

        return false;
    }

    /**
     * The order paid and completed, with the device's last bill (checked as every bill is) and its e-receipt token.
     * The money held that does not settle the total (payments less what was paid back at the checkout) is flagged,
     * never refused: the customer has left.
     *
     * @param  list<Flag>  $flags
     */
    private function complete(Order $order, OrderCompleted $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $token = $command->receiptToken;
        if ($this->receiptTokenTaken($order, $token, $context)) {
            $flags[] = new Flag(FlagCode::ReceiptTokenTaken, ['receipt_token' => $token], $envelope->commandId);
            $token = null;
        }

        $billed = $this->billed($order, $command->bill, $envelope, $context, $flags);
        array_push($flags, ...StaffChecks::dayClosed($command->businessDate, $envelope, $context));
        $total = $command->bill->total;
        $settled = $order->settledNet();
        $detail = ['total' => $total->sen, 'settled' => $settled->sen];

        if ($settled->isLessThan($total)) {
            $flags[] = new Flag(FlagCode::Underpaid, [...$detail, 'short' => $total->subtract($settled)->sen], $envelope->commandId);
        } elseif ($settled->isGreaterThan($total)) {
            $flags[] = new Flag(FlagCode::Overpaid, [...$detail, 'over' => $settled->subtract($total)->sen], $envelope->commandId);
        }

        return $billed->with(
            status: $order->status->transitionTo(OrderStatus::Completed),
            closedBusinessDate: $command->businessDate,
            receiptToken: $token,
            closedAt: $envelope->occurredAt,
            closedBy: $envelope->staffId,
        );
    }

    /**
     * Units of a paid order's lines refunded (B8), as the device made the refund. Refused: an order not paid, the same
     * refund twice, a line or payment the order does not have, more units than are left of a line, more from a payment
     * than it has left to pay back, or a tender the payment cannot go back by. The rest is the device's and stands:
     * figures other than the server's working of the lines' share (RefundCalculator::sale), parts other than the
     * rule's (cash first), cash rounding and a missing approval are flagged. Its cash comes out of the counter's open
     * drawer. The order is refunded once every unit is.
     *
     * @param  list<Flag>  $flags
     */
    private function refundSale(Order $order, OrderRefunded $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        if (! in_array($order->status, [OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded], true)) {
            throw CommandRejected::because(RejectionCode::OrderNotCompleted, "Order {$order->displayNumber} is {$order->status->value}: a refund is of a paid order.");
        }
        $this->assertNewRefund($order, $command->refundId);

        // Each charged line's units, and those refunded before this refund and with it.
        $quantities = [];
        foreach ($order->lines as $line) {
            if ($line->status->isCharged()) {
                $quantities[$line->id] = $line->quantity;
            }
        }
        $before = [];
        foreach (array_keys($quantities) as $lineId) {
            $before[$lineId] = $order->refundedUnits((string) $lineId);
        }
        $after = $before;

        foreach ($command->lines as $refunded) {
            if ($order->line($refunded->lineId) === null) {
                throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$refunded->lineId}.");
            }

            $left = ($quantities[$refunded->lineId] ?? 0) - ($before[$refunded->lineId] ?? 0);
            if ($refunded->quantity > $left) {
                throw CommandRejected::because(RejectionCode::RefundExceedsPaid, "Line {$refunded->lineId} has {$left} left to refund, not {$refunded->quantity}.");
            }
            $after[$refunded->lineId] += $refunded->quantity;
        }

        $left = $this->assertParts($order, $command->parts);
        $whole = $after === $quantities;
        $status = $order->status->transitionTo($whole ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded);

        $calculated = RefundCalculator::sale($this->calculate($order, $context), $order->bill, $quantities, $before, $after);
        if (! $command->bill->equals($calculated)) {
            $flags[] = new Flag(FlagCode::RefundDiffers, [
                'refund_id' => $command->refundId,
                'sold' => $command->bill->toArray(),
                'calculated' => $calculated->toArray(),
            ], $envelope->commandId);
        }

        $rule = RefundCalculator::tenders($command->bill->total, $order->payments, $left);
        $sold = [];
        foreach ($command->parts as $part) {
            $sold[$part->paymentId] = $part->amount;
        }
        if (! $this->sameAmounts($sold, $rule)) {
            $flags[] = new Flag(FlagCode::RefundTendersDiffer, [
                'refund_id' => $command->refundId,
                'sold' => $this->amounts($sold),
                'calculated' => $this->amounts($rule),
            ], $envelope->commandId);
        }

        $refund = $this->refund($command->refundId, RefundKind::Sale, $command->lines, $command->bill, $command->parts, $command->reason, $command->businessDate, $envelope, $context, $flags, $staff);

        return $order->with(status: $status, refunds: [...$order->refunds, $refund]);
    }

    /**
     * One payment paid back, with no lines: at the checkout of an open or held order (B10: a split part paid back, and
     * the guest pays again), or money a closed order did not need (B8), such as a payment taken after another device
     * completed or cancelled it. Refused as a sale's refund is. On a closed order, paying back more than it holds
     * beyond its sale is flagged; an open order has settled nothing yet, so there is no excess to measure. The order's
     * state is unchanged.
     *
     * @param  list<Flag>  $flags
     */
    private function refundPayment(Order $order, PaymentRefunded $command, CommandEnvelope $envelope, OrderContext $context, array &$flags, StaffMember $staff): Order
    {
        $this->assertNewRefund($order, $command->refundId);
        $this->assertParts($order, [$command->part]);

        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Held], true)) {
            // What the closed order holds beyond its sale: its payments, less what was paid back, less the sale still owed.
            $owed = match ($order->status) {
                OrderStatus::Cancelled, OrderStatus::Voided, OrderStatus::Merged => Money::zero(),
                default => $order->bill->total->subtract(Money::sum(array_map(
                    fn (Refund $refund) => $refund->bill?->total ?? Money::zero(),
                    $order->refunds,
                )))->max(Money::zero()),
            };
            $excess = $order->settledNet()->subtract($owed)->max(Money::zero());
            if ($command->part->amount->isGreaterThan($excess)) {
                $flags[] = new Flag(FlagCode::RefundBeyondExcess, [
                    'refund_id' => $command->refundId,
                    'payment_id' => $command->part->paymentId,
                    'amount' => $command->part->amount->sen,
                    'excess' => $excess->sen,
                ], $envelope->commandId);
            }
        }

        $refund = $this->refund($command->refundId, RefundKind::Payment, [], null, [$command->part], $command->reason, $command->businessDate, $envelope, $context, $flags, $staff);

        return $order->with(refunds: [...$order->refunds, $refund]);
    }

    /**
     * The refund as made at the device's counter: its cash out of the counter's open drawer, flagged with none open;
     * each cash part's rounding checked against the outlet's rule; without the manager's `refund`, flagged; on a
     * closed business day, flagged.
     *
     * @param  list<RefundedLine>  $lines
     * @param  list<RefundPart>  $parts
     * @param  list<Flag>  $flags
     */
    private function refund(
        string $refundId,
        RefundKind $kind,
        array $lines,
        ?BillTotals $bill,
        array $parts,
        string $reason,
        string $businessDate,
        CommandEnvelope $envelope,
        OrderContext $context,
        array &$flags,
        StaffMember $staff,
    ): Refund {
        foreach ($parts as $part) {
            $rounding = $part->tender->isCash() && $context->cashRounding()
                ? CashRounding::toFiveSen($part->amount)->adjustment
                : Money::zero();

            if (! $part->rounding->equals($rounding)) {
                $flags[] = new Flag(FlagCode::RoundingDiffers, [
                    'refund_id' => $refundId,
                    'payment_id' => $part->paymentId,
                    'sold' => $part->rounding->sen,
                    'calculated' => $rounding->sen,
                ], $envelope->commandId);
            }
        }
        array_push($flags, ...StaffChecks::approvalMissing($staff, $envelope, Permission::Refund));

        $counterId = $context->terminal()->counterId;
        $cash = array_filter($parts, fn (RefundPart $part) => $part->tender->isCash()) !== [];
        $drawer = $cash ? $context->openDrawer($counterId) : null;
        if ($cash && $drawer === null) {
            $flags[] = new Flag(FlagCode::CashWithoutDrawer, ['refund_id' => $refundId, 'counter_id' => $counterId], $envelope->commandId);
        }
        array_push($flags, ...StaffChecks::dayClosed($businessDate, $envelope, $context, ['refund_id' => $refundId]));

        return new Refund(
            id: $refundId,
            kind: $kind,
            lines: $lines,
            bill: $bill,
            parts: $parts,
            reason: $reason,
            staffId: $envelope->staffId,
            approvedBy: $envelope->approval?->staffId,
            refundedAt: $envelope->occurredAt,
            businessDate: $businessDate,
            counterId: $counterId,
            drawerSessionId: $drawer,
            commandId: $envelope->commandId,
        );
    }

    private function assertNewRefund(Order $order, string $refundId): void
    {
        if ($order->refund($refundId) !== null) {
            throw CommandRejected::because(RejectionCode::RefundExists, "Order {$order->displayNumber} has a refund {$refundId}.");
        }
    }

    /**
     * Each part against a payment of the order, by its tender or in cash, and within what it has left to pay back.
     *
     * @param  list<RefundPart>  $parts
     * @return array<string, Money> what each of the order's payments had left to pay back before the refund, by ID
     */
    private function assertParts(Order $order, array $parts): array
    {
        $left = [];
        foreach ($order->payments as $payment) {
            $left[$payment->id] = $order->leftToRefund($payment);
        }

        foreach ($parts as $part) {
            $payment = $order->payment($part->paymentId)
                ?? throw CommandRejected::because(RejectionCode::PaymentNotFound, "Order {$order->displayNumber} has no payment {$part->paymentId}.");

            if ($part->tender !== $payment->tender && ! $part->tender->isCash()) {
                throw CommandRejected::because(RejectionCode::RefundTenderInvalid, "Payment {$payment->id} was {$payment->tender->value}: it goes back by {$payment->tender->value} or in cash, not by {$part->tender->value}.");
            }
            if ($part->amount->isGreaterThan($left[$payment->id])) {
                throw CommandRejected::because(RejectionCode::RefundExceedsPaid, "Payment {$payment->id} has {$left[$payment->id]->sen} sen left to pay back, not {$part->amount->sen}.");
            }
        }

        return $left;
    }

    /**
     * @param  array<string, Money>  $a
     * @param  array<string, Money>  $b
     */
    private function sameAmounts(array $a, array $b): bool
    {
        $sen = fn (array $amounts) => array_map(fn (Money $amount) => $amount->sen, $amounts);
        $a = $sen($a);
        $b = $sen($b);
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /**
     * @param  array<string, Money>  $amounts
     * @return list<array{payment_id: string, amount: int}>
     */
    private function amounts(array $amounts): array
    {
        return array_map(
            fn (string $paymentId, Money $amount) => ['payment_id' => $paymentId, 'amount' => $amount->sen],
            array_keys($amounts),
            array_values($amounts),
        );
    }

    /**
     * A receipt asked for: the order's own, of a paid order only (completed, or refunded since), which is otherwise
     * closed; or one payment's (B10: a split part's), of a payment the order has, whatever its state.
     */
    private function receiptRequested(Order $order, ReceiptRequested $command, CommandEnvelope $envelope): Order
    {
        if ($command->paymentId !== null) {
            if ($order->payment($command->paymentId) === null) {
                throw CommandRejected::because(RejectionCode::PaymentNotFound, "Order {$order->displayNumber} has no payment {$command->paymentId}.");
            }
        } elseif (! in_array($order->status, [OrderStatus::Completed, OrderStatus::PartiallyRefunded, OrderStatus::Refunded], true)) {
            throw CommandRejected::because(RejectionCode::OrderNotCompleted, "Order {$order->displayNumber} is {$order->status->value}: its receipt is for a paid order.");
        }

        return $order->with(receipts: [...$order->receipts, new ReceiptRequest($command->kind, $envelope->staffId, $envelope->occurredAt, $envelope->commandId, $command->paymentId)]);
    }

    /**
     * A full tax invoice asked for (B14a): on an open, held, completed or partly refunded order, once. A cancelled,
     * voided, merged or wholly refunded order has nothing left to invoice (`order_closed`); a second request goes
     * through the Back Office (`tax_invoice_exists`). Not refused after the business day closes: an invoice is not a
     * sale. It needs `issue_tax_invoice`: without it or an approval for it, applied and flagged `approval_missing`.
     * The approver is kept only when the approval is for it.
     *
     * @param  list<Flag>  $flags
     */
    private function taxInvoiceRequested(Order $order, TaxInvoiceRequested $command, CommandEnvelope $envelope, array &$flags, StaffMember $staff): Order
    {
        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Held, OrderStatus::Completed, OrderStatus::PartiallyRefunded], true)) {
            throw CommandRejected::because(RejectionCode::OrderClosed, "Order {$order->displayNumber} is {$order->status->value}: nothing is left to invoice.");
        }
        if ($order->taxInvoice !== null) {
            throw CommandRejected::because(RejectionCode::TaxInvoiceExists, "Order {$order->displayNumber} has a tax invoice requested already.");
        }

        array_push($flags, ...StaffChecks::approvalMissing($staff, $envelope, Permission::IssueTaxInvoice));

        return $order->with(taxInvoice: new OrderTaxInvoice(
            id: $command->taxInvoiceId,
            requestedAt: $envelope->occurredAt,
            requestedBy: $envelope->staffId,
            approvedBy: $envelope->approval?->permission === Permission::IssueTaxInvoice ? $envelope->approval->staffId : null,
        ));
    }

    /**
     * Two tables merged (OrdersMerged): `$from`'s lines (with their IDs, statuses and rounds), rounds and discounts go
     * to `$into`, the second table picked, with the device's bill; `$from` is closed as `merged`. Both must be open
     * table orders with no payment; a line ID both have, the same discount on both or two bill discounts are refused
     * (the device removes one first). The target's guests are summed, it was seated at the earlier time, and the two
     * notes are kept, one per line. Flags (the staff's, the bill's) go on the target. A split on either is dropped: the
     * bill changed (B10).
     *
     * @param  Order|null  $into  the order `order_id` names, as the store has it
     * @param  Order|null  $from  the order `source_order_id` names
     * @return array{0: Order, 1: Order} the target, then the source, after the merge
     *
     * @throws CommandRejected
     * @throws RuleViolation
     */
    public function merge(?Order $into, ?Order $from, CommandEnvelope $envelope, OrdersMerged $command, OrderContext $context): array
    {
        $staff = StaffChecks::actor($envelope, $context);
        $flags = StaffChecks::flags($staff, $envelope, $context);

        if ($command->orderId === $command->sourceOrderId) {
            throw CommandRejected::because(RejectionCode::MergeSameOrder, "Order {$command->orderId} is merged into itself.");
        }

        foreach ([[$into, $command->orderId], [$from, $command->sourceOrderId]] as [$order, $id]) {
            if ($order === null || $order->outletId !== $context->terminal()->outletId) {
                throw CommandRejected::because(RejectionCode::OrderNotFound, "There is no order {$id} at this outlet.");
            }
        }
        assert($into !== null && $from !== null);
        $this->assertMode($into, $context);
        $this->assertMode($from, $context);

        foreach ([$into, $from] as $order) {
            if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Held], true)) {
                throw CommandRejected::because(RejectionCode::OrderClosed, "Order {$order->displayNumber} is {$order->status->value}.");
            }
            $this->atTable($this->assertOpen($order));
            $this->assertNoPayment($order, 'a part-paid table is not merged');
        }
        // One tax invoice per order (B14a): the source's request has nowhere to go; the target's stays.
        if ($from->taxInvoice !== null) {
            throw CommandRejected::because(RejectionCode::TaxInvoiceExists, 'The order being merged has a tax invoice requested.');
        }

        foreach ($from->lines as $line) {
            if ($into->line($line->id) !== null) {
                throw CommandRejected::because(RejectionCode::LineExists, "Order {$into->displayNumber} already has a line {$line->id}.");
            }
        }
        foreach ($from->discounts as $discount) {
            if ($into->discount($discount->discountId) !== null) {
                throw DiscountAppliedTwice::of($discount->discountId);
            }
            foreach ($into->discounts as $applied) {
                if ($applied->isBillLevel() && $discount->isBillLevel()) {
                    throw TooManyBillDiscounts::of([$applied->discountId, $discount->discountId]);
                }
            }
        }

        $rounds = [...$into->rounds, ...$from->rounds];
        // In the order sent; a stable sort keeps the target's first at the same time.
        usort($rounds, fn (Round $a, Round $b) => $a->sentAt <=> $b->sentAt);

        $merged = $into->with(
            lines: [...$into->lines, ...$from->lines],
            discounts: [...$into->discounts, ...$from->discounts],
            rounds: $rounds,
            guests: ($into->guests ?? 0) + ($from->guests ?? 0),
            seatedAt: $this->earlier($into->seatedAt, $from->seatedAt),
            note: implode("\n", array_filter([$into->note, $from->note], fn (string $note) => $note !== '')),
            split: null,
            // One member per order: the target's, else the source's (a capture moves with it).
            member: $into->member ?? $from->member,
        );
        $merged = $this->billed($merged, $command->bill, $envelope, $context, $flags);

        return [
            $merged->with(flags: [...$into->flags, ...$flags], changedAt: $envelope->occurredAt, revision: $into->revision + 1),
            $from->with(
                status: $from->status->transitionTo(OrderStatus::Merged),
                lines: [],
                discounts: [],
                rounds: [],
                split: null,
                member: null,
                bill: BillTotals::zero(),
                serverBill: BillTotals::zero(),
                billPrintedAt: null,
                billPrintedBy: null,
                mergedInto: $into->id,
                closedAt: $envelope->occurredAt,
                closedBy: $envelope->staffId,
                changedAt: $envelope->occurredAt,
                revision: $from->revision + 1,
            ),
        ];
    }

    /**
     * A takeaway ticket seated at a table (`p80-pickt`): the order becomes dine-in in place, with its ID, number and
     * lines, so the service charge now applies. A table another order is on, or one taken off the floor, is flagged.
     *
     * @param  list<Flag>  $flags
     */
    private function seat(Order $order, OrderSeated $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        if ($order->tableId !== null) {
            throw CommandRejected::because(RejectionCode::OrderAtTable, "Order {$order->displayNumber} is at a table already: move it instead.");
        }
        $table = $this->table($context, $command->tableId);
        array_push($flags, ...$this->tableFlags($table, $order->id, $envelope, $context));

        return $order->with(type: OrderType::DineIn, tableId: $table->id, guests: $command->guests, seatedAt: $envelope->occurredAt);
    }

    /**
     * Unsent lines sent to the kitchen as a new round, New on the Queue: a table's (Send), or a takeaway's, with its
     * payment (B12a).
     */
    private function sendRound(Order $order, RoundSent $command, CommandEnvelope $envelope, OrderContext $context): Order
    {
        if ($order->round($command->roundId) !== null) {
            throw CommandRejected::because(RejectionCode::RoundExists, "Order {$order->displayNumber} has a round {$command->roundId}.");
        }

        $lines = $order->lines;
        foreach ($command->lineIds as $lineId) {
            $line = $this->unsentLine($order, $lineId);
            $lines = array_map(fn (OrderLine $each) => $each->id === $line->id ? $each->sent($command->roundId) : $each, $lines);
        }

        return $order->with(
            lines: $lines,
            rounds: [...$order->rounds, new Round(
                $command->roundId,
                $envelope->occurredAt,
                $envelope->staffId,
                $context->terminal()->deviceId,
                KitchenStatus::New,
                $envelope->occurredAt,
            )],
        );
    }

    /**
     * A table's order moved to another table (`go30`): its guests, seating time, rounds and Bill state go with it. A
     * move to its own table changes nothing.
     *
     * @param  list<Flag>  $flags
     */
    private function move(Order $order, OrderMoved $command, CommandEnvelope $envelope, OrderContext $context, array &$flags): Order
    {
        $this->atTable($order);
        if ($command->tableId === $order->tableId) {
            return $order;
        }

        $table = $this->table($context, $command->tableId);
        array_push($flags, ...$this->tableFlags($table, $order->id, $envelope, $context));

        return $order->with(tableId: $table->id);
    }

    /**
     * A line the kitchen has voided, with its reason, off the bill; the item discount pinned to it goes with it (it was
     * for that unit). Without the manager's `void_sent_line`, flagged.
     *
     * @param  list<Flag>  $flags
     */
    private function voidLine(Order $order, LineVoided $command, CommandEnvelope $envelope, array &$flags, StaffMember $staff): Order
    {
        $line = $order->line($command->lineId)
            ?? throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$command->lineId}.");
        if ($line->status === LineStatus::Unsent) {
            throw CommandRejected::because(RejectionCode::LineNotSent, "Line {$line->id} was not sent to the kitchen: remove it instead.");
        }
        $voided = $line->voided($command->reason);
        array_push($flags, ...StaffChecks::approvalMissing($staff, $envelope, Permission::VoidSentLine));

        return $order->with(
            lines: array_map(fn (OrderLine $each) => $each->id === $line->id ? $voided : $each, $order->lines),
            discounts: $line->discountId === null
                ? $order->discounts
                : array_values(array_filter($order->discounts, fn (OrderDiscount $discount) => $discount->discountId !== $line->discountId)),
        );
    }

    /** A table's lines, sent or not, eaten here or taken away; they never merge on it. */
    private function setTakeaway(Order $order, LinesTakeawaySet $command): Order
    {
        $this->atTable($order);
        $lines = $order->lines;

        foreach ($command->lineIds as $lineId) {
            $line = $order->line($lineId)
                ?? throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$lineId}.");
            if ($line->status === LineStatus::Voided) {
                throw CommandRejected::because(RejectionCode::LineVoided, "Line {$lineId} is voided.");
            }
            $lines = array_map(fn (OrderLine $each) => $each->id === $lineId ? $each->withTakeaway($command->takeaway) : $each, $lines);
        }

        return $order->with(lines: $lines);
    }

    /** The order, when it is at a table; else the table's command is refused. */
    private function atTable(Order $order): Order
    {
        if ($order->tableId === null) {
            throw CommandRejected::because(RejectionCode::OrderNotDineIn, "Order {$order->displayNumber} is not at a table.");
        }

        return $order;
    }

    private function table(OrderContext $context, string $tableId): CatalogTable
    {
        return $context->table($tableId)
            ?? throw CommandRejected::because(RejectionCode::TableNotFound, "There is no table {$tableId} at this outlet.");
    }

    /**
     * Flags for a table taken off the floor, or one another open order is on (two devices seated it offline: both
     * kept).
     *
     * @return list<Flag>
     */
    private function tableFlags(CatalogTable $table, string $orderId, CommandEnvelope $envelope, OrderContext $context): array
    {
        $flags = [];
        if (! $table->active) {
            $flags[] = new Flag(FlagCode::TableInactive, ['table_id' => $table->id], $envelope->commandId);
        }

        $other = $context->tableTaken($table->id, $orderId);
        if ($other !== null) {
            $flags[] = new Flag(FlagCode::TableOccupied, ['table_id' => $table->id, 'order_id' => $other], $envelope->commandId);
        }

        return $flags;
    }

    /**
     * Refuses an order not of the device's mode, `training_mode` (B15, B15r): practice and real records never mix. On
     * the server every order is real (practice orders stay on the tablet), so this refuses every order command from a
     * device in training. The comparison stays as the tablet's copy runs it, where it also keeps a practice order to
     * its own open session.
     *
     * @throws CommandRejected
     */
    private function assertMode(Order $order, OrderContext $context): void
    {
        if ($order->trainingSessionId !== $context->terminal()->trainingSessionId) {
            throw CommandRejected::because(RejectionCode::TrainingMode, "The counter is in training mode, or order {$order->displayNumber} is a practice order: practice and real records never mix.");
        }
    }

    private function earlier(?DateTimeImmutable $a, ?DateTimeImmutable $b): ?DateTimeImmutable
    {
        return $a === null || ($b !== null && $b < $a) ? $b : $a;
    }

    private function assertNoPayment(Order $order, string $why): void
    {
        if ($order->holdsPayment()) {
            throw CommandRejected::because(RejectionCode::OrderHasPayment, "Order {$order->displayNumber} holds a payment: {$why}.");
        }
    }

    private function assertOpen(Order $order): Order
    {
        if ($order->status !== OrderStatus::Open) {
            throw CommandRejected::because(RejectionCode::OrderNotOpen, "Order {$order->displayNumber} is held: resume it first.");
        }

        return $order;
    }

    private function unsentLine(Order $order, string $lineId): OrderLine
    {
        $line = $order->line($lineId)
            ?? throw CommandRejected::because(RejectionCode::LineNotFound, "Order {$order->displayNumber} has no line {$lineId}.");

        if ($line->status !== LineStatus::Unsent) {
            throw CommandRejected::because(RejectionCode::LineAlreadySent, "Line {$lineId} was sent to the kitchen.");
        }

        return $line;
    }

    private function item(OrderContext $context, string $itemId): CatalogItem
    {
        return $context->item($itemId)
            ?? throw CommandRejected::because(RejectionCode::ItemNotFound, "There is no item {$itemId}.");
    }

    /** @return list<Flag> */
    private function itemFlags(NewLine $line, string $lineId, CatalogItem $item, CommandEnvelope $envelope): array
    {
        $about = ['line_id' => $lineId, 'item_id' => $item->id];
        $flags = [];

        if (! $item->active) {
            $flags[] = new Flag(FlagCode::ItemInactive, $about, $envelope->commandId);
        } elseif (! $item->availableAtPos) {
            $flags[] = new Flag(FlagCode::ItemUnavailable, $about, $envelope->commandId);
        }

        if (! $line->itemPrice->equals($item->price)) {
            $flags[] = new Flag(FlagCode::PriceDiffers, [...$about, 'option_id' => null, 'sold' => $line->itemPrice->sen, 'catalog' => $item->price->sen], $envelope->commandId);
        }

        return $flags;
    }

    /**
     * Flags for options sold at another price than the catalogue's now, and for a selection its rules refuse.
     *
     * @param  list<SoldOption>  $options
     * @return list<Flag>
     */
    private function optionFlags(string $lineId, array $options, CatalogItem $item, CommandEnvelope $envelope): array
    {
        $flags = [];

        foreach ($options as $option) {
            $price = $item->optionPrice($option->groupId, $option->optionId);

            if ($price !== null && ! $price->equals($option->price)) {
                $flags[] = new Flag(FlagCode::PriceDiffers, [
                    'line_id' => $lineId,
                    'item_id' => $item->id,
                    'option_id' => $option->optionId,
                    'sold' => $option->price->sen,
                    'catalog' => $price->sen,
                ], $envelope->commandId);
            }
        }

        $violations = (new ModifierSelection(array_map(fn (SoldOption $option) => $option->toSelected(), $options)))->validate($item->modifierGroups);

        if ($violations !== []) {
            $flags[] = new Flag(FlagCode::OptionsInvalid, [
                'line_id' => $lineId,
                'item_id' => $item->id,
                'violations' => array_map(fn (ModifierViolation $violation) => [
                    'code' => $violation->code->value,
                    'group_id' => $violation->groupId,
                    'option_id' => $violation->optionId,
                ], $violations),
            ], $envelope->commandId);
        }

        return $flags;
    }
}
