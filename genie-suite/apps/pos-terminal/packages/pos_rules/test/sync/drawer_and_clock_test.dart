import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// What drawer.json and clock.json do not reach: the records a drawer or
/// clock command names, the drawer a cash payment changes besides its order
/// ([recordsAlsoChanged]), and [SyncReducers.apply] routing a `PaymentTaken`
/// by the record it is applied to.
void main() {
  const outletId = '0193a000-0000-7000-8000-000000000001';
  const drawerId = '0193a000-0000-7000-8000-000000000031';

  CommandEnvelope envelope(String type, Map<String, Object?> payload) =>
      CommandEnvelope(
        commandId: '0193b000-0000-7000-8000-00000000c0aa',
        sequence: 30,
        type: type,
        occurredAt: DateTime.utc(2026, 12, 10, 6),
        staffId: '0193a000-0000-7000-8000-000000000101',
        approval: null,
        payload: payload,
      );

  group('recordsOf', () {
    test('names the drawer session a drawer command changes', () {
      expect(
        recordsOf(
          envelope('CashPickedUp', {
            'drawer_session_id': drawerId,
            'amount': 80000,
            'reason': 'Scheduled pickup',
          }),
          outletId: outletId,
        ),
        [const RecordRef(RecordType.drawerSession, drawerId)],
      );
    });

    test('names the clock entry a clock command changes', () {
      const entry = '0193b000-0000-7000-8000-00000000e001';
      expect(
        recordsOf(
          envelope('StaffClockedOut', {'clock_entry_id': entry}),
          outletId: outletId,
        ),
        [const RecordRef(RecordType.clockEntry, entry)],
      );
    });
  });

  group('a payment and the drawer', () {
    final payments = readCases('payments');
    SyncCase named(String name) =>
        payments.firstWhere((syncCase) => syncCase.name == name);

    final cash = named('takes cash for the exact total');
    final mixed = named(
      'mixed tenders: the card takes its part exactly, the cash part is '
      'rounded on its own',
    );

    OrderDocument applied(SyncCase syncCase, Map<String, Object?> context) {
      var order = syncCase.state == null
          ? null
          : RecordDocument.fromJson(RecordType.order, syncCase.state);
      for (final command in syncCase.commands) {
        order = SyncReducers.apply(
          order,
          CommandEnvelope.fromJson(command),
          contextOf(context),
        );
      }
      return order! as OrderDocument;
    }

    CommandEnvelope paymentOf(SyncCase syncCase, String tender) =>
        CommandEnvelope.fromJson(
          syncCase.commands.lastWhere(
            (command) =>
                command['type'] == 'PaymentTaken' &&
                (command['payload']! as Json)['tender'] == tender,
          ),
        );

    test('a cash payment filed to the open drawer names it', () {
      final order = applied(cash, cash.context);
      expect(recordsAlsoChanged(paymentOf(cash, 'cash'), order), [
        const RecordRef(RecordType.drawerSession, drawerId),
      ]);
    });

    test('a cash payment with no drawer open names none', () {
      final order = applied(cash, {...cash.context, 'drawers': <Object?>[]});
      expect(order.payments.single.drawerSessionId, isNull);
      expect(recordsAlsoChanged(paymentOf(cash, 'cash'), order), isEmpty);
    });

    test('a card payment names none', () {
      final order = applied(mixed, mixed.context);
      expect(recordsAlsoChanged(paymentOf(mixed, 'card'), order), isEmpty);
      expect(recordsAlsoChanged(paymentOf(mixed, 'cash'), order), [
        const RecordRef(RecordType.drawerSession, drawerId),
      ]);
    });

    test('a command that is no payment names none', () {
      final order = applied(cash, cash.context);
      expect(
        recordsAlsoChanged(
          envelope('OrderHeld', {'order_id': order.id}),
          order,
        ),
        isEmpty,
      );
    });

    test('SyncReducers.apply routes a PaymentTaken by its record', () {
      final drawerCase = readCases('drawer').firstWhere(
        (syncCase) =>
            syncCase.name ==
            'expected cash with mixed and late payments, counted exact',
      );
      final drawer = RecordDocument.fromJson(
        RecordType.drawerSession,
        drawerCase.state,
      ) as DrawerSessionDocument;
      final payment = paymentOf(cash, 'cash');
      final command = SyncCommand.parse(payment) as PaymentTaken;

      final changed = SyncReducers.apply(
        drawer,
        payment,
        contextOf(cash.context),
      ) as DrawerSessionDocument;
      expect(
        changed.cashSales,
        drawer.cashSales + command.amount + command.rounding,
      );
      expect(changed.revision, drawer.revision + 1);
      expect(changed.expected, drawer.expected + command.amount);

      expect(
        applied(cash, cash.context).payments.single.drawerSessionId,
        drawerId,
        reason: 'on an order, the order reducer files it',
      );
    });
  });
}
