import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../sync/support/sync_cases.dart';

/// [RefundCalculator] on refunds.json's orders: the figures a refund carries
/// and where its money goes back, as the reducer checks them.
void main() {
  final cases = readCases('refunds');
  SyncCase named(String start) =>
      cases.firstWhere((syncCase) => syncCase.name.startsWith(start));

  OrderDocument orderOf(SyncCase syncCase) =>
      RecordDocument.fromJson(RecordType.order, syncCase.state)
          as OrderDocument;
  Charges chargesOf(SyncCase syncCase) =>
      contextOf(syncCase.context).outletSettings.charges;
  OrderRefunded refundOf(SyncCase syncCase) =>
      SyncCommand.parse(CommandEnvelope.fromJson(syncCase.commands.last))
          as OrderRefunded;
  Map<String, int> unitsOf(List<RefundedLine> lines) => {
    for (final line in lines) line.lineId: line.quantity,
  };

  final cashSale = named('a whole refund of a cash sale');
  final mixedSale = named('a whole refund of a mixed sale');
  final lineRefund = named('a line refund carries its share');
  final discounted = named('a refund of a discounted sale');

  group('sale', () {
    test('a whole refund is the bill as the customer paid it', () {
      final order = orderOf(cashSale);
      final whole = {
        for (final line in order.lines)
          if (line.status.isCharged) line.id: line.quantity,
      };
      expect(
        RefundCalculator.saleOf(order, chargesOf(cashSale), whole),
        order.bill,
      );
    });

    test('nothing refunded is zero', () {
      final order = orderOf(cashSale);
      expect(
        RefundCalculator.saleOf(order, chargesOf(cashSale), const {}),
        BillTotals.zero,
      );
    });

    test("a line refund is the case's figures, and the rest adds up to the "
        'bill', () {
      final order = orderOf(lineRefund);
      final charges = chargesOf(lineRefund);
      final first = unitsOf(refundOf(lineRefund).lines);
      final firstFigures = RefundCalculator.saleOf(order, charges, first);
      expect(firstFigures, refundOf(lineRefund).bill);

      // The rest, as a second refund after the first.
      final quantities = {
        for (final line in order.lines)
          if (line.status.isCharged) line.id: line.quantity,
      };
      final rest = RefundCalculator.sale(
        order.billAt(charges),
        order.bill,
        quantities,
        {for (final id in quantities.keys) id: first[id] ?? 0},
        quantities,
      );
      expect(rest.total + firstFigures.total, order.bill.total);
      expect(rest.tax + firstFigures.tax, order.bill.tax);
      expect(
        rest.serviceCharge + firstFigures.serviceCharge,
        order.bill.serviceCharge,
      );
      expect(rest.gross + firstFigures.gross, order.bill.gross);
    });

    test('a discounted sale: a line takes its share of the bill discount', () {
      final order = orderOf(discounted);
      final command = refundOf(discounted);
      final figures = RefundCalculator.saleOf(
        order,
        chargesOf(discounted),
        unitsOf(command.lines),
      );
      expect(figures, command.bill);
      expect(figures.discount.isPositive, isTrue);
    });
  });

  group('tenders', () {
    test('a whole mixed refund gives each payment back what it paid', () {
      final order = orderOf(mixedSale);
      final amounts = RefundCalculator.tenders(
        order.bill.total,
        order.payments,
        {for (final payment in order.payments) payment.id: payment.amount},
      );
      expect(amounts, {
        for (final payment in order.payments) payment.id: payment.amount,
      });
    });

    test('a part refund goes back in cash first, then the others', () {
      final order = orderOf(mixedSale);
      final cash = order.payments.firstWhere((p) => p.tender.isCash);
      final card = order.payments.firstWhere((p) => !p.tender.isCash);

      // Cash first, even though the card was not taken first.
      final reordered = [card, cash];
      final left = {cash.id: cash.amount, card.id: card.amount};
      expect(RefundCalculator.tenders(const Money.sen(3000), reordered, left), {
        cash.id: const Money.sen(3000),
      });
      final over = cash.amount + const Money.sen(100);
      expect(RefundCalculator.tenders(over, reordered, left), {
        cash.id: cash.amount,
        card.id: const Money.sen(100),
      });
    });

    test('each payment at most what it has left; none given is left out', () {
      final order = orderOf(mixedSale);
      final cash = order.payments.firstWhere((p) => p.tender.isCash);
      final card = order.payments.firstWhere((p) => !p.tender.isCash);
      expect(
        RefundCalculator.tenders(const Money.sen(500), order.payments, {
          cash.id: Money.zero,
          card.id: card.amount,
        }),
        {card.id: const Money.sen(500)},
      );
    });
  });
}
