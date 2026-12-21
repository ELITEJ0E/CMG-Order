import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/domain/order_detail.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/till.dart';

final _open = BusinessDayOpen(DateTime(2026, 12, 10));

HistoryRow _rowOf(OrderDocument order, {String? tableName}) => HistoryRow(
  id: order.id,
  displayNumber: order.displayNumber,
  type: order.type,
  status: order.status,
  tableName: tableName,
  openedAt: order.openedAt,
  closedAt: order.closedAt,
  total: order.bill.total,
  tenders: const [],
  items: const [],
);

void main() {
  late Till till;
  final charges = testCatalog().charges;

  Future<OrderDocument> paid({
    int quantity = 1,
    List<Tender> tenders = const [Tender.cash],
  }) async {
    final id = await till.payOrder(quantity: quantity, tenders: tenders);
    return (await till.records.read(RecordRef(RecordType.order, id)))!
        as OrderDocument;
  }

  OutletSettings settings() => OutletSettings(
    charges: charges,
    orderNumberPrefix: 'T',
    cashRounding: true,
    timezone: 'Asia/Kuala_Lumpur',
  );

  setUp(() async {
    till = Till();
    await till.pairAndSync();
  });

  group('the ledger (call 6)', () {
    test('a cash takeaway sale: its lines at unit price × quantity, the '
        'subtotal, no service charge, SST, the rounding and the total with '
        'it', () async {
      final order = await paid(quantity: 3);
      final ledger = OrderLedger.of(order, charges);
      final line = order.lines.single;
      expect(ledger.items, [
        LedgerItem(name: line.name, quantity: 3, amount: line.unitPrice * 3),
      ]);
      expect(ledger.subtotal, order.bill.gross);
      expect(ledger.discounts, isEmpty);
      expect(ledger.serviceCharge, isNull);
      expect(ledger.serviceChargeRate, Rate.basisPoints(1000));
      expect(ledger.tax, order.bill.tax);
      expect(ledger.taxRate, Rate.basisPoints(600));
      expect(order.rounding.isZero, isFalse, reason: 'the fixture rounds');
      expect(ledger.rounding, order.rounding);
      expect(ledger.total, order.bill.total + order.rounding);
    });

    test('a card sale has no rounding row; a voided line is left out; a '
        'discount by its name; a service charge when charged', () async {
      final order = await paid(tenders: [Tender.card]);
      final line = order.lines.single;
      final changed = order.copyWith(
        lines: [
          line,
          OrderLine(
            id: 'voided',
            itemId: line.itemId,
            itemCode: line.itemCode,
            categoryId: line.categoryId,
            name: 'Teh Tarik',
            itemPrice: const Money.sen(350),
            quantity: 1,
            status: LineStatus.voided,
          ),
        ],
        discounts: [
          const OrderDiscount(
            discountId: 'd1',
            code: 'STAFF',
            name: 'Staff 10%',
            terms: DiscountTerms(level: DiscountLevel.bill),
            taken: Money.sen(441),
            lineId: null,
          ),
        ],
        bill: const BillTotals(
          gross: Money.sen(4410),
          discount: Money.sen(441),
          net: Money.sen(3969),
          serviceCharge: Money.sen(397),
          tax: Money.sen(262),
          total: Money.sen(4628),
        ),
      );
      final ledger = OrderLedger.of(changed, charges);
      expect([for (final item in ledger.items) item.name], [line.name]);
      expect(ledger.discounts, [
        const LedgerDiscount(name: 'Staff 10%', amount: Money.sen(441)),
      ]);
      expect(ledger.serviceCharge, const Money.sen(397));
      expect(ledger.rounding, isNull);
      expect(ledger.total, const Money.sen(4628));
    });
  });

  group('the context line (call 6)', () {
    test('paid: the tenders distinct in payment order, at when it was '
        'paid; the table from the row', () async {
      final order = await paid(
        tenders: [Tender.card, Tender.cash, Tender.card],
      );
      final context = OrderContext.of(order, _rowOf(order, tableName: 'T7'));
      expect(context.status, OrderStatus.completed);
      expect(context.tenders, [Tender.card, Tender.cash]);
      expect(context.at, order.closedAt);
      expect(context.type, OrderType.takeaway);
      expect(context.tableName, 'T7');
      expect(context.ordered, isFalse);
    });

    test('refunded and part refunded: paid by, at when it was opened; '
        'voided and cancelled: ordered at', () async {
      final order = await paid();
      for (final (status, ordered) in [
        (OrderStatus.refunded, false),
        (OrderStatus.partiallyRefunded, false),
        (OrderStatus.voided, true),
        (OrderStatus.cancelled, true),
      ]) {
        final changed = order.copyWith(
          status: status,
          payments: ordered ? const [] : null,
        );
        final context = OrderContext.of(changed, _rowOf(changed));
        expect(context.status, status);
        expect(context.at, order.openedAt);
        expect(context.ordered, ordered);
        expect(context.tenders, ordered ? isEmpty : [Tender.cash]);
      }
    });
  });

  group('the refund note (call 18)', () {
    test('one tender each, and mixed with and without cash', () async {
      Future<RefundNote?> note(List<Tender> tenders) async => RefundNote.of(
        RefundPlan.whole(await paid(tenders: tenders), settings()),
      );
      expect(await note([Tender.cash]), RefundNote.cash);
      expect(await note([Tender.card]), RefundNote.card);
      expect(await note([Tender.duitNow]), RefundNote.duitNow);
      expect(await note([Tender.eWallet]), RefundNote.eWallet);
      expect(await note([Tender.card, Tender.cash]), RefundNote.mixedWithCash);
      expect(
        await note([Tender.card, Tender.eWallet]),
        RefundNote.mixedWithoutCash,
      );
    });

    test("the plan's parts name only what is left: a mixed order whose "
        'cash is refunded already reads card', () async {
      final order = await paid(
        quantity: 2,
        tenders: [Tender.card, Tender.cash],
      );
      final cash = order.payments.firstWhere((p) => p.tender.isCash);
      final cashBack = order.copyWith(
        status: OrderStatus.partiallyRefunded,
        refunds: [
          Refund(
            id: 'r1',
            kind: RefundKind.sale,
            lines: [RefundedLine(order.lines.single.id, 1)],
            bill: null,
            parts: [
              RefundPart(
                paymentId: cash.id,
                tender: Tender.cash,
                amount: cash.amount,
                rounding: Money.zero,
              ),
            ],
            reason: 'Wrong order',
            staffId: cashierId,
            approvedBy: managerId,
            refundedAt: DateTime.utc(2026, 12, 10, 6, 40),
            businessDate: '2026-12-10',
            counterId: order.counterId,
            drawerSessionId: null,
            commandId: 'c1',
          ),
        ],
      );
      final plan = RefundPlan.whole(cashBack, settings());
      expect(plan.tenders, [Tender.card]);
      expect(RefundNote.of(plan), RefundNote.card);
    });
  });

  group('who may refund (calls 8 and 9)', () {
    test('paid or part refunded with something left, in real mode, the day '
        'open', () async {
      final order = await paid();
      expect(
        refundabilityOf(order, _open, trainingSessionId: null),
        Refundability.allowed,
      );
      expect(
        refundabilityOf(
          order.copyWith(status: OrderStatus.partiallyRefunded),
          _open,
          trainingSessionId: null,
        ).canRefund,
        isTrue,
      );
    });

    test('refunded, voided, cancelled or nothing left: none; training: '
        'hidden; the day closed: the note', () async {
      final order = await paid();
      for (final status in [
        OrderStatus.refunded,
        OrderStatus.voided,
        OrderStatus.cancelled,
      ]) {
        expect(
          refundabilityOf(
            order.copyWith(status: status),
            _open,
            trainingSessionId: null,
          ),
          Refundability.none,
        );
      }
      expect(
        refundabilityOf(
          order.copyWith(payments: const []),
          _open,
          trainingSessionId: null,
        ),
        Refundability.none,
      );
      // A real order in training, a practice one outside it or of
      // another session (T16b call 12): hidden.
      expect(
        refundabilityOf(order, _open, trainingSessionId: 'session-1'),
        Refundability.training,
      );
      final practice = RecordDocument.fromJson(RecordType.order, {
        ...order.toJson(),
        'training_session_id': 'session-1',
      }) as OrderDocument;
      expect(
        refundabilityOf(practice, _open, trainingSessionId: null),
        Refundability.training,
      );
      expect(
        refundabilityOf(practice, _open, trainingSessionId: 'session-2'),
        Refundability.training,
      );
      expect(
        refundabilityOf(practice, _open, trainingSessionId: 'session-1'),
        Refundability.allowed,
      );
      expect(
        refundabilityOf(
          order,
          BusinessDayClosed(
            closed: DateTime(2026, 12, 10),
            next: DateTime(2026, 12, 11),
          ),
          trainingSessionId: null,
        ),
        Refundability.dayClosed,
      );
    });
  });
}
