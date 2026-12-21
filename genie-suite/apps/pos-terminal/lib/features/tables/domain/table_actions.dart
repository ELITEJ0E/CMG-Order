import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'table_actions.g.dart';

/// Move and merge (slice T9 call 15): each one command to the
/// [OrderBook] (applied here at once, sent on the next sync unless it is
/// practice) with the signed-in staff
/// member. A refusal by the local reducer throws its [CommandRejected] to
/// the caller, with its code (`order_has_payment`,
/// `one_bill_discount_per_order`, `discount_applied_twice`, …).
@Riverpod(keepAlive: true)
class TableActions extends _$TableActions {
  @override
  void build() {}

  /// Moves order [orderId] to table [tableId] (`OrderMoved`); answers the
  /// order, now at its new table. The old table is free.
  Future<OrderDocument> move({
    required String orderId,
    required String tableId,
  }) async {
    final [moved] = await _submit(
      _book,
      OrderMoved(orderId: orderId, tableId: tableId),
    );
    return moved;
  }

  /// Merges order [sourceOrderId] into order [targetOrderId]
  /// (`OrdersMerged`): the target takes the source's lines, rounds,
  /// discounts and guests on one bill, worked out here on the joined lines
  /// and discounts as the reducer joins them; the source is `merged`.
  /// Answers the target. Joined discounts the bill cannot take (two bill
  /// discounts) throw the reducer's [CommandRejected].
  Future<OrderDocument> merge({
    required String sourceOrderId,
    required String targetOrderId,
  }) async {
    final book = _book;
    final row = await ref.read(catalogRepositoryProvider).stored();
    final catalog = row == null ? null : Catalog.tryFromRow(row);
    if (catalog == null) throw StateError('No catalogue yet.');
    final target = await _order(book, targetOrderId);
    final source = await _order(book, sourceOrderId);
    final BillTotals bill;
    try {
      bill = billAfter(
        catalog,
        OrderType.dineIn,
        [...target.lines, ...source.lines],
        [...target.discounts, ...source.discounts],
      );
    } on RuleViolation catch (violation) {
      // Two bill discounts, say: refused as the reducer would refuse it.
      throw CommandRejected.violation(violation);
    }
    final [merged] = await _submit(
      book,
      OrdersMerged(
        orderId: targetOrderId,
        sourceOrderId: sourceOrderId,
        bill: bill,
      ),
    );
    return merged;
  }

  OrderBook get _book =>
      ref.read(orderBookProvider) ??
      (throw StateError('The mode is not read yet.'));

  Future<OrderDocument> _order(OrderBook book, String id) async =>
      await book.read(id) ??
      (throw CommandRejected(RejectionCode.orderNotFound));

  Future<List<OrderDocument>> _submit(OrderBook book, OrderCommand command) {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    return book.submit([command], staffId: staff.id);
  }
}
