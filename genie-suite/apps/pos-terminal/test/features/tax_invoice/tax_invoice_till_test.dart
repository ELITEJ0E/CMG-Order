import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/logging/app_log.dart';
import 'package:pos_terminal/features/checkout/domain/receipt_token.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_actions.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_news.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/tax_invoices.dart';
import '../../helpers/till.dart';

/// Slice T17's sync paths, on a till over the fake server: the request,
/// its view and its news (calls 11 to 15), and the privacy guard (call 19).
const _manager = Approval(approverId: managerId);

void main() {
  late Till till;
  late List<TaxInvoiceNews?> news;

  Future<void> signIn(ProviderContainer container) async {
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((s) => s.id == cashierId);
    container.read(signedInStaffProvider.notifier).signIn(cashier);
  }

  List<TaxInvoiceNews?> hear(ProviderContainer container) {
    final heard = <TaxInvoiceNews?>[];
    container.listen(
      taxInvoiceNewsDeskProvider,
      (_, latest) => heard.add(latest),
    );
    return heard;
  }

  setUp(() async {
    till = Till();
    await till.pairAndSync();
    await signIn(till.container);
    news = hear(till.container);
  });

  tearDown(() => till.container.dispose());

  TaxInvoiceActions actions([ProviderContainer? container]) =>
      (container ?? till.container).read(taxInvoiceActionsProvider.notifier);

  Future<OrderDocument> request(
    String orderId, {
    ProviderContainer? container,
    Map<String, Object?>? serverJson,
    OrderDocument? order,
  }) async => await actions(container).request(
    order: order ?? (await till.book.read(orderId))!,
    serverJson: serverJson,
    buyer: madeUpBuyer(),
    approval: _manager,
  );

  /// Order [orderId]'s view on [container], once [done] says so (or as it
  /// stands after many turns).
  Future<TaxInvoiceView?> view(
    String orderId, {
    ProviderContainer? container,
    bool Function(TaxInvoiceView? view)? done,
  }) async {
    final on = (container ?? till.container)
      ..listen(taxInvoiceViewProvider(orderId), (_, _) {});
    for (var i = 0; i < 200; i++) {
      final now = on.read(taxInvoiceViewProvider(orderId));
      if (done == null ? now != null : done(now)) return now;
      await pumpEventQueue();
    }
    final last = on.read(taxInvoiceViewProvider(orderId));
    return last;
  }

  Future<TaxInvoiceStage?> stageOnce(
    String orderId,
    TaxInvoiceStage stage, {
    ProviderContainer? container,
  }) async => (await view(
    orderId,
    container: container,
    done: (view) => view?.stage == stage,
  ))?.stage;

  Future<void> settle() async {
    for (var i = 0; i < 20; i++) {
      await pumpEventQueue();
    }
  }

  OrderDocument onServer(String id) =>
      RecordDocument.fromJson(RecordType.order, till.server.orders[id])
          as OrderDocument;

  /// The server numbers invoice [invoiceId] of order [orderId].
  void issue(String invoiceId, String orderId, String number) =>
      till.server.putTaxInvoice(
        taxInvoiceJson(
          id: invoiceId,
          orderId: orderId,
          status: 'issued',
          number: number,
          issuedAt: '2026-12-10T06:40:00.000Z',
          viewUrl: 'https://pos.example.test/i/$invoiceId',
        ),
      );

  test('asked before payment: unpaid; paid, waiting for its number; then '
      'issued, with the news once', () async {
    final orderId = await till.openOrder();
    final asked = await request(orderId);
    final invoiceId = asked.taxInvoice!.id;
    expect(TaxInvoiceAsked.of(asked, online: true), TaxInvoiceAsked.unpaid);
    expect(
      await stageOnce(orderId, TaxInvoiceStage.unpaid),
      TaxInvoiceStage.unpaid,
    );

    await till.sync();
    expect(onServer(orderId).taxInvoice!.id, invoiceId);
    expect(
      onServer(orderId).taxInvoice!.approvedBy,
      managerId,
      reason: 'the approval is for issue_tax_invoice',
    );
    expect(
      await stageOnce(orderId, TaxInvoiceStage.unpaid),
      TaxInvoiceStage.unpaid,
    );

    // Paid on this till: the record waits for its number.
    final order = (await till.book.read(orderId))!;
    await till.outbox.submit([
      Till.payment(orderId, Tender.card, order.bill.total, '2026-12-10'),
      OrderCompleted(
        orderId: orderId,
        bill: order.bill,
        receiptToken: newReceiptToken(),
        businessDate: '2026-12-10',
      ),
    ], staffId: cashierId);
    await till.sync();
    expect(
      await stageOnce(orderId, TaxInvoiceStage.waiting),
      TaxInvoiceStage.waiting,
    );
    expect(news.whereType<TaxInvoiceNews>(), isEmpty);

    issue(invoiceId, orderId, 'INV-2026-00418');
    await till.sync();
    final issued = await view(
      orderId,
      done: (view) => view?.stage == TaxInvoiceStage.issued,
    );
    expect(issued!.invoice!.number, 'INV-2026-00418');
    await settle();
    expect(news, [
      isA<TaxInvoiceIssuedNews>()
          .having((n) => n.invoiceNumber, 'number', 'INV-2026-00418')
          .having((n) => n.displayNumber, 'order', asked.displayNumber),
    ]);
    expect(
      till.container.read(taxInvoiceNewsDeskProvider.notifier).expected,
      isEmpty,
    );

    // Validated later: no second news.
    till.server.putTaxInvoice(
      taxInvoiceJson(
        id: invoiceId,
        orderId: orderId,
        status: 'valid',
        number: 'INV-2026-00418',
        issuedAt: '2026-12-10T06:40:00.000Z',
      ),
    );
    await till.sync();
    expect(
      await stageOnce(orderId, TaxInvoiceStage.valid),
      TaxInvoiceStage.valid,
    );
    await settle();
    expect(news, hasLength(1));
  });

  test('paid and online: "requested"; the double tap sends one, the second '
      'refused here', () async {
    final orderId = await till.payOrder();
    final asked = await request(orderId);
    expect(TaxInvoiceAsked.of(asked, online: true), TaxInvoiceAsked.requested);
    expect(TaxInvoiceAsked.of(asked, online: false), TaxInvoiceAsked.offline);
    await expectLater(
      request(orderId),
      throwsA(
        isA<CommandRejected>().having(
          (refused) => refused.code,
          'code',
          RejectionCode.taxInvoiceExists.value,
        ),
      ),
    );
    final requests = [
      for (final row in await till.outboxRows())
        if (row.type == 'TaxInvoiceRequested') row,
    ];
    expect(requests, hasLength(1));
    await till.sync();
    expect(till.server.taxInvoices.keys, [asked.taxInvoice!.id]);
  });

  test('an order only the server holds, from an earlier day: into the '
      "store as the server's, then the request", () async {
    final orderId = newId();
    final lines = till.linesFor(orderId, nasiLemakId);
    till.server.applyFromOtherDevice([
      OrderOpened(
        orderId: orderId,
        orderType: OrderType.takeaway,
        number: 7,
        businessDate: '2026-12-08',
      ),
      lines,
      Till.payment(orderId, Tender.card, lines.bill.total, '2026-12-08'),
      OrderCompleted(
        orderId: orderId,
        bill: lines.bill,
        receiptToken: newReceiptToken(),
        businessDate: '2026-12-08',
      ),
    ]);
    expect(await till.book.read(orderId), isNull);
    final detail = await till.container
        .read(orderHistoryRepositoryProvider)
        .detail(orderId);
    expect(detail.taxInvoices, isEmpty);

    final asked = await request(
      orderId,
      order: detail.document,
      serverJson: detail.json,
    );
    expect(asked.taxInvoice, isNotNull);
    expect((await till.book.read(orderId))!.taxInvoice, isNotNull);
    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(onServer(orderId).taxInvoice!.id, asked.taxInvoice!.id);
    expect(
      await stageOnce(orderId, TaxInvoiceStage.waiting),
      TaxInvoiceStage.waiting,
    );
  });

  test(
    'a practice order is refused training_mode, and nothing is sent',
    () async {
      final orderId = await till.payOrder();
      final order = (await till.book.read(orderId))!;
      final practice = RecordDocument.fromJson(RecordType.order, {
        ...order.toJson(),
        'training_session_id': newId(),
      }) as OrderDocument;
      await expectLater(
        request(orderId, order: practice),
        throwsA(
          isA<CommandRejected>().having(
            (refused) => refused.code,
            'code',
            RejectionCode.trainingMode.value,
          ),
        ),
      );
      expect([
        for (final row in await till.outboxRows()) row.type,
      ], isNot(contains('TaxInvoiceRequested')));
    },
  );

  test('offline: waiting for the connection; restarted, still waiting; '
      'online, the number comes', () async {
    final orderId = await till.payOrder();
    till.goOffline();
    final asked = await request(orderId);
    final invoiceId = asked.taxInvoice!.id;
    expect(TaxInvoiceAsked.of(asked, online: false), TaxInvoiceAsked.offline);
    final offline = await view(orderId, done: (view) => view?.offline ?? false);
    expect((offline!.stage, offline.offline), (TaxInvoiceStage.waiting, true));

    // A new app over the same store: the request still waits.
    final again = till.api.restart();
    await signIn(again);
    final heardAgain = hear(again);
    final restarted = await view(
      orderId,
      container: again,
      done: (view) => view?.offline ?? false,
    );
    expect(
      (restarted!.stage, restarted.offline),
      (TaxInvoiceStage.waiting, true),
    );

    till.goOnline();
    await again.read(syncEngineProvider.notifier).syncNow();
    expect(onServer(orderId).taxInvoice!.id, invoiceId);
    final sent = await view(
      orderId,
      container: again,
      done: (view) => view != null && !view.offline,
    );
    expect((sent!.stage, sent.offline), (TaxInvoiceStage.waiting, false));

    issue(invoiceId, orderId, 'INV-2026-00419');
    await again.read(syncEngineProvider.notifier).syncNow();
    expect(
      await stageOnce(orderId, TaxInvoiceStage.issued, container: again),
      TaxInvoiceStage.issued,
    );
    // The news was the first app's: after a restart only the sheet says.
    await settle();
    expect(heardAgain, isEmpty);
  });

  test("another till asked first: theirs is shown, this till's request "
      'refused tax_invoice_exists, with the news', () async {
    final orderId = await till.payOrder();
    await till.sync();
    final theirs = newId();
    till.server.applyFromOtherDevice([
      TaxInvoiceRequested(
        orderId: orderId,
        taxInvoiceId: theirs,
        buyer: madeUpBuyer(),
      ),
    ], approval: const CommandApproval(managerId, Permission.issueTaxInvoice));
    issue(theirs, orderId, 'INV-2026-00420');

    final asked = await request(orderId);
    await till.sync();
    final shown = await view(
      orderId,
      done: (view) => view?.stage == TaxInvoiceStage.issued,
    );
    expect(shown!.invoice!.id, theirs);
    expect(shown.invoice!.number, 'INV-2026-00420');
    expect(asked.taxInvoice!.id, isNot(theirs));
    await settle();
    expect(news, [
      isA<TaxInvoiceRefusedNews>().having(
        (n) => n.reason,
        'reason',
        TaxInvoiceReason.exists,
      ),
    ]);
  });

  test("tax_invoices_not_offered: refused, the outlet's flag refreshed; "
      'offered again, asked again and accepted', () async {
    final orderId = await till.payOrder();
    till.container.listen(taxInvoicesOnProvider, (_, _) {});
    expect(till.container.read(taxInvoicesOnProvider), isTrue);
    till.server.taxInvoicesOffered = false;

    await request(orderId);
    await till.sync();
    final refused = await view(
      orderId,
      done: (view) => view?.stage == TaxInvoiceStage.refused,
    );
    expect(refused!.reason, TaxInvoiceReason.notOffered);
    for (
      var i = 0;
      i < 100 && till.container.read(taxInvoicesOnProvider);
      i++
    ) {
      await pumpEventQueue();
    }
    expect(till.container.read(taxInvoicesOnProvider), isFalse);
    expect((await view(orderId))!.askAgain, isFalse);
    expect(
      taxInvoiceEntryOf(
        (await till.book.read(orderId))!,
        view: refused,
        offered: false,
      ),
      TaxInvoiceEntry.status,
    );
    await settle();
    expect(news, [
      isA<TaxInvoiceRefusedNews>().having(
        (n) => n.reason,
        'reason',
        TaxInvoiceReason.notOffered,
      ),
    ]);

    // Offered again: the sheet's Ask again, and the second request goes.
    till.server.taxInvoicesOffered = true;
    await till.container.read(deviceRepositoryProvider).refresh();
    final askAgain = await view(
      orderId,
      done: (view) => view?.askAgain ?? false,
    );
    expect(askAgain!.askAgain, isTrue);
    final again = await request(orderId);
    expect(
      await stageOnce(orderId, TaxInvoiceStage.waiting),
      TaxInvoiceStage.waiting,
      reason: 'the new request, not the refusal',
    );
    await till.sync();
    expect(onServer(orderId).taxInvoice!.id, again.taxInvoice!.id);
    expect(await till.pending(), isEmpty);
  });

  group('declined by the server, each reason once in the news', () {
    for (final (code, reason) in [
      ('already_consolidated', TaxInvoiceReason.consolidated),
      ('general_public_invoice_issued', TaxInvoiceReason.generalPublic),
      ('invoice_exists', TaxInvoiceReason.exists),
      ('something_new', TaxInvoiceReason.general),
    ]) {
      test(code, () async {
        final orderId = await till.payOrder();
        final invoiceId = (await request(orderId)).taxInvoice!.id;
        await till.sync();
        till.server.putTaxInvoice(
          taxInvoiceJson(
            id: invoiceId,
            orderId: orderId,
            status: 'declined',
            problem: code,
          ),
        );
        await till.sync();
        final declined = await view(
          orderId,
          done: (view) => view?.stage == TaxInvoiceStage.declined,
        );
        expect(declined!.reason, reason);
        await settle();
        expect(news, [
          isA<TaxInvoiceDeclinedNews>().having(
            (n) => n.reason,
            'reason',
            reason,
          ),
        ]);
      });
    }
  });

  test('invalid at LHDN: the news, the codes on the sheet', () async {
    final orderId = await till.payOrder();
    final invoiceId = (await request(orderId)).taxInvoice!.id;
    await till.sync();
    till.server.putTaxInvoice(
      taxInvoiceJson(
        id: invoiceId,
        orderId: orderId,
        status: 'invalid',
        number: 'INV-2026-00421',
        problem: 'CF321',
        errors: [(code: 'CF321', target: 'buyer.tin')],
      ),
    );
    await till.sync();
    final invalid = await view(
      orderId,
      done: (view) => view?.stage == TaxInvoiceStage.invalid,
    );
    expect(invalid!.errorCodes, ['CF321']);
    await settle();
    expect(news, [isA<TaxInvoiceInvalidNews>()]);
  });

  test('unpaired: the desk forgets what it waited for', () async {
    final orderId = await till.payOrder();
    await request(orderId);
    final desk = till.container.read(taxInvoiceNewsDeskProvider.notifier);
    expect(desk.expected, hasLength(1));
    await till.container.read(deviceRepositoryProvider).forget();
    for (var i = 0; i < 100 && desk.expected.isNotEmpty; i++) {
      await pumpEventQueue();
    }
    expect(desk.expected, isEmpty);
  });

  group('privacy guard (call 19): the buyer is found nowhere here', () {
    /// Every text cell of every table of the store that holds one of the
    /// made-up values (the postcode, being short, only as a whole value).
    Future<List<String>> found() async {
      final tables = await till.db
          .customSelect(
            "SELECT name FROM sqlite_master WHERE type = 'table' "
            "AND name NOT LIKE 'sqlite_%'",
          )
          .get();
      final hits = <String>[];
      for (final table in tables) {
        final name = table.read<String>('name');
        final rows = await till.db.customSelect('SELECT * FROM "$name"').get();
        for (final row in rows) {
          for (final MapEntry(:key, :value) in row.data.entries) {
            if (value is! String) continue;
            for (final madeUp in madeUpValues) {
              final hit = madeUp == madeUpPostcode
                  ? value == madeUp || value.contains('"$madeUp"')
                  : value.contains(madeUp);
              if (hit) hits.add('$name.$key: $madeUp');
            }
          }
        }
      }
      return hits;
    }

    /// Runs [body], catching what it prints, debug-prints and logs.
    Future<String> printed(Future<void> Function() body) async {
      final out = StringBuffer();
      final debugBefore = debugPrint;
      debugPrint = (message, {wrapWidth}) => out.writeln(message);
      appLogTap = (name, message) => out.writeln('[$name] $message');
      try {
        await runZoned(
          body,
          zoneSpecification: ZoneSpecification(
            print: (_, _, _, line) => out.writeln(line),
          ),
        );
      } finally {
        debugPrint = debugBefore;
        appLogTap = null;
      }
      return out.toString();
    }

    void expectNoBuyer(String text) {
      for (final madeUp in madeUpValues) {
        expect(text, isNot(contains(madeUp)));
      }
    }

    test(
      'accepted: the store keeps no buyer, nothing printed names one',
      () async {
        final orderId = await till.payOrder();
        var waiting = <String>[];
        final out = await printed(() async {
          final asked = await request(orderId);
          waiting = await found();
          await till.sync();
          issue(asked.taxInvoice!.id, orderId, 'INV-2026-00422');
          await till.sync();
          await stageOnce(orderId, TaxInvoiceStage.issued);
          await settle();
        });
        // The scan finds the buyer while the request waits to be sent.
        expect(waiting, hasLength(madeUpValues.length));
        expect(await till.pending(), isEmpty);
        expect(await found(), isEmpty);
        expectNoBuyer(out);
        expectNoBuyer(news.toString());
      },
    );

    test(
      'refused: the store keeps no buyer, nothing printed names one',
      () async {
        final orderId = await till.payOrder();
        till.server.taxInvoicesOffered = false;
        final out = await printed(() async {
          await request(orderId);
          await till.sync();
          await stageOnce(orderId, TaxInvoiceStage.refused);
          await settle();
        });
        expect(await till.pending(), isEmpty);
        expect(await found(), isEmpty);
        // The log was heard: the refusal is in it, without the buyer.
        expect(out, contains('[sync] Command'));
        expect(out, contains('tax_invoices_not_offered'));
        expectNoBuyer(out);
        expectNoBuyer(news.toString());
      },
    );

    test('a failed send keeps the buyer in the outbox alone, until answered, '
        'and nothing logged names it', () async {
      final orderId = await till.payOrder();
      var afterFailure = <String>[];
      final out = await printed(() async {
        final asked = await request(orderId);
        till.server.failNext = 1;
        await till.sync();
        afterFailure = await found();
        await till.sync();
        issue(asked.taxInvoice!.id, orderId, 'INV-2026-00423');
        await till.sync();
        await stageOnce(orderId, TaxInvoiceStage.issued);
        await settle();
      });
      // Still waiting after the failure, in the outbox and nowhere else.
      expect(afterFailure, hasLength(madeUpValues.length));
      expect(afterFailure, everyElement(startsWith('outbox.')));
      expect(out, contains('[sync] Sync failed'));
      expect(await till.pending(), isEmpty);
      expect(await found(), isEmpty);
      expectNoBuyer(out);
      expectNoBuyer(news.toString());
    });
  });
}
