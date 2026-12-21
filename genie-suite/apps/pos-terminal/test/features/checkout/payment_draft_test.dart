import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';

import 'support/orders.dart';

const _payment = '0193b000-0000-7000-8000-00000000d001';
const _combo = '0193a000-0000-7000-8000-000000000201';
const _visa = TenderOption(code: 'visa', label: 'Visa');
const _grabPay = TenderOption(code: 'grabpay', label: 'GrabPay');

void main() {
  final order = orderOf(
    lines: [
      lineJson(id: '0193b000-0000-7000-8000-00000000b001', categoryId: _combo),
    ],
    total: 10727,
  );

  PaymentTaken take(
    PaymentDraft draft, {
    OrderDocument? on,
    bool cashRounding = true,
  }) {
    final command = draft.toCommand(
      on ?? order,
      paymentId: _payment,
      cashRounding: cashRounding,
      businessDate: '2026-12-10',
    );
    // What the reducer reads: the payload as sent parses back the same.
    expect(
      PaymentTaken.fromPayload(command.toPayload()).toPayload(),
      command.toPayload(),
    );
    return command;
  }

  group('cash', () {
    test('settles what is left, rounded to 5 sen, with the cash received', () {
      final cash = take(const CashDraft(received: Money.sen(12000)));
      expect(cash.tender, Tender.cash);
      expect(cash.amount, const Money.sen(10727));
      expect(cash.rounding, const Money.sen(-2));
      expect(cash.received, const Money.sen(12000));
      expect(cash.offline, isFalse);
      expect(cash.reason, isNull);
      expect(cash.provider, isNull);
      expect(cash.partId, isNull);
      expect(cash.receiptToken, isNull);
      expect(cash.businessDate, '2026-12-10');
      expect(cash.orderId, order.id);
      expect(cash.paymentId, _payment);
    });

    test('with no rounding when the outlet does not round', () {
      final cash = take(
        const CashDraft(received: Money.sen(12000)),
        cashRounding: false,
      );
      expect(cash.rounding, Money.zero);
    });

    test('only what the payments have not settled', () {
      final paid = orderOf(
        lines: order.lines
            .map((l) => lineJson(id: l.id, categoryId: _combo))
            .toList(),
        total: 10727,
        payments: [
          paymentJson(id: '0193b000-0000-7000-8000-00000000d009', amount: 5000),
        ],
      );
      final cash = take(const CashDraft(received: Money.sen(6000)), on: paid);
      expect(cash.amount, const Money.sen(5727));
      expect(cash.rounding, const Money.sen(-2));
    });
  });

  group('recorded from a slip', () {
    test('a card: its type, approval code and trace number, exact', () {
      final card = take(
        const RecordedDraft(
          tender: Tender.card,
          provider: _visa,
          approvalCode: ' A10422 ',
          traceNumber: '000318',
          reference: 'ignored',
        ),
      );
      expect(card.amount, const Money.sen(10727));
      expect(card.rounding, Money.zero);
      expect(card.received, isNull);
      expect(card.offline, isFalse);
      expect(card.reason, isNull);
      expect(card.provider, 'visa');
      expect(card.providerName, 'Visa');
      expect(card.approvalCode, 'A10422');
      expect(card.traceNumber, '000318');
      expect(card.reference, isNull);
    });

    test('DuitNow QR: the reference only', () {
      final duitNow = take(
        const RecordedDraft(
          tender: Tender.duitNow,
          provider: _visa,
          reference: '2026113000418',
        ),
      );
      expect(duitNow.tender, Tender.duitNow);
      expect(duitNow.provider, isNull);
      expect(duitNow.providerName, isNull);
      expect(duitNow.approvalCode, isNull);
      expect(duitNow.reference, '2026113000418');
    });

    test('an e-wallet: the provider and the reference', () {
      final eWallet = take(
        const RecordedDraft(
          tender: Tender.eWallet,
          provider: _grabPay,
          reference: 'GP-1',
          approvalCode: 'ignored',
        ),
      );
      expect(eWallet.provider, 'grabpay');
      expect(eWallet.providerName, 'GrabPay');
      expect(eWallet.reference, 'GP-1');
      expect(eWallet.approvalCode, isNull);
      expect(eWallet.traceNumber, isNull);
    });

    test('an empty field is null, never ""', () {
      final card = take(
        const RecordedDraft(
          tender: Tender.card,
          approvalCode: 'A1',
          traceNumber: '   ',
        ),
      );
      expect(card.provider, isNull);
      expect(card.providerName, isNull);
      expect(card.traceNumber, isNull);
    });
  });

  group('offline', () {
    test('a card, with its reason; offline only from the Offline draft', () {
      final card = take(
        const OfflineDraft(
          kind: OfflineKind.card,
          reason: 'Card terminal offline',
          provider: _visa,
          approvalCode: 'A10422',
          traceNumber: '000318',
        ),
      );
      expect(card.tender, Tender.card);
      expect(card.offline, isTrue);
      expect(card.reason, 'Card terminal offline');
      expect(card.provider, 'visa');
      expect(card.providerName, 'Visa');
    });

    test('an e-wallet, its slip optional', () {
      final eWallet = take(
        const OfflineDraft(kind: OfflineKind.eWallet, reason: 'Network outage'),
      );
      expect(eWallet.tender, Tender.eWallet);
      expect(eWallet.offline, isTrue);
      expect(eWallet.provider, isNull);
      expect(eWallet.reference, isNull);
    });
  });

  group('a part of a split', () {
    const part = '0193b000-0000-7000-8000-00000000c001';
    const token = '0123456789abcdef0123456789abcdef';

    PaymentTaken takePart(PaymentDraft draft, {String? partId = part}) {
      final command = draft.toCommand(
        order,
        paymentId: _payment,
        cashRounding: true,
        businessDate: '2026-12-10',
        amount: const Money.sen(5363),
        partId: partId,
        receiptToken: token,
      );
      expect(
        PaymentTaken.fromPayload(command.toPayload()).toPayload(),
        command.toPayload(),
      );
      return command;
    }

    test('in cash: its amount and the rounding on it, its part and token', () {
      final cash = takePart(const CashDraft(received: Money.sen(6000)));
      expect(cash.amount, const Money.sen(5363));
      expect(cash.rounding, const Money.sen(2));
      expect(cash.received, const Money.sen(6000));
      expect(cash.partId, part);
      expect(cash.receiptToken, token);
    });

    test('by card, on the terminal or offline', () {
      for (final draft in const [
        RecordedDraft(tender: Tender.card, provider: _visa, approvalCode: 'A1'),
        OfflineDraft(kind: OfflineKind.card, reason: 'Terminal offline'),
      ]) {
        final card = takePart(draft);
        expect(card.amount, const Money.sen(5363));
        expect(card.rounding, Money.zero);
        expect(card.partId, part);
        expect(card.receiptToken, token);
      }
    });

    test('by amount: no part, and still its own token', () {
      final cash = takePart(
        const CashDraft(received: Money.sen(6000)),
        partId: null,
      );
      expect(cash.partId, isNull);
      expect(cash.receiptToken, token);
    });
  });
}
