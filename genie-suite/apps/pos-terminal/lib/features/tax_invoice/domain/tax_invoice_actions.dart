import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_news.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'tax_invoice_actions.g.dart';

/// Which words the toast after a request says (slice T17 call 15).
enum TaxInvoiceAsked {
  /// "Tax invoice requested".
  requested,

  /// "… It is issued once the order is paid." Wins over [offline]: being
  /// online would not bring a number either.
  unpaid,

  /// "… Its number comes when this tablet is back online."
  offline;

  /// The words for a request on [order] (as it now stands), the tablet
  /// [online] or not.
  static TaxInvoiceAsked of(OrderDocument order, {required bool online}) =>
      switch (order.status) {
        OrderStatus.open || OrderStatus.held => unpaid,
        _ when !online => offline,
        _ => requested,
      };
}

/// Asks for a full tax invoice (call 11).
@Riverpod(keepAlive: true)
class TaxInvoiceActions extends _$TaxInvoiceActions {
  @override
  void build() {}

  /// Asks for a full tax invoice for the whole of [order], made out to
  /// [buyer], approved by [approval] (a manager's, for
  /// `issue_tax_invoice`): one `TaxInvoiceRequested` through the order
  /// book, with an invoice ID of its own. An order this tablet does not
  /// hold goes into its store first as the server's [serverJson] (Order
  /// history, as `refundWhole` does), whatever its business day: an
  /// invoice is not a sale. Answers the order as it now stands, and waits
  /// for the invoice's news.
  ///
  /// Throws the [CommandRejected] of the request; in training,
  /// `training_mode` (the server's order is a real one).
  Future<OrderDocument> request({
    required OrderDocument order,
    required Map<String, Object?>? serverJson,
    required TaxInvoiceBuyer buyer,
    required Approval approval,
  }) async {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    final book = ref.read(orderBookProvider);
    if (book == null) throw StateError('The tablet is not paired.');
    if (book is! OutletOrders || order.trainingSessionId != null) {
      throw CommandRejected(RejectionCode.trainingMode);
    }

    var held = await book.read(order.id);
    if (held == null) {
      if (serverJson == null) {
        throw StateError('Order ${order.id} is neither held nor given.');
      }
      held = await book.hold(order.id, serverJson);
      if (held == null) throw StateError('Order ${order.id} did not store.');
    }

    final invoiceId = newId();
    final [requested] = await book.submit(
      [
        TaxInvoiceRequested(
          orderId: held.id,
          taxInvoiceId: invoiceId,
          buyer: buyer,
        ),
      ],
      staffId: staff.id,
      approval: CommandApproval(
        approval.approverId,
        Permission.issueTaxInvoice,
      ),
    );
    ref
        .read(taxInvoiceNewsDeskProvider.notifier)
        .expect(
          invoiceId: invoiceId,
          orderId: requested.id,
          displayNumber: requested.displayNumber,
        );
    return requested;
  }
}
