import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';

import '../../helpers/fake_sync_server.dart';
import '../checkout/support/orders.dart';

const _orderId = '0193b000-0000-7000-8000-00000000a001';
const _invoiceId = '0193b000-0000-7000-8000-00000000e401';

OrderDocument _order({String status = 'completed', bool asked = true}) {
  final order = orderOf(status: status);
  return asked
      ? order.copyWith(
          taxInvoice: OrderTaxInvoice(
            id: _invoiceId,
            requestedAt: DateTime.utc(2026, 12, 10, 6),
            requestedBy: '0193a000-0000-7000-8000-000000000101',
            approvedBy: '0193a000-0000-7000-8000-000000000102',
          ),
        )
      : order;
}

OrderDocument _practice(OrderDocument order) =>
    RecordDocument.fromJson(RecordType.order, {
      ...order.toJson(),
      'training_session_id': '0193b000-0000-7000-8000-0000000000f1',
    }) as OrderDocument;

TaxInvoiceDocument _record({
  String id = _invoiceId,
  String status = 'requested',
  String kind = 'invoice',
  String? number,
  String? issuedAt,
  String? problem,
  List<({String code, String target})> errors = const [],
}) => TaxInvoiceDocument.fromJson(
  taxInvoiceJson(
    id: id,
    orderId: _orderId,
    status: status,
    kind: kind,
    number: number,
    issuedAt: issuedAt,
    problem: problem,
    errors: errors,
    viewUrl: number == null ? null : 'https://pos.example.test/i/$id',
  ),
);

TaxInvoiceView? _view({
  OrderDocument? order,
  List<TaxInvoiceDocument> records = const [],
  RefusedTaxInvoice? refused,
  bool pending = false,
  bool online = true,
  bool offered = true,
}) => taxInvoiceViewOf(
  TaxInvoiceInputs(
    order: order ?? _order(),
    records: records,
    refused: refused,
    pending: pending,
    online: online,
    offered: offered,
  ),
);

void main() {
  group('one stage each (call 12)', () {
    test('nothing asked: no view', () {
      expect(_view(order: _order(asked: false)), isNull);
    });

    test('waiting: asked, not sent, offline; then sent, no record yet', () {
      final offline = _view(pending: true, online: false)!;
      expect(offline.stage, TaxInvoiceStage.waiting);
      expect(offline.offline, isTrue);
      expect(offline.invoice, isNull);
      expect(offline.asked, isTrue);
      final online = _view(pending: true)!;
      expect((online.stage, online.offline), (TaxInvoiceStage.waiting, false));
      expect(_view()!.stage, TaxInvoiceStage.waiting);
    });

    test('waiting: requested on a paid order, the number not yet come', () {
      final view = _view(records: [_record()])!;
      expect(view.stage, TaxInvoiceStage.waiting);
      expect(view.invoice?.id, _invoiceId);
    });

    test('unpaid: asked on an open or held order, no record yet, offline '
        'or not', () {
      for (final status in ['open', 'held']) {
        for (final online in [true, false]) {
          final view = _view(
            order: _order(status: status),
            pending: true,
            online: online,
          )!;
          expect((view.stage, view.offline), (TaxInvoiceStage.unpaid, false));
        }
      }
    });

    test('unpaid: requested on an open or held order', () {
      for (final status in ['open', 'held']) {
        expect(
          _view(
            order: _order(status: status),
            records: [_record()],
          )!.stage,
          TaxInvoiceStage.unpaid,
          reason: status,
        );
      }
    });

    test('issued, submitted: issued; with a problem: stuck', () {
      for (final status in ['issued', 'submitted']) {
        final record = _record(status: status, number: 'INV-2026-00418');
        expect(_view(records: [record])!.stage, TaxInvoiceStage.issued);
        final stuck = _record(
          status: status,
          number: 'INV-2026-00418',
          problem: 'not_submitted',
        );
        expect(_view(records: [stuck])!.stage, TaxInvoiceStage.stuck);
      }
    });

    test('valid, its cancel problems ignored', () {
      for (final problem in [null, 'cancel_refused', 'cancel_window_passed']) {
        final view = _view(
          records: [
            _record(
              status: 'valid',
              number: 'INV-2026-00418',
              problem: problem,
            ),
          ],
        )!;
        expect(view.stage, TaxInvoiceStage.valid, reason: problem);
        expect(view.invoice!.number, 'INV-2026-00418');
      }
    });

    test("invalid, with LHDN's codes, each once", () {
      final view = _view(
        records: [
          _record(
            status: 'invalid',
            number: 'INV-2026-00418',
            problem: 'CF321',
            errors: [
              (code: 'CF321', target: 'buyer.tin'),
              (code: 'CF404', target: 'buyer.address.state_code'),
              (code: 'CF321', target: 'buyer.id_value'),
            ],
          ),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.invalid);
      expect(view.errorCodes, ['CF321', 'CF404']);
    });

    test('declined, the reason by its code; an unknown code the general', () {
      for (final (code, reason) in [
        ('already_consolidated', TaxInvoiceReason.consolidated),
        ('general_public_invoice_issued', TaxInvoiceReason.generalPublic),
        ('invoice_exists', TaxInvoiceReason.exists),
        ('something_new', TaxInvoiceReason.general),
      ]) {
        final view = _view(
          records: [_record(status: 'declined', problem: code)],
        )!;
        expect((view.stage, view.reason), (TaxInvoiceStage.declined, reason));
      }
    });

    test('withdrawn: its record, or the order cancelled or voided before '
        'issue', () {
      expect(
        _view(records: [_record(status: 'withdrawn')])!.reason,
        TaxInvoiceReason.cancelled,
      );
      for (final status in ['cancelled', 'voided']) {
        for (final records in [
          <TaxInvoiceDocument>[],
          [_record()],
        ]) {
          final view = _view(
            order: _order(status: status),
            records: records,
          )!;
          expect(
            (view.stage, view.reason),
            (TaxInvoiceStage.withdrawn, TaxInvoiceReason.cancelled),
          );
        }
      }
    });

    test('cancelled: no invoice stands, the newest cancelled', () {
      final view = _view(
        records: [
          _record(
            status: 'cancelled',
            number: 'INV-2026-00418',
            issuedAt: '2026-12-10T06:40:00.000Z',
          ),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.cancelled);
      expect(view.invoice!.number, 'INV-2026-00418');
    });

    test('credited: a credit note stands against the newest', () {
      final view = _view(
        records: [
          _record(
            status: 'valid',
            number: 'INV-2026-00418',
            issuedAt: '2026-12-10T06:40:00.000Z',
          ),
          _record(
            id: 'cn-1',
            kind: 'credit_note',
            status: 'valid',
            number: 'CN-2026-00002',
            issuedAt: '2026-12-14T02:00:00.000Z',
          ),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.credited);
      expect(view.invoice!.number, 'INV-2026-00418');
      expect([for (final note in view.older) note.number], ['CN-2026-00002']);
    });

    test('refused: the reason, Ask again where the form may open again', () {
      final order = _order(asked: false);
      final refused = _view(
        order: order,
        refused: (code: 'order_closed', taxInvoiceId: _invoiceId),
      )!;
      expect(refused.stage, TaxInvoiceStage.refused);
      expect(refused.reason, TaxInvoiceReason.nothingLeft);
      expect(refused.asked, isFalse);
      expect(refused.askAgain, isTrue);

      final notOffered = _view(
        order: order,
        refused: (code: 'tax_invoices_not_offered', taxInvoiceId: _invoiceId),
        offered: false,
      )!;
      expect(notOffered.reason, TaxInvoiceReason.notOffered);
      expect(notOffered.askAgain, isFalse);
      final offeredAgain = _view(
        order: order,
        refused: (code: 'tax_invoices_not_offered', taxInvoiceId: _invoiceId),
      )!;
      expect(offeredAgain.askAgain, isTrue, reason: 'offered again');

      final closed = _view(
        order: _order(status: 'refunded', asked: false),
        refused: (code: 'something_new', taxInvoiceId: _invoiceId),
      )!;
      expect(closed.reason, TaxInvoiceReason.general);
      expect(closed.askAgain, isFalse, reason: 'nothing left to invoice');
      expect(
        _view(
          order: order,
          refused: (code: 'order_closed', taxInvoiceId: _invoiceId),
          offered: false,
        )!.askAgain,
        isFalse,
      );
    });

    test('refused, then asked again and waiting: the new request shows', () {
      final view = _view(
        pending: true,
        refused: (code: 'order_closed', taxInvoiceId: 'older'),
      )!;
      expect(view.stage, TaxInvoiceStage.waiting);
    });

    test("another till asked first: its invoice, not this till's refusal", () {
      final view = _view(
        records: [_record(id: 'theirs', status: 'issued', number: 'INV-1')],
        refused: (code: 'tax_invoice_exists', taxInvoiceId: 'mine'),
      )!;
      expect(view.stage, TaxInvoiceStage.issued);
      expect(view.invoice!.id, 'theirs');
    });
  });

  group('re-issued (B14c)', () {
    test('after a cancellation: the new one, the cancelled one older', () {
      final view = _view(
        records: [
          _record(
            status: 'cancelled',
            number: 'INV-2026-00418',
            issuedAt: '2026-12-10T06:40:00.000Z',
          ),
          _record(
            id: 'reissued',
            status: 'issued',
            number: 'INV-2026-00431',
            issuedAt: '2026-12-11T03:00:00.000Z',
          ),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.issued);
      expect(view.invoice!.number, 'INV-2026-00431');
      expect([for (final old in view.older) old.number], ['INV-2026-00418']);
    });

    test('after a credit note: the new one; the note and the credited one '
        'older, newest first', () {
      final view = _view(
        records: [
          _record(
            status: 'valid',
            number: 'INV-2026-00418',
            issuedAt: '2026-12-10T06:40:00.000Z',
          ),
          _record(
            id: 'rn-1',
            kind: 'refund_note',
            status: 'valid',
            number: 'RN-2026-00007',
            issuedAt: '2026-12-12T02:00:00.000Z',
          ),
          _record(
            id: 'cn-1',
            kind: 'credit_note',
            status: 'valid',
            number: 'CN-2026-00002',
            issuedAt: '2026-12-14T02:00:00.000Z',
          ),
          _record(
            id: 'reissued',
            status: 'valid',
            number: 'INV-2026-00502',
            issuedAt: '2026-12-14T02:05:00.000Z',
          ),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.valid);
      expect(view.invoice!.number, 'INV-2026-00502');
      expect(
        [for (final old in view.older) old.number],
        ['CN-2026-00002', 'RN-2026-00007', 'INV-2026-00418'],
      );
    });

    test("the till's request declined invoice_exists: the re-issued one", () {
      final view = _view(
        records: [
          _record(
            id: 'reissued',
            status: 'valid',
            number: 'INV-2026-00502',
            issuedAt: '2026-12-14T02:05:00.000Z',
          ),
          _record(status: 'declined', problem: 'invoice_exists'),
        ],
      )!;
      expect(view.stage, TaxInvoiceStage.valid);
      expect(view.invoice!.id, 'reissued');
    });
  });

  test("Order history's served records sit under the store's", () {
    final served = [
      _record(),
      _record(id: 'rn-1', kind: 'refund_note', status: 'valid', number: 'RN-1'),
    ];
    final inputs = TaxInvoiceInputs(
      order: null,
      records: [_record(status: 'valid', number: 'INV-2026-00418')],
      refused: null,
      pending: false,
      online: true,
      offered: true,
    ).withServed(served, given: _order());
    expect(inputs.order!.id, _orderId);
    expect(
      [for (final record in inputs.records) record.id],
      ['rn-1', _invoiceId],
    );
    expect(inputs.records.last.status, TaxInvoiceStatus.valid);
    expect(taxInvoiceViewOf(inputs)!.stage, TaxInvoiceStage.valid);
  });

  group('guard: taxInvoiceEntryOf over every order status (call 1)', () {
    final asked = _view()!;
    for (final status in OrderStatus.values) {
      final invoiceable = invoiceableStatuses.contains(status);
      for (final offered in [true, false]) {
        test('${status.value}, offered $offered', () {
          final order = _order(status: status.value, asked: false);
          expect(
            taxInvoiceEntryOf(order, view: null, offered: offered),
            invoiceable && offered
                ? TaxInvoiceEntry.form
                : TaxInvoiceEntry.hidden,
          );
          // Asked for, or refused: the sheet, offered or not.
          expect(
            taxInvoiceEntryOf(order, view: asked, offered: offered),
            TaxInvoiceEntry.status,
          );
          // A practice order, before anything else.
          for (final view in [null, asked]) {
            expect(
              taxInvoiceEntryOf(_practice(order), view: view, offered: offered),
              TaxInvoiceEntry.practice,
            );
          }
        });
      }
    }

    test("the invoiceable statuses are the reducer's", () {
      expect(invoiceableStatuses, {
        OrderStatus.open,
        OrderStatus.held,
        OrderStatus.completed,
        OrderStatus.partiallyRefunded,
      });
    });
  });

  test(
    'the line above RM 10,000: above, not at it, and only with the form',
    () {
      final above = orderOf(status: 'completed', total: 1000001);
      final at = orderOf(status: 'completed', total: 1000000);
      expect(taxInvoiceSuggested(above, TaxInvoiceEntry.form), isTrue);
      expect(taxInvoiceSuggested(at, TaxInvoiceEntry.form), isFalse);
      for (final entry in [
        TaxInvoiceEntry.status,
        TaxInvoiceEntry.hidden,
        TaxInvoiceEntry.practice,
      ]) {
        expect(taxInvoiceSuggested(above, entry), isFalse);
      }
    },
  );
}
