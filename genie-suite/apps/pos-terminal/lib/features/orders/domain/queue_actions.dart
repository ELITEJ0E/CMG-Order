import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'queue_actions.g.dart';

/// The Queue's moves (slice T15a call 8): each one command to the
/// [OrderBook], applied here at once and sent on the next sync (a practice
/// order's is not), by the signed-in
/// staff member. No PIN and no confirmation. They work offline, on another
/// till's order too. An order voided meanwhile throws the local reducer's
/// [CommandRejected] (`order_closed`, `round_not_found`).
@Riverpod(keepAlive: true)
class QueueActions extends _$QueueActions {
  @override
  void build() {}

  /// Moves [card]'s round forward to [status] (`RoundStatusSet`). A round
  /// another till has moved as far already stays as it is.
  Future<void> move(QueueCard card, RoundStatus status) => _submit(
    RoundStatusSet(
      orderId: card.orderId,
      roundId: card.roundId,
      status: status,
    ),
  );

  /// The Undo after Collected: [card]'s round back to Ready
  /// (`RoundUncollected`), its wait starting again.
  Future<void> undoCollected(QueueCard card) =>
      _submit(RoundUncollected(orderId: card.orderId, roundId: card.roundId));

  Future<void> _submit(OrderCommand command) async {
    final staff = ref.read(signedInStaffProvider);
    if (staff == null) throw StateError('No one is signed in.');
    final book = ref.read(orderBookProvider);
    if (book == null) throw StateError('The mode is not read yet.');
    await book.submit([command], staffId: staff.id);
  }
}
