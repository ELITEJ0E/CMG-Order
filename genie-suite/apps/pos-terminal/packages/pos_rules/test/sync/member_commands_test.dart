import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

const _order = '0193b000-0000-7000-8000-00000000a001';
const _round = '0193b000-0000-7000-8000-00000000e001';

Map<String, Object?> _capture({Map<String, Object?> with_ = const {}}) => {
  'order_id': _order,
  'phone': '+60123456789',
  'first_name': 'Aisyah',
  'email': 'aisyah@example.com',
  'consent': {'sms': true, 'email': false, 'whatsapp': true},
  ...with_,
};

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
  group('MemberCaptured', () {
    test('reads and writes the payload as sent', () {
      final command = MemberCaptured.fromPayload(_capture());
      expect(command.toPayload(), _capture());
    });

    test('takes a null name and email', () {
      final payload = _capture(with_: {'first_name': null, 'email': null});
      expect(MemberCaptured.fromPayload(payload).toPayload(), payload);
    });

    test('is read with PHP strictness', () {
      final problems = _problems(
        MemberCaptured.fromPayload,
        _capture(
          with_: {
            'phone': '0123456789',
            'email': 'not an email',
            'first_name': '',
            'consent': {'sms': 'yes', 'email': true},
            'extra': 1,
          },
        ),
      );
      expect(
        problems.keys,
        unorderedEquals([
          'phone',
          'email',
          'first_name',
          'consent.sms',
          'consent.whatsapp',
          'extra',
        ]),
      );
    });

    test('a problem never repeats the personal data', () {
      final problems = _problems(
        MemberCaptured.fromPayload,
        _capture(with_: {'phone': '012-345', 'email': 'aisyah at example'}),
      );
      final text = problems.values.join(' ');
      expect(text, isNot(contains('012-345')));
      expect(text, isNot(contains('aisyah')));
    });

    test('is not printed with its personal data', () {
      final text = MemberCaptured.fromPayload(_capture()).toString();
      expect(text, isNot(contains('+6012')));
      expect(text, isNot(contains('Aisyah')));
      expect(text, isNot(contains('example.com')));
    });

    test('redact strips the phone, name and email, keeps the consent', () {
      final envelope = CommandEnvelope(
        commandId: '0193b000-0000-7000-8000-00000000c001',
        sequence: 4,
        type: 'MemberCaptured',
        occurredAt: DateTime.utc(2026, 12, 10, 6),
        staffId: '0193a000-0000-7000-8000-000000000101',
        approval: null,
        payload: _capture(),
      );
      final redacted = MemberCaptured.redact(envelope);

      expect(redacted.payload, {
        'order_id': _order,
        'phone': null,
        'first_name': null,
        'email': null,
        'consent': {'sms': true, 'email': false, 'whatsapp': true},
      });
      expect(redacted.commandId, envelope.commandId);
      expect(redacted.sequence, 4);
      expect(redacted.toJson().toString(), isNot(contains('Aisyah')));
    });

    test('redact leaves other commands as they are', () {
      final envelope = CommandEnvelope(
        commandId: '0193b000-0000-7000-8000-00000000c001',
        sequence: 4,
        type: 'MemberUnlinked',
        occurredAt: DateTime.utc(2026, 12, 10, 6),
        staffId: '0193a000-0000-7000-8000-000000000101',
        approval: null,
        payload: const {'order_id': _order},
      );
      expect(identical(MemberCaptured.redact(envelope), envelope), isTrue);
    });
  });

  group('the other new commands', () {
    test('MemberLinked needs a UUID member and nothing more', () {
      const member = '0193a000-0000-4000-8000-000000000a01';
      final payload = {'order_id': _order, 'member_id': member};
      expect(MemberLinked.fromPayload(payload).toPayload(), payload);
      expect(
        _problems(MemberLinked.fromPayload, {
          'order_id': _order,
          'member_id': 'x',
          'phone': '+60123456789',
        }).keys,
        unorderedEquals(['member_id', 'phone']),
      );
    });

    test('MemberUnlinked names the order only', () {
      expect(
        MemberUnlinked.fromPayload(const {'order_id': _order}).orderId,
        _order,
      );
      expect(_problems(MemberUnlinked.fromPayload, {'order_id': 'x'}).keys, [
        'order_id',
      ]);
    });

    test('RoundStatusSet moves to preparing, ready or collected', () {
      for (final status in ['preparing', 'ready', 'collected']) {
        final payload = {
          'order_id': _order,
          'round_id': _round,
          'status': status,
        };
        expect(RoundStatusSet.fromPayload(payload).toPayload(), payload);
      }
      expect(
        _problems(RoundStatusSet.fromPayload, {
          'order_id': _order,
          'round_id': _round,
          'status': 'new',
        }).keys,
        ['status'],
      );
    });

    test('RoundUncollected names the order and the round', () {
      final payload = {'order_id': _order, 'round_id': _round};
      expect(RoundUncollected.fromPayload(payload).toPayload(), payload);
      expect(
        _problems(RoundUncollected.fromPayload, {'order_id': _order}).keys,
        ['round_id'],
      );
    });

    test('are read by SyncCommand.parse', () {
      expect(
        CommandTypes.known,
        containsAll(['MemberLinked', 'RoundStatusSet']),
      );
    });
  });

  test('a round is in the kitchen until it is collected', () {
    Round round(RoundStatus status) => Round(
      id: _round,
      sentAt: DateTime.utc(2026, 12, 10),
      sentBy: 'a',
      deviceId: 'b',
      status: status,
      statusAt: DateTime.utc(2026, 12, 10),
    );
    expect(round(RoundStatus.newRound).inKitchen, isTrue);
    expect(round(RoundStatus.preparing).inKitchen, isTrue);
    expect(round(RoundStatus.ready).inKitchen, isTrue);
    expect(round(RoundStatus.collected).inKitchen, isFalse);
  });
}
