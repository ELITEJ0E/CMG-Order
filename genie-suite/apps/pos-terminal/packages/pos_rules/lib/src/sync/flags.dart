import 'package:pos_rules/src/value_enum.dart';

/// What a flag on a record says: something the till did that disagrees with
/// what the server knows. The command was applied all the same (ADR-050).
/// The `detail` of each is in the sync README's table.
enum FlagCode implements ValueEnum {
  /// An item or option sold at another price than the catalogue's now.
  priceDiffers('price_differs'),

  /// The options break the item's modifier rules now.
  optionsInvalid('options_invalid'),

  /// The item is off the POS at the outlet.
  itemUnavailable('item_unavailable'),

  /// The item was taken off the menu.
  itemInactive('item_inactive'),

  /// The device's bill is not the server's working of the lines.
  billDiffers('bill_differs'),

  /// The staff member was deactivated.
  staffInactive('staff_inactive'),

  /// The staff member does not work at the outlet.
  staffNotAtOutlet('staff_not_at_outlet'),

  /// The approver is unknown, deactivated, or their role lacks the
  /// permission.
  approvalNotPermitted('approval_not_permitted'),

  /// Another order of the counter has the number on the same business day.
  numberDuplicate('number_duplicate'),

  /// A discount sold on other terms than the catalogue's now.
  discountDiffers('discount_differs'),

  /// The discount was deactivated.
  discountInactive('discount_inactive'),

  /// Applied on a day its schedule does not offer it.
  discountNotOffered('discount_not_offered'),

  /// Done by a staff member without the permission, and no approval for it.
  approvalMissing('approval_missing'),

  /// A cash payment or refund part rounded otherwise than the outlet's rule.
  roundingDiffers('rounding_differs'),

  /// Completed with payments short of the bill's total.
  underpaid('underpaid'),

  /// Completed with payments over the total.
  overpaid('overpaid'),

  /// Another order or payment has the e-receipt token; it keeps none.
  receiptTokenTaken('receipt_token_taken'),

  /// A payment on an order another device had completed.
  paymentAfterCompletion('payment_after_completion'),

  /// A payment on an order another device had cancelled or voided.
  paymentOnCancelledOrder('payment_on_cancelled_order'),

  /// Filed under a business day already closed.
  afterDayClose('after_day_close'),

  /// A business day opened while an earlier one is still open.
  previousDayOpen('previous_day_open'),

  /// A business day the server opened for a record that named it.
  dayOpenedByRecord('day_opened_by_record'),

  /// Cash taken or paid back at a counter with no drawer session open.
  cashWithoutDrawer('cash_without_drawer'),

  /// A drawer counted off with no reason.
  varianceUnexplained('variance_unexplained'),

  /// Clocked in while an earlier entry of the staff member is open.
  alreadyClockedIn('already_clocked_in'),

  /// A refund's figures differ from the server's working.
  refundDiffers('refund_differs'),

  /// A refund goes back to the payments otherwise than the rule's.
  refundTendersDiffer('refund_tenders_differ'),

  /// A payment refunded on its own pays back more than the order holds
  /// beyond its sale.
  refundBeyondExcess('refund_beyond_excess'),

  /// Seated at, or moved to, a table another open order is on.
  tableOccupied('table_occupied'),

  /// Seated at, or moved to, a table taken off the floor.
  tableInactive('table_inactive'),

  /// A cancel of an order whose lines the kitchen has.
  sentLinesCancelled('sent_lines_cancelled'),

  /// A split's parts are not the server's working.
  splitDiffers('split_differs'),

  /// A payment names a part the order's split does not have.
  splitPartUnknown('split_part_unknown'),

  /// A payment over what its part has left to pay.
  splitPartOverpaid('split_part_overpaid'),

  /// A payment names a provider no tender option has, or one of another
  /// tender (a card type on an e-wallet payment, any provider on DuitNow
  /// QR): kept as sold (B4b).
  providerUnknown('provider_unknown'),

  /// A payment names a tender option since deactivated (an older catalogue).
  providerInactive('provider_inactive'),

  /// A payment names a tender option switched off at the device's outlet.
  providerNotOffered('provider_not_offered');

  new(this.value);

  @override
  final String value;
}

/// One flag on a record (an order, a business day, a drawer session, a clock
/// entry): its [code], what it is about ([detail], JSON as the README gives
/// it by code) and the command it came from.
///
/// [code] is the wire string, not a [FlagCode], so a document from a newer
/// server with a flag this app does not know yet still reads and writes back
/// whole; [knownCode] is the [FlagCode], or null for such a flag.
final class Flag {
  /// A flag the reducers raise.
  new(FlagCode code, Map<String, Object?> detail, this.commandId)
    : code = code.value,
      detail = Map.unmodifiable(detail);

  /// A flag as a document has it, whatever its code.
  new raw({
    required this.code,
    required Map<String, Object?> detail,
    required this.commandId,
  }) : detail = Map.unmodifiable(detail);

  final String code;
  final Map<String, Object?> detail;
  final String commandId;

  FlagCode? get knownCode => FlagCode.values.tryByValue(code);

  Map<String, Object?> toJson() => {
    'code': code,
    'detail': detail,
    'command_id': commandId,
  };

  @override
  String toString() => 'Flag($code, $detail)';
}
