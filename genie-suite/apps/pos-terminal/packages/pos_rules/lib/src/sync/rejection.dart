import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/value_enum.dart';

/// Why a command was refused (`apps/pos/resources/contracts/sync/README.md`,
/// "Refused, or applied and flagged"): only what cannot be applied. Anything
/// else a till did that the server disagrees with is applied and flagged.
///
/// Every code of the README's table, so the app can word each one: the
/// backend's `RejectionCode` and the B2 rule codes a command can be refused
/// with ([RuleViolation.code]: `illegal_transition`,
/// `one_bill_discount_per_order`, `discount_applied_twice`,
/// `discount_not_eligible`, and the split's `split_parts_out_of_range`,
/// `split_amount_not_positive`, `split_amounts_mismatch`,
/// `line_not_on_a_check`, `empty_check`), which the backend throws as their
/// own `RuleViolation`s and answers with the same code.
enum RejectionCode implements ValueEnum {
  invalidCommand(
    'invalid_command',
    'The command is malformed: `problems` says where.',
  ),
  unknownCommandType(
    'unknown_command_type',
    'This server does not know the command type.',
  ),
  staffNotFound('staff_not_found', 'The staff member is unknown.'),
  orderNotFound('order_not_found', 'There is no such order at this outlet.'),
  orderExists('order_exists', 'An order with this ID was opened already.'),
  orderClosed('order_closed', 'The order is closed.'),
  orderNotOpen('order_not_open', 'The order is held: resume it first.'),
  illegalTransition(
    'illegal_transition',
    "The order's state machine does not allow it.",
  ),
  lineNotFound('line_not_found', 'The order has no such line.'),
  lineExists('line_exists', 'The order already has a line with this ID.'),
  lineAlreadySent('line_already_sent', 'The line was sent to the kitchen.'),
  lineNotSent(
    'line_not_sent',
    'The kitchen does not have the line: remove it instead.',
  ),
  lineVoided('line_voided', 'The line is voided.'),
  tableNotFound('table_not_found', 'There is no such table at this outlet.'),
  orderNotDineIn('order_not_dine_in', 'The order is not at a table.'),
  orderAtTable(
    'order_at_table',
    "The order is at a table already, or a table's order cannot be held.",
  ),
  roundExists('round_exists', 'The order has a round with this ID.'),
  roundNotFound('round_not_found', 'The order has no such round.'),
  membersNotOffered(
    'members_not_offered',
    'The Tenant has no CDP: no member can be linked.',
  ),
  memberWindowClosed(
    'member_window_closed',
    "The sale's business day is closed: its member cannot change.",
  ),
  memberNotLinked('member_not_linked', 'The order has no member to unlink.'),
  taxInvoicesNotOffered(
    'tax_invoices_not_offered',
    'This outlet issues no tax invoices: it has no supplier with e-invoicing '
        'on.',
  ),
  taxInvoiceExists(
    'tax_invoice_exists',
    'The order has a tax invoice requested already.',
  ),
  mergeSameOrder('merge_same_order', 'An order cannot merge into itself.'),
  splitNotFound('split_not_found', 'The order does not have this split.'),
  splitPartsOutOfRange(
    'split_parts_out_of_range',
    'The split has too few or too many parts.',
  ),
  splitAmountNotPositive(
    'split_amount_not_positive',
    'A part of the split has no amount.',
  ),
  splitAmountsMismatch(
    'split_amounts_mismatch',
    "The parts do not add up to the order's bill.",
  ),
  lineNotOnACheck('line_not_on_a_check', 'A line of the bill is on no check.'),
  emptyCheck('empty_check', 'A check holds no line.'),
  itemNotFound('item_not_found', 'There is no such item.'),
  discountNotFound('discount_not_found', 'There is no such discount.'),
  discountAppliedTwice(
    'discount_applied_twice',
    'The order has the discount already.',
  ),
  oneBillDiscountPerOrder(
    'one_bill_discount_per_order',
    'The order has a bill discount already.',
  ),
  discountNotEligible(
    'discount_not_eligible',
    'The item discount is for another category.',
  ),
  lineHasDiscount(
    'line_has_discount',
    'The line has an item discount already.',
  ),
  discountNotApplied(
    'discount_not_applied',
    'The order does not have this discount.',
  ),
  orderHasPayment(
    'order_has_payment',
    'The order holds a payment: the lines, discounts and split are fixed.',
  ),
  paymentExists(
    'payment_exists',
    'The order already has a payment with this ID.',
  ),
  orderNotCompleted('order_not_completed', 'The order is not paid.'),
  paymentNotFound('payment_not_found', 'The order has no such payment.'),
  refundExists('refund_exists', 'The order already has a refund with this ID.'),
  refundExceedsPaid(
    'refund_exceeds_paid',
    'The refund is more than is left to refund.',
  ),
  refundTenderInvalid(
    'refund_tender_invalid',
    "A refund goes back by the payment's tender, or in cash.",
  ),
  drawerNotFound(
    'drawer_not_found',
    'There is no such drawer session at this outlet.',
  ),
  drawerExists(
    'drawer_exists',
    'A drawer session with this ID was opened already.',
  ),
  drawerAlreadyOpen(
    'drawer_already_open',
    'The counter has a drawer session open already.',
  ),
  drawerClosed('drawer_closed', 'The drawer session was counted and closed.'),
  clockEntryNotFound(
    'clock_entry_not_found',
    'There is no such clock entry at this outlet.',
  ),
  clockEntryExists(
    'clock_entry_exists',
    'A clock entry with this ID was made already.',
  ),
  trainingSessionExists(
    'training_session_exists',
    'A training session with this ID was started already.',
  ),
  trainingInProgress(
    'training_in_progress',
    'The counter is in training mode already: end it first.',
  ),
  trainingSessionNotFound(
    'training_session_not_found',
    'There is no such training session on this device.',
  ),
  trainingMode(
    'training_mode',
    'The counter is in training mode, or the command names a training '
        'session: practice orders stay on the tablet, and practice and real '
        'records never mix.',
  );

  new(this.value, this.message);

  @override
  final String value;

  /// What it means, in English, for logs (the app words each code itself).
  final String message;
}

/// A command that cannot be applied: its [reason], and for a malformed one
/// ([RejectionCode.invalidCommand]) the [problems] by JSON path
/// (`payload.lines.0.quantity` → what is wrong), every one at once.
///
/// It changes nothing: the reducers throw it before they answer a record.
final class CommandRejected implements Exception {
  new(
    RejectionCode reason, {
    String? message,
    Map<String, String> problems = const {},
  }) : code = reason.value,
       message = message ?? reason.message,
       problems = Map.unmodifiable(problems),
       violation = null;

  /// An [RejectionCode.invalidCommand] with its [problems].
  new malformed(Map<String, String> problems)
    : this(RejectionCode.invalidCommand, problems: problems);

  /// A rule the command breaks ([RuleViolation]): refused with the rule's
  /// code, as the backend answers any `RuleViolation` a reducer throws.
  new violation(RuleViolation this.violation)
    : code = violation.code,
      message = violation.message,
      problems = const {};

  /// The code on the wire, as the server answers it.
  final String code;

  /// For logs: the code's own message, or what the reducer said.
  final String message;

  /// Each JSON path that is wrong, with what is wrong with it; empty unless
  /// the command is malformed.
  final Map<String, String> problems;

  /// The rule broken, when it was one.
  final RuleViolation? violation;

  /// [code] as one of the README's codes; null only for a rule code the
  /// README does not list (none the reducers throw).
  RejectionCode? get reason => RejectionCode.values.tryByValue(code);

  @override
  String toString() =>
      'CommandRejected($code): $message'
      '${problems.isEmpty ? '' : ' $problems'}';
}

/// A command type the contracts have but this app does not apply yet: a later
/// slice ports its reducer (`apps/pos/resources/contracts/sync`, and the
/// deferred list of `test/sync/sync_case_files_test.dart`). Not a refusal:
/// the server knows the type.
final class UnsupportedCommand implements Exception {
  const new(this.type);

  final String type;

  @override
  String toString() => 'UnsupportedCommand: $type is not applied here yet.';
}
