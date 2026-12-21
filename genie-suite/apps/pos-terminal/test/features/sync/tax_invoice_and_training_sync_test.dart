@Timeout(Duration(seconds: 10))
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/till.dart';

const _buyer = TaxInvoiceBuyer(
  name: 'Syarikat Maju Jaya Sdn. Bhd.',
  tin: 'C2584563200',
  idType: BuyerIdType.brn,
  idValue: '201901234567',
  sstNo: null,
  email: null,
  phone: '+60312345678',
  address: TaxInvoiceAddress(
    line1: 'Lot 66, Jalan Perusahaan 2',
    line2: null,
    line3: null,
    postcode: '59200',
    city: 'Kuala Lumpur',
    stateCode: '14',
  ),
);

/// B14a's tax invoices and B15's training sessions through the store and
/// the engine, against the fake server: the rules, the stores and the sync
/// wiring (the screens are T16's and T17's).
void main() {
  group('tax invoices (B14a)', () {
    TaxInvoiceStore invoices(Till till) =>
        till.container.read(taxInvoiceStoreProvider);

    Future<String> request(Till till, String orderId) async {
      final invoiceId = newId();
      await till.outbox.submit([
        TaxInvoiceRequested(
          orderId: orderId,
          taxInvoiceId: invoiceId,
          buyer: _buyer,
        ),
      ], staffId: managerId);
      return invoiceId;
    }

    test('a request shows on the order at once, and its record arrives '
        'from the feed, then each change of it', () async {
      final till = Till();
      await till.pairAndSync();
      final order = await till.openOrder();

      final invoiceId = await request(till, order);

      // On the order as the screens show it, before any sync: no buyer.
      final local = await till.orderDocument(order);
      expect((local!['tax_invoice']! as Map<String, Object?>)['id'], invoiceId);
      expect(local.toString(), isNot(contains('Maju')));
      expect(await invoices(till).read(invoiceId), isNull);

      await till.sync();
      expect(await till.orderDocument(order), till.server.orders[order]);
      expect(
        (await invoices(till).read(invoiceId))!.status,
        TaxInvoiceStatus.requested,
      );
      // The answered command went without its buyer, and is gone.
      expect(await till.outboxRows(), isEmpty);

      till.server.putTaxInvoice(
        taxInvoiceJson(
          id: invoiceId,
          orderId: order,
          status: 'issued',
          number: 'INV-2026-00418',
          total: 1272,
        ),
      );
      await till.sync();
      final issued = (await invoices(till).read(invoiceId))!;
      expect(issued.status, TaxInvoiceStatus.issued);
      expect(issued.number, 'INV-2026-00418');
      expect(await invoices(till).watchForOrder(order).first, [
        isA<TaxInvoiceDocument>().having((i) => i.id, 'id', invoiceId),
      ]);
    });

    test(
      'refused here when the outlet issues none, as GET /device says',
      () async {
        final till = Till(server: FakeSyncServer()..taxInvoicesOffered = false);
        await till.pairAndSync();
        final order = await till.openOrder();

        await expectLater(
          request(till, order),
          throwsA(
            isA<CommandRejected>().having(
              (r) => r.code,
              'code',
              'tax_invoices_not_offered',
            ),
          ),
        );
        expect(await till.pending(), hasLength(2));
      },
    );

    test('a snapshot replaces them; one goes with its order, once 48 hours '
        'have passed since it arrived', () async {
      final till = Till();
      await till.pairAndSync();
      final order = await till.openOrder();
      final invoiceId = await request(till, order);
      await till.sync();
      // A record the device kept that the server no longer has.
      await invoices(till)
          .save('stale', taxInvoiceJson(id: 'stale', orderId: order), till.now);

      till.server.refuseNextCursor = true;
      await till.sync();
      expect(till.server.cursors.last, isNull);
      expect(await invoices(till).read('stale'), isNull);
      expect(await invoices(till).read(invoiceId), isNotNull);

      // Completed elsewhere and pruned here 48 hours on: its invoice goes
      // with it. One that just arrived for an order the device does not
      // keep (a snapshot's invoice of a paid order) stays.
      till.server.edit(
        RecordType.order,
        order,
        (o) => {
          ...o,
          'status': 'completed',
          'changed_at': '2026-12-10T06:40:00.000Z',
        },
      );
      till.now = till.now.add(const Duration(hours: 49));
      await invoices(till).save(
        'recent',
        taxInvoiceJson(id: 'recent', orderId: 'paid-order'),
        till.now,
      );
      await till.sync();

      expect(await till.order(order), isNull);
      expect(await invoices(till).read(invoiceId), isNull);
      expect(await invoices(till).read('recent'), isNotNull);
    });
  });

  group('several invoices of one order (B14c)', () {
    TaxInvoiceStore invoices(Till till) =>
        till.container.read(taxInvoiceStoreProvider);

    test('a declined request is kept and is the current one until an '
        'invoice stands', () async {
      final till = Till();
      await till.pairAndSync();
      final order = await till.openOrder();
      till.server.putTaxInvoice(
        taxInvoiceJson(id: 'declined', orderId: order, status: 'declined'),
      );
      await till.sync();
      expect(
        (await invoices(till).read('declined'))!.status,
        TaxInvoiceStatus.declined,
      );
      expect(
        (await invoices(till).watchCurrentForOrder(order).first)!.id,
        'declined',
      );

      till.server.putTaxInvoice(
        taxInvoiceJson(
          id: 'issued',
          orderId: order,
          status: 'issued',
          issuedAt: '2026-12-10T06:45:00.000Z',
        ),
      );
      await till.sync();
      expect(await invoices(till).watchForOrder(order).first, hasLength(2));
      expect(
        (await invoices(till).watchCurrentForOrder(order).first)!.id,
        'issued',
      );
    });

    test('a credit note credits the invoice it follows: the re-issue is '
        'current, and a cancelled one is never', () async {
      final till = Till();
      await till.pairAndSync();
      final order = await till.openOrder();
      till.server
        ..putTaxInvoice(
          taxInvoiceJson(
            id: 'first',
            orderId: order,
            status: 'valid',
            number: 'INV-2026-00418',
            issuedAt: '2026-12-10T06:45:00.000Z',
          ),
        )
        ..putTaxInvoice(
          taxInvoiceJson(
            id: 'credit',
            orderId: order,
            kind: 'credit_note',
            status: 'valid',
            number: 'CN-2026-00031',
            issuedAt: '2026-12-11T02:00:00.000Z',
          ),
        )
        ..putTaxInvoice(
          taxInvoiceJson(
            id: 'reissue',
            orderId: order,
            status: 'issued',
            number: 'INV-2026-00502',
            issuedAt: '2026-12-11T02:05:00.000Z',
          ),
        )
        ..putTaxInvoice(
          taxInvoiceJson(id: 'cancelled', orderId: order, status: 'cancelled'),
        );
      await till.sync();

      expect(await invoices(till).watchForOrder(order).first, hasLength(4));
      expect(
        (await invoices(till).read('credit'))!.kind,
        TaxInvoiceKind.creditNote,
      );
      expect(
        (await invoices(till).watchCurrentForOrder(order).first)!.id,
        'reissue',
      );
      // As the screens watch it.
      final current = till.container.listen(
        orderCurrentTaxInvoiceProvider(order),
        (_, _) {},
      );
      addTearDown(current.close);
      expect(
        (await till.container.read(
          orderCurrentTaxInvoiceProvider(order).future,
        ))!.number,
        'INV-2026-00502',
      );
    });
  });

  group('training sessions (B15)', () {
    Future<String> start(Till till) async {
      final id = newId();
      await till.outbox.submit([
        TrainingStarted(trainingSessionId: id),
      ], staffId: managerId);
      return id;
    }

    test('a started session puts the device in training: it opens no real '
        'order, and ending it lets it sell again', () async {
      final till = Till();
      await till.pairAndSync();

      final session = await start(till);
      expect(
        (await loadReducerContext(till.db))!.terminal.trainingSessionId,
        session,
      );
      await expectLater(
        till.openOrder(),
        throwsA(
          isA<CommandRejected>().having((r) => r.code, 'code', 'training_mode'),
        ),
      );

      await till.sync();
      expect(
        till.server.records[(RecordType.trainingSession, session)]!['ended_at'],
        isNull,
      );
      expect(
        await till.records
            .watchOpenTrainingSessionId(till.server.deviceId)
            .first,
        session,
      );

      await till.outbox.submit([
        TrainingEnded(trainingSessionId: session),
      ], staffId: cashierId);
      expect((await loadReducerContext(till.db))!.terminal.inTraining, isFalse);
      final order = await till.openOrder();
      await till.sync();
      expect(till.server.orders.keys, contains(order));
      expect(
        till.server.records[(RecordType.trainingSession, session)]!['ended_by'],
        cashierId,
      );
    });

    test("one submit's start and end follow each other", () async {
      final till = Till();
      await till.pairAndSync();
      final id = newId();

      final answers = await till.outbox.submit([
        TrainingStarted(trainingSessionId: id),
        TrainingEnded(trainingSessionId: id),
        TrainingStarted(trainingSessionId: newId()),
      ], staffId: managerId);

      expect(
        [for (final a in answers) (a as TrainingSessionDocument).isOpen],
        [true, false, true],
      );
    });

    test("another device's session is on the feed and the snapshot, and "
        'leaves this one selling', () async {
      final till = Till();
      await till.pairAndSync();
      final other = newId();
      till.server.applyFromOtherDevice([
        TrainingStarted(trainingSessionId: other),
      ], staffId: managerId);

      await till.sync();
      final ref = RecordRef(RecordType.trainingSession, other);
      expect(await till.records.read(ref), isA<TrainingSessionDocument>());
      expect((await loadReducerContext(till.db))!.terminal.inTraining, isFalse);
      expect(await till.openOrder(), isNotEmpty);

      // A fresh start reads the open sessions from the snapshot.
      till.server.refuseNextCursor = true;
      await till.sync();
      expect(till.server.cursors.last, isNull);
      expect(await till.records.read(ref), isNotNull);
    });

    test('an ended session goes 48 hours after it ended', () async {
      final till = Till();
      await till.pairAndSync();
      final session = await start(till);
      await till.outbox.submit([
        TrainingEnded(trainingSessionId: session),
      ], staffId: managerId);
      await till.sync();
      final ref = RecordRef(RecordType.trainingSession, session);
      expect(await till.records.read(ref), isNotNull);

      till.now = till.now.add(const Duration(hours: 49));
      await till.sync();
      expect(await till.records.read(ref), isNull);
    });
  });
}
