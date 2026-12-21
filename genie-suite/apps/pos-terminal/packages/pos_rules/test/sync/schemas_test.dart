import 'dart:convert';
import 'dart:io';

import 'package:json_schema/json_schema.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import 'support/sync_cases.dart';

/// The shared cases against the contracts' JSON Schemas (draft 2020-12, with
/// `$ref` across files), as the backend's `SyncContractsTest` checks them:
/// each document a case holds is its record's schema, and each command a case
/// applies is an envelope whose payload is its type's schema. So is what the
/// Dart code writes: each command rebuilt from its typed form (the same
/// payload back), and each document the reducers answer.
void main() {
  const schemaFiles = {
    RecordType.order: 'order.schema.json',
    RecordType.businessDay: 'business-day.schema.json',
    RecordType.drawerSession: 'drawer-session.schema.json',
    RecordType.clockEntry: 'clock-entry.schema.json',
    RecordType.trainingSession: 'training-session.schema.json',
  };
  final documents = {
    for (final MapEntry(key: type, value: file) in schemaFiles.entries)
      type: _schema(file),
  };
  final envelope = _schema('envelope.schema.json');

  test('the validator reads the schemas, and refuses what they refuse', () {
    final order = readCases('open').first.expected!;
    expect(_errors(documents[RecordType.order]!, order), isEmpty);
    expect(
      _errors(documents[RecordType.order]!, {...order}..remove('id')),
      isNotEmpty,
    );
    expect(
      _errors(documents[RecordType.order]!, {...order, 'opened_at': 'today'}),
      isNotEmpty,
    );
  });

  for (final (file, cases) in [
    for (final file in caseFileNames) (file, readCases(file)),
    for (final file in practiceFiles)
      ('practice $file', readPracticeCases(file)),
  ]) {
    group('$file.json', () {
      for (final syncCase in cases) {
        test(syncCase.name, () {
          final schema = documents[syncCase.record]!;
          for (final document in [syncCase.state, syncCase.expected]) {
            if (document == null) continue;
            // An order_merge case holds {into, from}: two orders or null.
            final orders = syncCase.isMerge
                ? [
                    for (final side in ['into', 'from'])
                      if (document[side] != null) document[side]!,
                  ]
                : [document];
            for (final order in orders) {
              expect(_errors(schema, order), isEmpty);
            }
          }

          // A refused command may be malformed on purpose: only the ones the
          // case applies are checked.
          final applied = syncCase.error == null
              ? syncCase.commands
              : syncCase.commands.sublist(0, syncCase.commands.length - 1);
          for (final command in applied) {
            expect(_errors(envelope, command), isEmpty);
            final type = command['type']! as String;
            expect(
              _errors(
                _schema('commands/$type.schema.json'),
                command['payload'],
              ),
              isEmpty,
              reason: type,
            );
          }
        });
      }
    });
  }

  // Every command the app reads, in every file (those it only reads, not
  // applies, too): rebuilt from its typed form, the same payload back.
  group('what the Dart code reads and writes back', () {
    for (final file in caseFileNames) {
      for (final syncCase in readCases(file)) {
        final applied = syncCase.error == null
            ? syncCase.commands
            : syncCase.commands.sublist(0, syncCase.commands.length - 1);

        test('$file.json ${syncCase.name}', () {
          for (final json in applied) {
            final read = CommandEnvelope.fromJson(json);
            final SyncCommand command;
            try {
              command = SyncCommand.parse(read);
            } on UnsupportedCommand {
              continue;
            }
            expect(
              command.toPayload(),
              _asWritten(json['payload']! as Map<String, Object?>, read.type),
              reason: read.type,
            );
          }
        });
      }
    }
  });

  group('what the Dart code writes', () {
    for (final file in runFiles) {
      for (final syncCase in readCases(file)) {
        if (syncCase.deferredTo != null) continue;
        final applied = syncCase.error == null
            ? syncCase.commands
            : syncCase.commands.sublist(0, syncCase.commands.length - 1);
        if (applied.isEmpty) continue;

        test('$file.json ${syncCase.name}', () {
          final context = contextOf(syncCase.context);
          // An `order_merge` case's state is a pair of orders (merge.json).
          var record = syncCase.state == null || syncCase.isMerge
              ? null
              : RecordDocument.fromJson(syncCase.record, syncCase.state);

          for (final json in applied) {
            // The command as the app builds it: the same envelope and payload.
            final read = CommandEnvelope.fromJson(json);
            final written = CommandEnvelope.of(
              SyncCommand.parse(read),
              commandId: read.commandId,
              sequence: read.sequence,
              occurredAt: read.occurredAt,
              staffId: read.staffId,
              approval: read.approval,
            ).toJson();
            expect(_errors(envelope, written), isEmpty);
            expect(
              _errors(
                _schema('commands/${read.type}.schema.json'),
                written['payload'],
              ),
              isEmpty,
            );
            expect(
              written['payload'],
              _asWritten(json['payload']! as Map<String, Object?>, read.type),
            );

            if (syncCase.isMerge) {
              final (into, from) = SyncReducers.applyMerge(
                mergeSide(syncCase.state, 'into'),
                mergeSide(syncCase.state, 'from'),
                read,
                context,
              );
              for (final order in [into, from]) {
                expect(
                  _errors(documents[RecordType.order]!, order.toJson()),
                  isEmpty,
                );
              }
              continue;
            }
            record = SyncReducers.apply(record, read, context);
            expect(
              _errors(documents[syncCase.record]!, record.toJson()),
              isEmpty,
            );
          }
        });
      }
    }
  });

  test('an envelope the app writes is the contract', () {
    final written = CommandEnvelope.of(
      const OrderOpened(
        orderId: '0193b000-0000-7000-8000-00000000a001',
        orderType: OrderType.takeaway,
        number: 421,
        businessDate: '2026-12-10',
      ),
      commandId: '0193b000-0000-7000-8000-00000000c001',
      sequence: 1,
      occurredAt: DateTime.utc(2026, 12, 10, 6, 31, 5, 120, 999),
      staffId: '0193a000-0000-7000-8000-000000000101',
    ).toJson();

    expect(_errors(envelope, written), isEmpty);
    expect(
      _errors(_schema('commands/OrderOpened.schema.json'), written['payload']),
      isEmpty,
    );
    expect(written['occurred_at'], '2026-12-10T06:31:05.120Z');
  });

  // The feed's `tax_invoice` record is the server's alone: no case holds one,
  // so the Dart model's writing is checked against the schema here.
  test('a tax invoice the app reads and writes back is the contract', () {
    final schema = _schema('tax-invoice.schema.json');
    const requested = TaxInvoiceDocument(
      id: '0193b000-0000-7000-8000-00000000e401',
      orderId: '0193b000-0000-7000-8000-00000000a001',
      kind: TaxInvoiceKind.invoice,
      refundId: null,
      number: null,
      status: TaxInvoiceStatus.requested,
      total: Money.zero,
      issuedAt: null,
      validatedAt: null,
      validationUrl: null,
      viewUrl: null,
      problem: null,
    );
    final invalid = TaxInvoiceDocument(
      id: '0193b000-0000-7000-8000-00000000e402',
      orderId: '0193b000-0000-7000-8000-00000000a001',
      kind: TaxInvoiceKind.refundNote,
      refundId: '0193b000-0000-7000-8000-00000000f001',
      number: 'RN-2026-00012',
      status: TaxInvoiceStatus.invalid,
      total: const Money.sen(4200),
      issuedAt: DateTime.utc(2026, 12, 10, 7),
      validatedAt: null,
      validationUrl: null,
      viewUrl: 'https://pos.genie.test/i/abc',
      problem: TaxInvoiceProblem(
        code: 'CF321',
        errors: const [TaxInvoiceError(code: 'CF321', target: 'BuyerTIN')],
      ),
    );
    // B14c: declined (never numbered, the POS's code, no errors), cancelled
    // at LHDN, and a credit note against an invoice.
    final declined = TaxInvoiceDocument(
      id: '0193b000-0000-7000-8000-00000000e403',
      orderId: '0193b000-0000-7000-8000-00000000a001',
      kind: TaxInvoiceKind.invoice,
      refundId: null,
      number: null,
      status: TaxInvoiceStatus.declined,
      total: const Money.sen(4200),
      issuedAt: null,
      validatedAt: null,
      validationUrl: null,
      viewUrl: null,
      problem: TaxInvoiceProblem(
        code: 'already_consolidated',
        errors: const [],
      ),
    );
    final cancelled = TaxInvoiceDocument(
      id: '0193b000-0000-7000-8000-00000000e404',
      orderId: '0193b000-0000-7000-8000-00000000a001',
      kind: TaxInvoiceKind.invoice,
      refundId: null,
      number: 'INV-2026-00418',
      status: TaxInvoiceStatus.cancelled,
      total: const Money.sen(4200),
      issuedAt: DateTime.utc(2026, 12, 10, 7),
      validatedAt: DateTime.utc(2026, 12, 10, 7, 5),
      validationUrl: 'https://myinvois.hasil.gov.my/abc/share/xyz',
      viewUrl: 'https://pos.genie.test/i/abc',
      problem: null,
    );
    final creditNote = TaxInvoiceDocument(
      id: '0193b000-0000-7000-8000-00000000e405',
      orderId: '0193b000-0000-7000-8000-00000000a001',
      kind: TaxInvoiceKind.creditNote,
      refundId: null,
      number: 'CN-2026-00003',
      status: TaxInvoiceStatus.issued,
      total: const Money.sen(4200),
      issuedAt: DateTime.utc(2026, 12, 14, 9),
      validatedAt: null,
      validationUrl: null,
      viewUrl: 'https://pos.genie.test/i/def',
      problem: null,
    );

    for (final document in [
      requested,
      invalid,
      declined,
      cancelled,
      creditNote,
    ]) {
      final json = document.toJson();
      expect(_errors(schema, json), isEmpty);
      expect(TaxInvoiceDocument.fromJson(json).toJson(), json);
    }
    expect(
      _errors(schema, {...requested.toJson(), 'number': 'INV-26-1'}),
      isNotEmpty,
    );
  });
}

const String _schemaId = 'https://pos.genie.test/contracts/sync/';

final Map<String, JsonSchema> _schemas = {};

/// The schema at [path] under `contracts/sync`, its `$ref`s to the other
/// files read from the same folder.
JsonSchema _schema(String path) => _schemas.putIfAbsent(
  path,
  () => JsonSchema.create(
    _read(path),
    schemaVersion: SchemaVersion.draft2020_12,
    refProvider: RefProvider.sync((ref) {
      final url = Uri.parse(ref).removeFragment().toString();
      return url.startsWith(_schemaId)
          ? _read(url.substring(_schemaId.length))
          : null;
    }),
  ),
);

Map<String, dynamic> _read(String path) =>
    jsonDecode(File('${syncDirectory.path}/$path').readAsStringSync())
        as Map<String, dynamic>;

/// A case's [payload] as the app writes it: a `PaymentTaken` without
/// `provider_name` (optional while null, B4b) gets it, null, as the app
/// always writes it.
Map<String, Object?> _asWritten(Map<String, Object?> payload, String type) =>
    type == PaymentTaken.typeName && !payload.containsKey('provider_name')
    ? {...payload, 'provider_name': null}
    : payload;

List<String> _errors(JsonSchema schema, Object? instance) => [
  for (final error in schema.validate(instance).errors) error.toString(),
];
