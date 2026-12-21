import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';

import '../../helpers/api_container.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

Map<String, Object?> _item({
  String status = 'completed',
  String type = 'dine_in',
  List<String> tenders = const ['card', 'cash'],
}) => {
  'id': '0193b000-0000-7000-8000-000000000418',
  'number': 418,
  'display_number': 'T1-0418',
  'type': type,
  'status': status,
  'business_date': '2026-12-10',
  'counter_id': '0193a5c0-0000-7000-8000-0000000000f1',
  'table_name': 'T7',
  'opened_at': '2026-12-10T06:24:00.000000Z',
  'closed_at': '2026-12-10T06:41:00.000000Z',
  'total': 5142,
  'paid': 5142,
  'refunded': 0,
  'tenders': tenders,
  'items': [
    {'name': 'Café Latte', 'quantity': 2},
    {'name': 'Chocolate Lava Cake', 'quantity': 1},
  ],
  'flags': 0,
};

void main() {
  const query = HistoryQuery(
    businessDate: '2026-12-10',
    statuses: [OrderStatus.partiallyRefunded, OrderStatus.refunded],
    search: 'latte',
  );

  late List<RequestOptions> requests;

  OrderHistoryRepository repository(
    ResponseBody Function(RequestOptions) respond,
  ) {
    final harness = ApiHarness(respond: respond);
    requests = harness.adapter.requests;
    return harness.container.read(orderHistoryRepositoryProvider);
  }

  Future<Object> failure(Future<Object?> Function() call) async {
    try {
      await call();
    } on Object catch (failure) {
      return failure;
    }
    fail('No failure');
  }

  test('a page: the filters as query parameters, the rows read, the next '
      'cursor', () async {
    final page = await repository(
      (_) => jsonBody(200, {
        'orders': [_item()],
        'next_cursor': 'abc',
      }),
    ).page(query, cursor: 'xyz', limit: 100);

    final sent = requests.single;
    expect(sent.method, 'GET');
    expect(sent.uri.path, endsWith('/orders'));
    expect(sent.uri.queryParameters, {
      'business_date': '2026-12-10',
      'status': 'partially_refunded,refunded',
      'q': 'latte',
      'limit': '100',
      'cursor': 'xyz',
    });

    expect(page.nextCursor, 'abc');
    final row = page.rows.single;
    expect(row.id, '0193b000-0000-7000-8000-000000000418');
    expect(row.displayNumber, 'T1-0418');
    expect(row.type, OrderType.dineIn);
    expect(row.status, OrderStatus.completed);
    expect(row.tag, HistoryStatus.paid);
    expect(row.tableName, 'T7');
    expect(row.openedAt, DateTime.utc(2026, 12, 10, 6, 24));
    expect(row.time, row.openedAt);
    expect(row.closedAt, DateTime.utc(2026, 12, 10, 6, 41));
    expect(row.total, const Money.sen(5142));
    expect(row.tenders, [Tender.card, Tender.cash]);
    expect(
      row.itemsLine((item) => '${item.quantity}× ${item.name}'),
      '2× Café Latte, 1× Chocolate Lava Cake',
    );
  });

  test('the first page with no search sends no q and no cursor', () async {
    await repository(
      (_) => jsonBody(200, {'orders': <Object?>[], 'next_cursor': null}),
    ).page(
      const HistoryQuery(
        businessDate: '2026-12-10',
        statuses: [OrderStatus.completed],
      ),
    );
    expect(requests.single.uri.queryParameters, {
      'business_date': '2026-12-10',
      'status': 'completed',
      'limit': '50',
    });
  });

  test('a row this app cannot read is a bad response', () async {
    for (final item in [
      _item(status: 'archived'),
      _item(type: 'drive_thru'),
      _item(tenders: ['cheque']),
      {..._item(), 'opened_at': 'yesterday'},
    ]) {
      final got = await failure(
        () => repository(
          (_) => jsonBody(200, {
            'orders': [item],
            'next_cursor': null,
          }),
        ).page(query),
      );
      expect(got, isA<HistoryFailed>());
      expect((got as HistoryFailed).failure, isA<ApiBadResponse>());
    }
  });

  test('no answer is offline; 404 is not found; any other problem is '
      'failed with it', () async {
    expect(
      await failure(() => repository(unreachable).page(query)),
      isA<HistoryOffline>(),
    );
    expect(
      await failure(() => repository(unreachable).detail('x')),
      isA<HistoryOffline>(),
    );
    expect(
      await failure(
        () => repository((_) => problemBody(404, 'not_found')).detail('x'),
      ),
      isA<HistoryNotFound>(),
    );
    final got = await failure(
      () =>
          repository((_) => problemBody(503, 'service_unavailable'))
              .page(query),
    );
    expect(got, isA<HistoryFailed>());
    final problem = (got as HistoryFailed).failure as ApiProblem;
    expect(problem.status, 503);
  });

  test("the detail: the server's order, as JSON and read", () async {
    final till = Till();
    await till.pairAndSync();
    final orderId = await till.payOrder(tenders: [Tender.card]);
    await till.sync();

    final detail = await till.container
        .read(orderHistoryRepositoryProvider)
        .detail(orderId);
    expect(till.server.detailReads, [orderId]);
    expect(detail.json, till.server.orders[orderId]);
    expect(detail.document.id, orderId);
    expect(detail.document.status, OrderStatus.completed);
    expect(detail.document.payments.single.tender, Tender.card);
    expect(detail.taxInvoices, isEmpty);
  });

  test("the detail: the server's tax invoices and notes of the order, one "
      'this app cannot read left out (T17)', () async {
    final till = Till();
    await till.pairAndSync();
    final orderId = await till.payOrder(tenders: [Tender.card]);
    final otherId = await till.payOrder(tenders: [Tender.card]);
    await till.sync();
    till.server
      ..putTaxInvoice(
        taxInvoiceJson(
          id: 'inv-1',
          orderId: orderId,
          status: 'valid',
          number: 'INV-2026-00418',
          total: 5142,
          issuedAt: '2026-12-10T06:40:00.000Z',
          validatedAt: '2026-12-10T06:42:00.000Z',
          viewUrl: 'https://pos.example.test/i/abc',
          validationUrl: 'https://myinvois.example.test/abc/share/def',
          problem: 'cancel_refused',
        ),
      )
      ..putTaxInvoice(
        taxInvoiceJson(
          id: 'rn-1',
          orderId: orderId,
          kind: 'refund_note',
          refundId: 'refund-1',
          status: 'issued',
          number: 'RN-2026-00007',
        ),
      )
      ..putTaxInvoice(
        taxInvoiceJson(id: 'odd', orderId: orderId, status: 'disputed'),
      )
      ..putTaxInvoice(taxInvoiceJson(id: 'inv-2', orderId: otherId));

    final detail = await till.container
        .read(orderHistoryRepositoryProvider)
        .detail(orderId);
    expect(
      [for (final invoice in detail.taxInvoices) invoice.id],
      ['inv-1', 'rn-1'],
    );
    final [invoice, note] = detail.taxInvoices;
    expect(invoice.status, TaxInvoiceStatus.valid);
    expect(invoice.number, 'INV-2026-00418');
    expect(invoice.viewUrl, 'https://pos.example.test/i/abc');
    expect(
      invoice.validationUrl,
      'https://myinvois.example.test/abc/share/def',
    );
    expect(invoice.problem?.code, 'cancel_refused');
    expect(note.kind, TaxInvoiceKind.refundNote);
    expect(note.refundId, 'refund-1');
  });
}
