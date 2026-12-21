<?php

declare(strict_types=1);

namespace App\Domain\Sync;

/**
 * What a flag on a record says: something the till did that disagrees with what the server knows. The command was
 * applied all the same (ADR-050: flag, don't refuse, what the till already did to a customer). Flags are for reports;
 * each names the command it came from. The `detail` of each is in resources/contracts/sync/README.md.
 */
enum FlagCode: string
{
    /** A line's item or option was sold at another price than the server's catalogue has (an older catalogue). */
    case PriceDiffers = 'price_differs';
    /** A line's options break the item's modifier rules as the server's catalogue has them. */
    case OptionsInvalid = 'options_invalid';
    /** The item is marked unavailable (86) on the POS at the outlet. */
    case ItemUnavailable = 'item_unavailable';
    /** The item was deactivated: it is no longer on the menu. */
    case ItemInactive = 'item_inactive';
    /** The bill the device showed differs from the server's working of the same lines. */
    case BillDiffers = 'bill_differs';
    /** The staff member who did it has been deactivated. */
    case StaffInactive = 'staff_inactive';
    /** The staff member who did it does not work at the outlet. */
    case StaffNotAtOutlet = 'staff_not_at_outlet';
    /** The approver is unknown, deactivated, or their role does not hold the permission. */
    case ApprovalNotPermitted = 'approval_not_permitted';
    /** Another order of the same counter and business day has the same number. */
    case NumberDuplicate = 'number_duplicate';
    /** A discount was applied with other terms than the server's catalogue has now (an older catalogue). */
    case DiscountDiffers = 'discount_differs';
    /** A discount was applied that the catalogue has deactivated. */
    case DiscountInactive = 'discount_inactive';
    /** A discount was applied on a day of the week it is not offered on, in the outlet's time. */
    case DiscountNotOffered = 'discount_not_offered';
    /** An action that needs a manager's approval came without one, or with an approval for another permission. */
    case ApprovalMissing = 'approval_missing';
    /** A cash payment's rounding, or a cash refund part's, is not the outlet's rounding of its amount. */
    case RoundingDiffers = 'rounding_differs';
    /** The order was completed with payments that settle less than its total: the customer left all the same. */
    case Underpaid = 'underpaid';
    /** The payments settle more than the order's total. */
    case Overpaid = 'overpaid';
    /**
     * The e-receipt token the device made, at completion or with a payment (B10), names another order or payment
     * already: the order or payment has no e-receipt.
     */
    case ReceiptTokenTaken = 'receipt_token_taken';
    /** A payment taken on an order another device had completed: kept, for a refund or a review (B8, B7). */
    case PaymentAfterCompletion = 'payment_after_completion';
    /** A payment taken on an order another device had cancelled or voided: kept, to be refunded (B8). */
    case PaymentOnCancelledOrder = 'payment_on_cancelled_order';
    /** The record names a business day already closed: it goes in a supplementary Z-report (B7). */
    case AfterDayClose = 'after_day_close';
    /** A business day was opened while an earlier one of the outlet was still open. */
    case PreviousDayOpen = 'previous_day_open';
    /** A business day was opened by a sale or drawer command that named it, with no BusinessDayOpened of its own. */
    case DayOpenedByRecord = 'day_opened_by_record';
    /** Cash was taken or paid back at a counter with no open drawer session: no drawer counts it. */
    case CashWithoutDrawer = 'cash_without_drawer';
    /** A drawer was counted short or over with no reason given. */
    case VarianceUnexplained = 'variance_unexplained';
    /** A clock-in for a staff member who has a clock entry open at the outlet already. */
    case AlreadyClockedIn = 'already_clocked_in';
    /** A refund's figures differ from the server's working of its lines' share of the bill. */
    case RefundDiffers = 'refund_differs';
    /** A refund goes back to the order's payments otherwise than the rule's: cash payments first, then the others. */
    case RefundTendersDiffer = 'refund_tenders_differ';
    /** A payment refunded on its own pays back more than the order holds beyond its sale. */
    case RefundBeyondExcess = 'refund_beyond_excess';
    /** An order seated on, or moved to, a table another open order is on: two devices seated it offline. Both kept. */
    case TableOccupied = 'table_occupied';
    /** An order seated on, or moved to, a table the outlet has deactivated (taken off the floor). */
    case TableInactive = 'table_inactive';
    /** An order cancelled with lines the kitchen has: it should have been voided, with a manager's approval. */
    case SentLinesCancelled = 'sent_lines_cancelled';
    /** A split's parts are not the server's working: equal amounts, or a check's amount, bill or line figures (B10). */
    case SplitDiffers = 'split_differs';
    /** A payment names a split part the order's split does not have (none, another split, or a split by amount). */
    case SplitPartUnknown = 'split_part_unknown';
    /** A payment pays more than its split part has left to pay. */
    case SplitPartOverpaid = 'split_part_overpaid';
    /**
     * A payment names a provider (a card type, an e-wallet) that no tender option of the catalogue has, or one of
     * another tender (a card type on an e-wallet payment, any provider on DuitNow QR): kept as sold.
     */
    case ProviderUnknown = 'provider_unknown';
    /** A payment names a tender option the catalogue has deactivated (a device with an older catalogue). */
    case ProviderInactive = 'provider_inactive';
    /** A payment names a tender option switched off at the device's outlet. */
    case ProviderNotOffered = 'provider_not_offered';
}
