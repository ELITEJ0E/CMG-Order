import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

const _order = '0193b000-0000-7000-8000-00000000a001';
const _payment = '0193b000-0000-7000-8000-00000000b001';
const _staff = '0193b000-0000-7000-8000-00000000c001';
const _command = '0193b000-0000-7000-8000-00000000d001';
const _discount = '9d5a0000-0000-4000-8000-000000000001';
const _category = '9d5a0000-0000-4000-8000-0000000000c1';
const _line = '0193b000-0000-7000-8000-00000000f001';
const _token = '0123456789abcdef0123456789abcdef';

const _bill = {
  'gross': 10120,
  'discount': 0,
  'net': 10120,
  'service_charge': 0,
  'tax': 607,
  'total': 10727,
};

Map<String, Object?> _cash({Map<String, Object?> with_ = const {}}) => {
  'order_id': _order,
  'payment_id': _payment,
  'tender': 'cash',
  'amount': 10727,
  'rounding': -2,
  'received': 12000,
  'offline': false,
  'reason': null,
  'provider': null,
  'provider_name': null,
  'approval_code': null,
  'trace_number': null,
  'reference': null,
  'business_date': '2026-12-10',
  'part_id': null,
  'receipt_token': null,
  ...with_,
};

Map<String, Object?> _receipt({Map<String, Object?> with_ = const {}}) => {
  'order_id': _order,
  'kind': 'email',
  'email': 'farah@example.com',
  'payment_id': null,
  ...with_,
};

CommandEnvelope _envelope(String type, Map<String, Object?> payload) =>
    CommandEnvelope(
      commandId: _command,
      sequence: 7,
      type: type,
      occurredAt: DateTime.utc(2026, 12, 10, 6, 31),
      staffId: _staff,
      approval: null,
      payload: payload,
    );

Map<String, String> _problems(
  SyncCommand Function(Map<String, Object?>) parse,
  Map<String, Object?> payload,
) {
  try {
    parse(payload);
  } on CommandRejected catch (rejected) {
    return {
      for (final entry in rejected.problems.entries)
        entry.key.replaceFirst('payload.', ''): entry.value,
    };
  }
  fail('Expected the payload to be refused.');
}

void main() {
  group('round trips', () {
    test('PaymentTaken: cash, and a card recorded with its slip', () {
      expect(PaymentTaken.fromPayload(_cash()).toPayload(), _cash());
      final card = _cash(
        with_: {
          'tender': 'card',
          'rounding': 0,
          'received': null,
          'provider': 'visa',
          'provider_name': 'Visa',
          'approval_code': 'A10422',
          'trace_number': '000318',
        },
      );
      expect(PaymentTaken.fromPayload(card).toPayload(), card);
      final offline = _cash(
        with_: {
          'tender': 'ewallet',
          'rounding': 0,
          'received': null,
          'offline': true,
          'reason': 'Store internet outage',
          'reference': '2026113000418',
        },
      );
      expect(PaymentTaken.fromPayload(offline).toPayload(), offline);
    });

    test('DiscountApplied and DiscountRemoved', () {
      final applied = {
        'order_id': _order,
        'discount_id': _discount,
        'code': 'STUDENT5',
        'name': 'Student Combo RM 5',
        'level': 'item',
        'percent_bp': null,
        'amount': 500,
        'cap': null,
        'category_id': _category,
        'line_id': _line,
        'bill': _bill,
      };
      expect(DiscountApplied.fromPayload(applied).toPayload(), applied);
      final removed = {
        'order_id': _order,
        'discount_id': _discount,
        'bill': _bill,
      };
      expect(DiscountRemoved.fromPayload(removed).toPayload(), removed);
    });

    test('OrderCompleted and ReceiptRequested', () {
      final completed = {
        'order_id': _order,
        'bill': _bill,
        'receipt_token': _token,
        'business_date': '2026-12-10',
      };
      expect(OrderCompleted.fromPayload(completed).toPayload(), completed);
      expect(ReceiptRequested.fromPayload(_receipt()).toPayload(), _receipt());
      final qr = _receipt(with_: {'kind': 'qr', 'email': null});
      expect(ReceiptRequested.fromPayload(qr).toPayload(), qr);
    });
  });

  group('read with PHP strictness', () {
    test('cash short of its rounded amount, slip details on cash', () {
      expect(
        _problems(
          PaymentTaken.fromPayload,
          _cash(with_: {'received': 10724, 'reference': 'x'}),
        ).keys,
        unorderedEquals(['received', 'reference']),
      );
    });

    test('a provider comes with its name, and a name with its provider', () {
      final card = {'tender': 'card', 'rounding': 0, 'received': null};
      expect(
        _problems(
          PaymentTaken.fromPayload,
          _cash(with_: {...card, 'provider': 'visa'}),
        ).keys,
        ['provider_name'],
      );
      expect(
        _problems(
          PaymentTaken.fromPayload,
          _cash(with_: {...card, 'provider_name': 'Visa'}),
        ).keys,
        ['provider_name'],
      );
      expect(
        _problems(
          PaymentTaken.fromPayload,
          _cash(with_: {'provider_name': 'Visa'}),
        ).keys,
        ['provider_name'],
      );
    });

    test('an outbox envelope made before B4b reads a missing name as null', () {
      final before = _cash(
        with_: {
          'tender': 'card',
          'rounding': 0,
          'received': null,
          'provider': 'visa',
        },
      )..remove('provider_name');
      final read = PaymentTaken.fromPayload(before, stored: true);
      expect(read.provider, 'visa');
      expect(read.providerName, isNull);
      expect(_problems(PaymentTaken.fromPayload, before).keys, [
        'provider_name',
      ]);
    });

    test('only cash is rounded; DuitNow is never offline', () {
      expect(
        _problems(
          PaymentTaken.fromPayload,
          _cash(
            with_: {
              'tender': 'duitnow',
              'received': null,
              'offline': true,
              'reason': 'x',
            },
          ),
        ).keys,
        unorderedEquals(['rounding', 'offline']),
      );
    });

    test('a receipt token is 32 lowercase hex characters', () {
      expect(
        _problems(OrderCompleted.fromPayload, {
          'order_id': _order,
          'bill': _bill,
          'receipt_token': _token.toUpperCase(),
          'business_date': '2026-12-10',
        }).keys,
        ['receipt_token'],
      );
    });

    test('a bill discount names no category or line', () {
      expect(
        _problems(DiscountApplied.fromPayload, {
          'order_id': _order,
          'discount_id': _discount,
          'code': 'SENIOR10',
          'name': 'Senior Citizen 10%',
          'level': 'bill',
          'percent_bp': 1000,
          'amount': 500,
          'cap': 2000,
          'category_id': _category,
          'line_id': _line,
          'bill': _bill,
        }).keys,
        unorderedEquals(['percent_bp', 'category_id', 'line_id']),
      );
    });
  });

  group("an email receipt's address (PDPA)", () {
    test('is required, and a problem never repeats it', () {
      expect(
        _problems(
          ReceiptRequested.fromPayload,
          _receipt(with_: {'email': null}),
        ).keys,
        ['email'],
      );
      final problems = _problems(
        ReceiptRequested.fromPayload,
        _receipt(with_: {'email': 'farah at example'}),
      );
      expect(problems.values.join(' '), isNot(contains('farah')));
    });

    test('is not printed', () {
      final command = ReceiptRequested.fromPayload(_receipt());
      expect(command.toString(), isNot(contains('farah')));
    });

    test('is taken out by redact; other commands stay as they are', () {
      final envelope = _envelope(ReceiptRequested.typeName, _receipt());
      final redacted = ReceiptRequested.redact(envelope);
      expect(redacted.payload['email'], isNull);
      expect(redacted.payload['kind'], 'email');
      expect(redacted.commandId, envelope.commandId);
      expect(
        redacted.toJson()..remove('payload'),
        envelope.toJson()..remove('payload'),
      );

      final cash = _envelope(PaymentTaken.typeName, _cash());
      expect(identical(ReceiptRequested.redact(cash), cash), isTrue);
    });

    test(
      'a redacted receipt reads back from the store, and only from there',
      () {
        final redacted = ReceiptRequested.redact(
          _envelope(ReceiptRequested.typeName, _receipt()),
        );
        expect(
          () => SyncCommand.parse(redacted),
          throwsA(isA<CommandRejected>()),
        );
        final stored = SyncCommand.parse(redacted, stored: true);
        expect(stored, isA<ReceiptRequested>());
        expect((stored as ReceiptRequested).email, isNull);
        expect(stored.kind, ReceiptKind.email);
        expect(recordsOf(redacted, outletId: _staff, stored: true), [
          const RecordRef(RecordType.order, _order),
        ]);
      },
    );

    test('a redacted capture reads back from the store too (T11)', () {
      final capture = MemberCaptured.redact(
        _envelope(MemberCaptured.typeName, {
          'order_id': _order,
          'phone': '+60123456789',
          'first_name': 'Aisyah',
          'email': null,
          'consent': {'sms': true, 'email': false, 'whatsapp': false},
        }),
      );
      expect(() => SyncCommand.parse(capture), throwsA(isA<CommandRejected>()));
      final stored = SyncCommand.parse(capture, stored: true);
      expect((stored as MemberCaptured).phone, isNull);
      expect(stored.smsConsent, isTrue);
    });
  });

  group('OutletTime', () {
    test('16:30 UTC Thursday is Friday 00:30 in Kuala Lumpur', () {
      final time = DateTime.utc(2026, 12, 10, 16, 30);
      expect(time.weekday, DateTime.thursday);
      expect(OutletTime.weekday(time, 'Asia/Kuala_Lumpur'), DateTime.friday);
      expect(OutletTime.weekday(time, 'UTC'), DateTime.thursday);
    });

    test('follows a zone with daylight saving time', () {
      // London is UTC+1 in summer, UTC in winter: 23:30 UTC is the next day
      // in July only.
      expect(
        OutletTime.weekday(DateTime.utc(2026, 7, 9, 23, 30), 'Europe/London'),
        DateTime.friday,
      );
      expect(
        OutletTime.weekday(DateTime.utc(2026, 12, 10, 23, 30), 'Europe/London'),
        DateTime.thursday,
      );
    });

    test('refuses a zone it does not know', () {
      expect(
        () => OutletTime.weekday(DateTime.utc(2026), 'Mars/Olympus_Mons'),
        throwsArgumentError,
      );
    });
  });
}
