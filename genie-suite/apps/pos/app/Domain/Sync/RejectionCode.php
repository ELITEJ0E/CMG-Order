<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * Why a command was refused: only what cannot be applied (ADR-050). Anything the till already did that disagrees with
 * what the server knows is applied and flagged instead (App\Domain\Sync\FlagCode). A refused command still uses its
 * sequence number; the device then takes the server's state for the record from the change feed.
 *
 * B2's rule errors can refuse a command too, with their own codes: `illegal_transition` (a move the order's state
 * machine does not allow, as holding a held order); for a discount (B6), `one_bill_discount_per_order`,
 * `discount_applied_twice` and `discount_not_eligible` (an item discount on a line of another category); and for a
 * split (B10), `split_parts_out_of_range`, `split_amount_not_positive`, `split_amounts_mismatch`,
 * `line_not_on_a_check` and `empty_check`.
 */
enum RejectionCode: string
{
    /** The envelope or the payload is not as its JSON Schema says (resources/contracts/sync); `problems` says where. */
    case InvalidCommand = 'invalid_command';
    /** A command type this server does not know (an app newer than the server). */
    case UnknownCommandType = 'unknown_command_type';
    /** The staff member who did it, or the one who approved it, is no one the Tenant has. */
    case StaffNotFound = 'staff_not_found';
    /** No order with this ID at the device's outlet: unknown, or another outlet's or Tenant's. */
    case OrderNotFound = 'order_not_found';
    /** An order with this ID was opened already. */
    case OrderExists = 'order_exists';
    /** The order is closed (cancelled, completed, voided or refunded): nothing more happens to it here. */
    case OrderClosed = 'order_closed';
    /** The order is held: resume it before changing its ticket. */
    case OrderNotOpen = 'order_not_open';
    /** The order has no line with this ID. */
    case LineNotFound = 'line_not_found';
    /** The order already has a line with this ID. */
    case LineExists = 'line_exists';
    /**
     * The line was sent to the kitchen: an unsent line only is changed, removed or sent (a sent one is voided with
     * LineVoided, B9).
     */
    case LineAlreadySent = 'line_already_sent';
    /** No item with this ID in the Tenant's catalogue, active or not. */
    case ItemNotFound = 'item_not_found';
    /** No discount with this ID in the Tenant's catalogue, active or not. */
    case DiscountNotFound = 'discount_not_found';
    /** The order does not have this discount. */
    case DiscountNotApplied = 'discount_not_applied';
    /** The line has an item discount already: one item discount per line. */
    case LineHasDiscount = 'line_has_discount';
    /**
     * The order holds a payment: its lines, discounts and split are fixed, and it is not cancelled (it is refunded,
     * B8). A payment paid back in whole at the checkout no longer holds it (B10).
     */
    case OrderHasPayment = 'order_has_payment';
    /** The order already has a payment with this ID. */
    case PaymentExists = 'payment_exists';
    /** The order's own receipt or a refund is for a paid order: completed, or refunded in part since. */
    case OrderNotCompleted = 'order_not_completed';
    /** The order has no payment with this ID. */
    case PaymentNotFound = 'payment_not_found';
    /** The order already has a refund with this ID. */
    case RefundExists = 'refund_exists';
    /** More units of a line than are left to refund, or more from a payment than it has left to pay back. */
    case RefundExceedsPaid = 'refund_exceeds_paid';
    /** A refund goes back by the payment's own tender, or in cash: not by another. */
    case RefundTenderInvalid = 'refund_tender_invalid';
    /** No drawer session with this ID at the device's outlet. */
    case DrawerNotFound = 'drawer_not_found';
    /** A drawer session with this ID was opened already. */
    case DrawerExists = 'drawer_exists';
    /** The counter's drawer has a session open already: count it before opening another. */
    case DrawerAlreadyOpen = 'drawer_already_open';
    /** The drawer session was counted and closed: its figures are final (open a new session). */
    case DrawerClosed = 'drawer_closed';
    /** No clock entry with this ID at the device's outlet. */
    case ClockEntryNotFound = 'clock_entry_not_found';
    /** A clock entry with this ID was made already. */
    case ClockEntryExists = 'clock_entry_exists';
    /** No table with this ID at the device's outlet (active or not). */
    case TableNotFound = 'table_not_found';
    /** A table's command (takeaway lines, a move, Print bill, a merge) for an order that is not dine-in. */
    case OrderNotDineIn = 'order_not_dine_in';
    /** The order is at a table: a dine-in order is not held, and one seated already is moved, not seated again. */
    case OrderAtTable = 'order_at_table';
    /** The order already has a kitchen round with this ID. */
    case RoundExists = 'round_exists';
    /** The order has no kitchen round with this ID (B12a's kitchen moves). */
    case RoundNotFound = 'round_not_found';
    /** A void of a line not sent to the kitchen: an unsent line is removed (LinesRemoved), with no approval. */
    case LineNotSent = 'line_not_sent';
    /** The line is voided: it is off the bill and changes no more. */
    case LineVoided = 'line_voided';
    /** A merge of an order into itself. */
    case MergeSameOrder = 'merge_same_order';
    /** The order has no split, or another one: a device does not drop a split it never saw (B10). */
    case SplitNotFound = 'split_not_found';
    /** A member command from a Tenant without the CDP (B11): no member can reach it, so none is kept. */
    case MembersNotOffered = 'members_not_offered';
    /** A member linked, captured or unlinked on a sold order once its closing business day is closed (B11). */
    case MemberWindowClosed = 'member_window_closed';
    /** A member unlinked from an order that has none (B11). */
    case MemberNotLinked = 'member_not_linked';
    /** A tax invoice asked for at an outlet with no supplier that has e-invoicing on (B14a; checked before the order). */
    case TaxInvoicesNotOffered = 'tax_invoices_not_offered';
    /**
     * The order has a tax invoice requested already (one per order from the till), or a merge's source has one, or the
     * invoice's ID is another's (B14a).
     */
    case TaxInvoiceExists = 'tax_invoice_exists';
    /** A training session with this ID was started already (B15). */
    case TrainingSessionExists = 'training_session_exists';
    /** `TrainingStarted` while the device has a training session open: end it first (B15). */
    case TrainingInProgress = 'training_in_progress';
    /** `TrainingEnded` of no training session of the device's (unknown, or another device's) (B15). */
    case TrainingSessionNotFound = 'training_session_not_found';
    /**
     * The counter is in training mode and the command touches something real (a real order, a drawer, the business
     * day), or the command names a training session (B15): practice orders stay on the tablet, and practice and real
     * records never mix (B15r).
     */
    case TrainingMode = 'training_mode';

    public function message(): string
    {
        return match ($this) {
            self::InvalidCommand => 'The command is malformed: `problems` says where.',
            self::UnknownCommandType => 'This server does not know the command type.',
            self::StaffNotFound => 'The staff member is unknown.',
            self::OrderNotFound => 'There is no such order at this outlet.',
            self::OrderExists => 'An order with this ID was opened already.',
            self::OrderClosed => 'The order is closed.',
            self::OrderNotOpen => 'The order is held: resume it first.',
            self::LineNotFound => 'The order has no such line.',
            self::LineExists => 'The order already has a line with this ID.',
            self::LineAlreadySent => 'The line was sent to the kitchen.',
            self::ItemNotFound => 'There is no such item.',
            self::DiscountNotFound => 'There is no such discount.',
            self::DiscountNotApplied => 'The order does not have this discount.',
            self::LineHasDiscount => 'The line has an item discount already.',
            self::OrderHasPayment => 'The order holds a payment: the lines, discounts and split are fixed.',
            self::PaymentExists => 'The order already has a payment with this ID.',
            self::OrderNotCompleted => 'The order is not paid.',
            self::PaymentNotFound => 'The order has no such payment.',
            self::RefundExists => 'The order already has a refund with this ID.',
            self::RefundExceedsPaid => 'The refund is more than is left to refund.',
            self::RefundTenderInvalid => 'A refund goes back by the payment\'s tender, or in cash.',
            self::DrawerNotFound => 'There is no such drawer session at this outlet.',
            self::DrawerExists => 'A drawer session with this ID was opened already.',
            self::DrawerAlreadyOpen => 'The counter has a drawer session open already.',
            self::DrawerClosed => 'The drawer session was counted and closed.',
            self::ClockEntryNotFound => 'There is no such clock entry at this outlet.',
            self::ClockEntryExists => 'A clock entry with this ID was made already.',
            self::TableNotFound => 'There is no such table at this outlet.',
            self::OrderNotDineIn => 'The order is not at a table.',
            self::OrderAtTable => 'The order is at a table.',
            self::RoundExists => 'The order already has a round with this ID.',
            self::RoundNotFound => 'The order has no such round.',
            self::LineNotSent => 'The line was not sent to the kitchen: remove it instead.',
            self::LineVoided => 'The line is voided.',
            self::MergeSameOrder => 'An order is not merged into itself.',
            self::SplitNotFound => 'The order has no such split.',
            self::MembersNotOffered => 'This Tenant has no CDP: an order takes no member.',
            self::MemberWindowClosed => 'The order\'s business day is closed: its member no longer changes.',
            self::MemberNotLinked => 'The order has no member.',
            self::TaxInvoicesNotOffered => 'This outlet issues no tax invoices: it has no supplier with e-invoicing on.',
            self::TaxInvoiceExists => 'The order has a tax invoice requested already.',
            self::TrainingSessionExists => 'A training session with this ID was started already.',
            self::TrainingInProgress => 'The counter is in training mode already: end it first.',
            self::TrainingSessionNotFound => 'There is no such training session on this device.',
            self::TrainingMode => 'The counter is in training mode, or the command names a training session: practice orders stay on the tablet, and practice and real records never mix.',
        };
    }
}
