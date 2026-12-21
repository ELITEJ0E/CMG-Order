import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

/// Records the receipt the customer chose for the paid order [orderId]
/// (the Paid card): a `ReceiptRequested` of [kind], with the address for an
/// email. To the order's [book] directly, not the ticket's queue: the order is
/// completed and off the ticket. Works offline: the server prints nothing
/// and mails the receipt once the command arrives. A practice order's goes
/// nowhere, and it takes no email. With [paymentId], the
/// receipt of that payment alone (a split part's), the order paid or not.
Future<void> requestReceipt(
  OrderBook book, {
  required String orderId,
  required ReceiptKind kind,
  required String staffId,
  String? email,
  String? paymentId,
}) => book.submit([
  ReceiptRequested(
    orderId: orderId,
    kind: kind,
    email: email,
    paymentId: paymentId,
  ),
], staffId: staffId);

/// Records a printed copy for each payer of order [orderId]: the receipt of
/// each of [paymentIds], all of them or none.
Future<void> requestCopies(
  OrderBook book, {
  required String orderId,
  required List<String> paymentIds,
  required String staffId,
}) => book.submit([
  for (final paymentId in paymentIds)
    ReceiptRequested(
      orderId: orderId,
      kind: ReceiptKind.print,
      paymentId: paymentId,
    ),
], staffId: staffId);
