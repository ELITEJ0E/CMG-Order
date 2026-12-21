import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

/// What the shared cases do not reach of B14a's tax invoice request and B15's
/// training sessions: the buyer's personal data, the stored reading of an
/// answered command, the records each names, the feed's `tax_invoice`
/// record, and a practice order's `training_session_id` on the wire.
const _order = '0193b000-0000-7000-8000-00000000a001';
const _invoice = '0193b000-0000-7000-8000-00000000e401';
const _session = '0193b000-0000-7000-8000-0000000f0001';
const _outlet = '0193a000-0000-7000-8000-000000000001';

Map<String, Object?> _buyer({Map<String, Object?> with_ = const {}}) => {
  'name': 'Syarikat Maju Jaya Sdn. Bhd.',
  'tin': 'C2584563200',
  'id_type': 'BRN',
  'id_value': '201901234567',
  'sst_no': 'W10-1808-32000001',
  'email': 'accounts@majujaya.com.my',
  'phone': '+60312345678',
  'address': {
    'line1': 'Lot 66, Jalan Perusahaan 2',
    'line2': 'Bangsar South',
    'line3': null,
    'postcode': '59200',
    'city': 'Kuala Lumpur',
    'state_code': '14',
    'country_code': 'MYS',
  },
  ...with_,
};

/// A request for [buyer] (by default [_buyer]'s), or with a null one.
Map<String, Object?> _request({
  Map<String, Object?>? buyer,
  bool withoutBuyer = false,
}) => {
  'order_id': _order,
  'tax_invoice_id': _invoice,
  'buyer': withoutBuyer ? null : buyer ?? _buyer(),
};

CommandEnvelope _envelope(String type, Map<String, Object?> payload) =>
    CommandEnvelope(
      commandId: '0193b000-0000-7000-8000-00000000c401',
      sequence: 7,
      type: type,
      occurredAt: DateTime.utc(2026, 12, 10, 6, 40),
      staffId: '0193a000-0000-7000-8000-000000000102',
      approval: const CommandApproval(
        '0193a000-0000-7000-8000-000000000101',
        Permission.issueTaxInvoice,
      ),
      payload: payload,
    );

Map<String, String> _problems(Map<String, Object?> payload) {
  try {
    TaxInvoiceRequested.fromPayload(payload);
  } on CommandRejected catch (rejected) {
    expect(rejected.code, RejectionCode.invalidCommand.value);
    return rejected.problems;
  }
  fail('Expected the payload to be refused.');
}

void main() {
  group('TaxInvoiceRequested', () {
    test('reads and writes the payload as sent', () {
      final command = TaxInvoiceRequested.fromPayload(_request());
      expect(command.toPayload(), _request());
      expect(command.deferredTo, isNull);
      expect(command.buyer!.idType, BuyerIdType.brn);
      expect(command.buyer!.address.countryCode, 'MYS');
    });

    test('takes no SST number, no email and one address line', () {
      final payload = _request(
        buyer: _buyer(
          with_: {
            'sst_no': null,
            'email': null,
            'address': {
              ..._buyer()['address']! as Map<String, Object?>,
              'line2': null,
            },
          },
        ),
      );
      expect(TaxInvoiceRequested.fromPayload(payload).toPayload(), payload);
    });

    test('is read with PHP strictness, every problem by its path', () {
      final problems = _problems(
        _request(
          buyer: _buyer(
            with_: {
              'tin': 'c2584563200',
              'id_type': 'SSM',
              'id_value': '',
              'phone': '0312345678',
              'email': 'accounts at majujaya',
              'address': {
                'line1': '',
                'line2': null,
                'line3': null,
                'postcode': '59200',
                'city': 'Kuala Lumpur',
                'state_code': 'KL',
                'country_code': 'MY',
                'extra': 1,
              },
            },
          ),
        ),
      );
      expect(
        problems.keys,
        unorderedEquals([
          'payload.buyer.tin',
          'payload.buyer.id_type',
          'payload.buyer.id_value',
          'payload.buyer.phone',
          'payload.buyer.email',
          'payload.buyer.address.line1',
          'payload.buyer.address.state_code',
          'payload.buyer.address.country_code',
          'payload.buyer.address.extra',
        ]),
      );
    });

    test('needs a buyer when made: a null one is refused', () {
      expect(_problems(_request(withoutBuyer: true)).keys, ['payload.buyer']);
    });

    test('a problem never repeats the personal data', () {
      final problems = _problems(
        _request(
          buyer: _buyer(with_: {'tin': 'c2584563200', 'phone': '03-7788 0099'}),
        ),
      );
      final text = problems.values.join(' ');
      expect(text, isNot(contains('c2584563200')));
      expect(text, isNot(contains('7788')));
    });

    test('is not printed with its buyer', () {
      final command = TaxInvoiceRequested.fromPayload(_request());
      for (final text in [command.toString(), command.buyer.toString()]) {
        expect(text, isNot(contains('Maju')));
        expect(text, isNot(contains('C2584563200')));
        expect(text, isNot(contains('+6031')));
        expect(text, isNot(contains('majujaya')));
        expect(text, isNot(contains('Jalan')));
      }
    });

    test(
      'redact takes the buyer out, keeping the invoice and the envelope',
      () {
        final envelope = _envelope('TaxInvoiceRequested', _request());
        final redacted = TaxInvoiceRequested.redact(envelope);

        expect(redacted.payload, {
          'order_id': _order,
          'tax_invoice_id': _invoice,
          'buyer': null,
        });
        expect(redacted.commandId, envelope.commandId);
        expect(redacted.sequence, 7);
        expect(redacted.approval?.permission, Permission.issueTaxInvoice);
        expect(redacted.toJson().toString(), isNot(contains('Maju')));
      },
    );

    test('redact leaves other commands as they are', () {
      final envelope = _envelope('OrderHeld', const {'order_id': _order});
      expect(identical(TaxInvoiceRequested.redact(envelope), envelope), isTrue);
    });

    test('an answered, redacted command is read only from the outbox', () {
      final redacted = TaxInvoiceRequested.redact(
        _envelope('TaxInvoiceRequested', _request()),
      );
      expect(
        () => SyncCommand.parse(redacted),
        throwsA(isA<CommandRejected>()),
      );
      final stored = SyncCommand.parse(redacted, stored: true);
      expect(stored, isA<TaxInvoiceRequested>());
      expect((stored as TaxInvoiceRequested).buyer, isNull);
      expect(stored.taxInvoiceId, _invoice);
      expect(recordsOf(redacted, outletId: _outlet, stored: true), [
        const RecordRef(RecordType.order, _order),
      ]);
    });
  });

  group('the training commands', () {
    test('name their session, and nothing more', () {
      for (final parse in <SyncCommand Function(Map<String, Object?>)>[
        TrainingStarted.fromPayload,
        TrainingEnded.fromPayload,
      ]) {
        const payload = {'training_session_id': _session};
        expect(parse(payload).toPayload(), payload);
        expect(
          () => parse({'training_session_id': 'x', 'order_id': _order}),
          throwsA(
            isA<CommandRejected>().having(
              (rejected) => rejected.problems.keys,
              'problems',
              unorderedEquals([
                'payload.training_session_id',
                'payload.order_id',
              ]),
            ),
          ),
        );
      }
    });

    test('change the session they name', () {
      for (final type in ['TrainingStarted', 'TrainingEnded']) {
        expect(
          recordsOf(
            _envelope(type, const {'training_session_id': _session}),
            outletId: _outlet,
          ),
          [const RecordRef(RecordType.trainingSession, _session)],
        );
      }
    });
  });

  group('OrderOpened', () {
    const real = {
      'order_id': _order,
      'type': 'takeaway',
      'number': 421,
      'business_date': '2026-12-10',
    };

    test('a real order sends no training session, and may send null', () {
      expect(OrderOpened.fromPayload(real).toPayload(), real);
      final withNull = OrderOpened.fromPayload(const {
        ...real,
        'training_session_id': null,
      });
      expect(withNull.trainingSessionId, isNull);
      expect(withNull.toPayload(), real);
    });

    test("a practice order names the device's session", () {
      final payload = {...real, 'training_session_id': _session};
      final command = OrderOpened.fromPayload(payload);
      expect(command.trainingSessionId, _session);
      expect(command.toPayload(), payload);
      expect(
        () => OrderOpened.fromPayload(const {
          ...real,
          'training_session_id': 'x',
        }),
        throwsA(isA<CommandRejected>()),
      );
    });
  });

  group('the Terminal', () {
    const terminal = Terminal(
      deviceId: '0193a000-0000-7000-8000-000000000021',
      outletId: _outlet,
      counterId: '0193a000-0000-7000-8000-000000000011',
      counterNumber: 1,
    );

    test('is in training while it has a session open', () {
      expect(terminal.inTraining, isFalse);
      final training = terminal.inSession(_session);
      expect(training.inTraining, isTrue);
      expect(training.trainingSessionId, _session);
      expect(training.deviceId, terminal.deviceId);
      expect(training.inSession(null).inTraining, isFalse);
    });
  });

  group('TaxInvoiceDocument', () {
    final requested = <String, Object?>{
      'id': _invoice,
      'order_id': _order,
      'kind': 'invoice',
      'refund_id': null,
      'number': null,
      'status': 'requested',
      'total': 0,
      'issued_at': null,
      'validated_at': null,
      'validation_url': null,
      'view_url': null,
      'problem': null,
    };

    test('reads and writes the feed record as sent', () {
      final read = TaxInvoiceDocument.fromJson(requested);
      expect(read.status, TaxInvoiceStatus.requested);
      expect(read.kind, TaxInvoiceKind.invoice);
      expect(read.toJson(), requested);

      final invalid = {
        ...requested,
        'number': 'INV-2026-00418',
        'status': 'invalid',
        'total': 18872,
        'issued_at': '2026-12-10T06:45:00.000Z',
        'view_url': 'https://pos.example.test/i/abc',
        'problem': {
          'code': 'CF321',
          'errors': [
            {'code': 'CF321', 'target': 'BuyerTIN'},
            {'code': null, 'target': null},
          ],
        },
      };
      final readInvalid = TaxInvoiceDocument.fromJson(invalid);
      expect(readInvalid.total, const Money.sen(18872));
      expect(readInvalid.problem!.errors, hasLength(2));
      expect(readInvalid.toJson(), invalid);
    });

    test(
      'ignores a member it does not know, refuses a status it cannot read',
      () {
        expect(
          TaxInvoiceDocument.fromJson({...requested, 'later': 1}).toJson(),
          requested,
        );
        expect(
          () => TaxInvoiceDocument.fromJson({...requested, 'status': 'lost'}),
          throwsFormatException,
        );
        expect(
          () => TaxInvoiceDocument.fromJson({...requested}..remove('order_id')),
          throwsFormatException,
        );
      },
    );

    test('reads a declined request: never numbered, its code, no errors', () {
      final declined = {
        ...requested,
        'status': 'declined',
        'total': 18872,
        'problem': {'code': 'already_consolidated', 'errors': <Object?>[]},
      };
      final read = TaxInvoiceDocument.fromJson(declined);
      expect(read.status, TaxInvoiceStatus.declined);
      expect(read.number, isNull);
      expect(read.problem!.code, 'already_consolidated');
      expect(read.problem!.errors, isEmpty);
      expect(read.toJson(), declined);
    });

    group("the order's current invoice", () {
      TaxInvoiceDocument document(
        String id, {
        required String status,
        String kind = 'invoice',
        String? issuedAt,
      }) => TaxInvoiceDocument.fromJson({
        ...requested,
        'id': id,
        'kind': kind,
        'status': status,
        'issued_at': issuedAt,
      });

      final till = document(
        _invoice,
        status: 'valid',
        issuedAt: '2026-12-10T06:45:00.000Z',
      );

      test('is the only one, or none', () {
        expect(TaxInvoiceDocument.current([till]), till);
        expect(TaxInvoiceDocument.current([]), isNull);
        final refundNote = document(
          'rn',
          kind: 'refund_note',
          status: 'valid',
          issuedAt: '2026-12-11T06:45:00.000Z',
        );
        expect(TaxInvoiceDocument.current([till, refundNote]), till);
      });

      test('is none once cancelled, and a declined request shows', () {
        expect(
          TaxInvoiceDocument.current([
            document(
              _invoice,
              status: 'cancelled',
              issuedAt: '2026-12-10T06:45:00.000Z',
            ),
          ]),
          isNull,
        );
        final declined = document(_invoice, status: 'declined');
        expect(TaxInvoiceDocument.current([declined]), declined);
      });

      test('a credit note credits the invoice before it: the re-issue '
          'shows', () {
        final creditNote = document(
          'cn',
          kind: 'credit_note',
          status: 'valid',
          issuedAt: '2026-12-14T09:00:00.000Z',
        );
        expect(TaxInvoiceDocument.current([till, creditNote]), isNull);

        final reissued = document(
          'reissued',
          status: 'issued',
          issuedAt: '2026-12-14T10:00:00.000Z',
        );
        expect(
          TaxInvoiceDocument.current([till, creditNote, reissued]),
          reissued,
        );
        // Received in another order (a snapshot): the same.
        expect(
          TaxInvoiceDocument.current([reissued, creditNote, till]),
          reissued,
        );
        // A cancelled credit note credits nothing.
        final rejected = document(
          'cn',
          kind: 'credit_note',
          status: 'cancelled',
          issuedAt: '2026-12-14T09:00:00.000Z',
        );
        expect(TaxInvoiceDocument.current([till, rejected]), till);
      });

      test('one that stands comes before a declined request '
          '(invoice_exists)', () {
        final reissued = document(
          'reissued',
          status: 'valid',
          issuedAt: '2026-12-14T10:00:00.000Z',
        );
        final declined = document(_invoice, status: 'declined');
        expect(TaxInvoiceDocument.current([reissued, declined]), reissued);
      });
    });
  });
}
