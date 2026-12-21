import 'dart:convert';
import 'dart:io';

import 'package:drift/drift.dart' show Variable;
import 'package:drift/native.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';

const _outlet = '0193a000-0000-7000-8000-000000000001';
const _order = '0193b000-0000-7000-8000-00000000a001';
const _staff = '0193a000-0000-7000-8000-000000000101';
const _captureId = '0193b000-0000-7000-8000-00000000c001';
const _linkId = '0193b000-0000-7000-8000-00000000c002';
const _invoiceCommandId = '0193b000-0000-7000-8000-00000000c003';
const _invoiceId = '0193b000-0000-7000-8000-00000000e401';

const _buyer = TaxInvoiceBuyer(
  name: 'Syarikat Maju Jaya Sdn. Bhd.',
  tin: 'C2584563200',
  idType: BuyerIdType.brn,
  idValue: '201901234567',
  sstNo: 'W10-1808-32000001',
  email: 'accounts@majujaya.com.my',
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

CommandEnvelope _envelope(String id, int sequence, SyncCommand command) =>
    CommandEnvelope.of(
      command,
      commandId: id,
      sequence: sequence,
      occurredAt: DateTime.utc(2026, 12, 10, 6),
      staffId: _staff,
    );

void main() {
  late AppDatabase db;
  late OutboxStore store;
  final at = DateTime.utc(2026, 12, 10, 7);

  setUp(() async {
    db = AppDatabase(NativeDatabase.memory());
    store = OutboxStore(db);
    await store.add(
      _envelope(
        _captureId,
        1,
        const MemberCaptured(
          orderId: _order,
          phone: '+60123456789',
          firstName: 'Aisyah',
          email: 'aisyah@example.com',
          smsConsent: true,
          emailConsent: false,
          whatsappConsent: true,
        ),
      ),
      outletId: _outlet,
      at: at,
      refs: const [RecordRef(RecordType.order, _order)],
    );
    await store.add(
      _envelope(_linkId, 2, const MemberUnlinked(orderId: _order)),
      outletId: _outlet,
      at: at,
      refs: const [RecordRef(RecordType.order, _order)],
    );
  });
  tearDown(() => db.close());

  Future<String> envelopeOf(String id) async => (await (db.select(
    db.outbox,
  )..where((c) => c.commandId.equals(id))).getSingle()).envelope;

  const personal = ['+60123456789', 'Aisyah', 'aisyah@example.com'];

  test('a pending capture keeps its personal data to be sent', () async {
    final text = await envelopeOf(_captureId);
    for (final value in personal) {
      expect(text, contains(value));
    }
  });

  test('an accepted capture keeps no personal data', () async {
    await store.accept(_captureId, at);

    final text = await envelopeOf(_captureId);
    for (final value in personal) {
      expect(text, isNot(contains(value)));
    }
    // The rest of the command, the consent included, stays.
    expect(text, contains('"whatsapp":true'));
    expect(text, contains(_order));
  });

  test('a refused capture keeps no personal data', () async {
    await store.reject(
      _captureId,
      code: 'members_not_offered',
      message: null,
      problems: null,
      at: at,
    );

    final text = await envelopeOf(_captureId);
    for (final value in personal) {
      expect(text, isNot(contains(value)));
    }
  });

  group('a tax invoice request (B14a)', () {
    const buyerValues = [
      'Maju Jaya',
      'C2584563200',
      '201901234567',
      'W10-1808',
      'majujaya.com.my',
      '+60312345678',
      'Jalan Perusahaan',
    ];

    setUp(
      () => store.add(
        _envelope(
          _invoiceCommandId,
          3,
          const TaxInvoiceRequested(
            orderId: _order,
            taxInvoiceId: _invoiceId,
            buyer: _buyer,
          ),
        ),
        outletId: _outlet,
        at: at,
        refs: const [RecordRef(RecordType.order, _order)],
      ),
    );

    test('keeps the buyer while pending, to be sent', () async {
      final text = await envelopeOf(_invoiceCommandId);
      for (final value in buyerValues) {
        expect(text, contains(value));
      }
    });

    test('one that cannot be read keeps no buyer either, once answered, and '
        'still names its order', () async {
      Future<void> damage(String envelope) => db.customUpdate(
        'UPDATE outbox SET envelope = ? WHERE command_id = ?',
        variables: [
          Variable.withString(envelope),
          Variable.withString(_invoiceCommandId),
        ],
        updates: {db.outbox},
      );
      final sent = jsonDecode(await envelopeOf(_invoiceCommandId)) as Map;
      // A buyer of a shape this app doesn't read (the TIN a number).
      final payload = sent['payload'] as Map;
      final buyer = {...payload['buyer'] as Map, 'tin': 2584563200};
      await damage(
        jsonEncode({
          ...sent,
          'payload': {...payload, 'buyer': buyer},
        }),
      );
      await store.reject(
        _invoiceCommandId,
        code: 'validation_failed',
        message: null,
        problems: null,
        at: at,
      );
      final refused = await envelopeOf(_invoiceCommandId);
      for (final value in [...buyerValues, '2584563200']) {
        expect(refused, isNot(contains(value)));
      }
      expect(refused, contains(_order));
      expect(refused, contains(_invoiceId));

      // Not an envelope at all.
      await damage('not json ${buyerValues.join(' ')}');
      await store.accept(_invoiceCommandId, at);
      expect(await envelopeOf(_invoiceCommandId), '{}');
    });

    test('keeps no buyer once accepted or refused, and still names its order '
        'and invoice', () async {
      await store.accept(_invoiceCommandId, at);
      final accepted = await envelopeOf(_invoiceCommandId);
      for (final value in buyerValues) {
        expect(accepted, isNot(contains(value)));
      }
      expect(accepted, contains(_invoiceId));
      // The outbox reads it back (a refold), as the server keeps it.
      final stored = SyncCommand.parse(
        CommandEnvelope.fromJson(jsonDecode(accepted)),
        stored: true,
      );
      expect((stored as TaxInvoiceRequested).buyer, isNull);
      expect(stored.orderId, _order);

      await store.reject(
        _invoiceCommandId,
        code: 'tax_invoice_exists',
        message: null,
        problems: null,
        at: at,
      );
      final refused = await envelopeOf(_invoiceCommandId);
      for (final value in buyerValues) {
        expect(refused, isNot(contains(value)));
      }
    });

    test("the order's newest refused request is watched, and no other "
        "order's (T17 call 14)", () async {
      const other = '0193b000-0000-7000-8000-00000000a002';
      const againId = '0193b000-0000-7000-8000-00000000c004';
      const againInvoice = '0193b000-0000-7000-8000-00000000e402';
      final refused = <String?>[];
      final watching = store
          .watchRefusedTaxInvoice(_order)
          .listen((row) => refused.add(row?.commandId));
      addTearDown(watching.cancel);
      Future<void> settle() => pumpEventQueue();

      await settle();
      expect(refused, [null], reason: 'pending is not refused');

      await store.reject(
        _invoiceCommandId,
        code: 'tax_invoices_not_offered',
        message: null,
        problems: null,
        at: at,
      );
      await settle();
      expect(refused.last, _invoiceCommandId);
      final row = (await store.rejected()).single;
      expect(OutboxStore.taxInvoiceRequestOf(row), (
        orderId: _order,
        taxInvoiceId: _invoiceId,
      ));

      // Asked again and refused again later: the newer one.
      await store.add(
        _envelope(
          againId,
          4,
          const TaxInvoiceRequested(
            orderId: _order,
            taxInvoiceId: againInvoice,
            buyer: _buyer,
          ),
        ),
        outletId: _outlet,
        at: at,
        refs: const [RecordRef(RecordType.order, _order)],
      );
      await store.reject(
        againId,
        code: 'order_closed',
        message: null,
        problems: null,
        at: at.add(const Duration(minutes: 5)),
      );
      await settle();
      expect(refused.last, againId);

      expect(
        await store.watchRefusedTaxInvoice(other).first,
        isNull,
        reason: "another order's",
      );
      // A refused command of another type is not one.
      await store.reject(
        _linkId,
        code: 'order_closed',
        message: null,
        problems: null,
        at: at.add(const Duration(minutes: 9)),
      );
      expect(
        (await store.watchRefusedTaxInvoice(_order).first)?.commandId,
        againId,
      );
      final link = (await store.rejected()).first;
      expect(OutboxStore.taxInvoiceRequestOf(link), isNull);
    });
  });

  test('what is blanked or deleted cannot be read in the store file, nor in '
      'a journal beside it', () async {
    final dir = await Directory.systemTemp.createTemp('outbox');
    addTearDown(() => dir.delete(recursive: true));
    AppDatabase open() =>
        AppDatabase(NativeDatabase(File('${dir.path}/pos.sqlite')));
    const private = ['+60170001113', 'Kamaliah', 'kamaliah@example.test'];

    /// Each of [private] in the bytes of any of the store's files.
    List<String> readable() => [
      for (final file in dir.listSync().whereType<File>())
        for (final value in private)
          if (latin1.decode(file.readAsBytesSync()).contains(value))
            '$value in ${file.path.split('/').last}',
    ];

    var files = open();
    addTearDown(() => files.close());
    // Secure delete doesn't reach a write-ahead log, which would keep every
    // page written to it until the store is closed.
    final journal = await files.customSelect('PRAGMA journal_mode').getSingle();
    expect(journal.data.values.single, 'delete');

    // Enough rows for pages to split and to be freed.
    final ids = [
      for (var i = 10; i < 70; i++) '0193b000-0000-7000-8000-0000000000$i',
    ];
    for (final (i, id) in ids.indexed) {
      await OutboxStore(files).add(
        _envelope(
          id,
          i + 1,
          MemberCaptured(
            orderId: _order,
            phone: private[0],
            firstName: private[1],
            email: private[2],
            smsConsent: true,
            emailConsent: true,
            whatsappConsent: true,
          ),
        ),
        outletId: _outlet,
        at: at,
        refs: const [RecordRef(RecordType.order, _order)],
      );
    }
    expect(readable(), hasLength(3));

    // Sent after a restart, as the emulator check had it.
    await files.close();
    files = open();
    final outbox = OutboxStore(files);
    for (final (i, id) in ids.indexed) {
      if (i.isEven) {
        await outbox.accept(id, at);
      } else {
        await outbox.reject(
          id,
          code: 'member_not_linked',
          message: null,
          problems: null,
          at: at,
        );
      }
    }
    expect(readable(), isEmpty);
    await outbox.clearAccepted();
    expect(readable(), isEmpty);
    await files.close();
    expect(readable(), isEmpty);

    files = open();
    expect(await OutboxStore(files).rejected(), hasLength(ids.length ~/ 2));
    expect(readable(), isEmpty);
  });

  test('another command is answered as it was', () async {
    final before = await envelopeOf(_linkId);
    await store.accept(_linkId, at);
    expect(await envelopeOf(_linkId), before);
  });
}
