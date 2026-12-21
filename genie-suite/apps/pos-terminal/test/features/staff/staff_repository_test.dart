import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';

import '../../helpers/api_container.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/fakes.dart';
import '../../helpers/staff_fixtures.dart';

void main() {
  late ApiHarness api;
  late StaffRepository staff;

  setUp(() async {
    api = ApiHarness(respond: (_) => jsonBody(201, pairedJson()));
    await api.container
        .read(deviceRepositoryProvider)
        .pair(PairingCode.tryParse('ABCD2345')!);
    staff = api.container.read(staffRepositoryProvider);
  });

  ResponseBody list(List<Map<String, Object?>> members, {String? etag}) =>
      jsonBody(200, {'data': members}, headers: {'etag': ?etag});

  group('the staff list', () {
    test("is kept in the order sent, with each one's permissions", () async {
      api.adapter.respond = (_) => list([
        staffJson('s1', 'Aisyah Rahman'),
        staffJson(
          's2',
          'Faizal Rahman',
          role: 'outlet_manager',
          permissions: ['refund', 'open_drawer'],
        ),
      ], etag: '"v1"');

      expect(await staff.refresh(), isTrue);

      final stored = await staff.watchAll().first;
      expect(
        [for (final s in stored) s.name],
        ['Aisyah Rahman', 'Faizal Rahman'],
      );
      expect(stored[1].role, 'outlet_manager');
      expect(stored[1].permissions, ['refund', 'open_drawer']);
      expect(stored[1].shortName, 'Faizal R.');
    });

    test('sends the last ETag, and a 304 keeps the list', () async {
      api.adapter.respond = (_) =>
          list([staffJson('s1', 'Aisyah Rahman')], etag: '"v1"');
      await staff.refresh();

      api.adapter.respond = (_) => jsonBody(304, null);
      expect(await staff.refresh(), isFalse);

      expect(api.adapter.requests.last.headers['If-None-Match'], '"v1"');
      expect(await staff.watchAll().first, hasLength(1));
    });

    test('a new list replaces the old one: someone removed is gone', () async {
      api.adapter.respond = (_) => list([
        staffJson('s1', 'Aisyah Rahman'),
        staffJson('s2', 'Hafiz Abdullah'),
      ], etag: '"v1"');
      await staff.refresh();
      api.adapter.respond = (_) =>
          list([staffJson('s2', 'Hafiz Abdullah')], etag: '"v2"');
      await staff.refresh();

      expect([for (final s in await staff.watchAll().first) s.id], ['s2']);
    });

    test('with no device paired, nothing is asked', () async {
      await api.container.read(deviceRepositoryProvider).forget();
      final asked = api.adapter.requests.length;
      expect(await staff.refresh(), isFalse);
      expect(api.adapter.requests, hasLength(asked));
    });
  });

  group('changing a PIN', () {
    setUp(() async {
      api.adapter.respond = (_) =>
          list([staffJson('s1', 'Aisyah Rahman')], etag: '"v1"');
      await staff.refresh();
    });

    test('sends both PINs and stores the new hash', () async {
      final hash = priya.pinHash;
      api.adapter.respond = (_) =>
          jsonBody(200, staffJson('s1', 'Aisyah Rahman', pinHash: hash));

      final updated = await staff.changePin(
        staffId: 's1',
        currentPin: '142142',
        newPin: priyaPin,
      );

      final request = api.adapter.requests.last;
      expect(request.method, 'PUT');
      expect(request.uri.path, '/api/terminal/v1/staff/s1/pin');
      expect(jsonDecode(request.data as String), {
        'current_pin': '142142',
        'new_pin': priyaPin,
      });
      expect(updated.pinHash, hash);
      expect(updated.position, 0);
      expect((await staff.watchAll().first).single.pinHash, hash);
    });

    test('a wrong current PIN says how many tries are left', () async {
      api.adapter.respond = (_) =>
          problemBody(422, 'pin_incorrect', extra: {'tries_left': 2});
      await expectLater(
        staff.changePin(staffId: 's1', currentPin: '000000', newPin: priyaPin),
        throwsA(
          isA<ApiProblem>()
              .having((p) => p.code, 'code', 'pin_incorrect')
              .having((p) => p.triesLeft, 'triesLeft', 2),
        ),
      );
    });

    test('locked: says when it may be tried again', () async {
      api.adapter.respond = (_) => problemBody(
        429,
        'pin_change_locked',
        headers: {'retry-after': '300'},
      );
      await expectLater(
        staff.changePin(staffId: 's1', currentPin: '000000', newPin: priyaPin),
        throwsA(
          isA<ApiProblem>()
              .having((p) => p.code, 'code', 'pin_change_locked')
              .having(
                (p) => p.retryAfter,
                'retryAfter',
                const Duration(minutes: 5),
              ),
        ),
      );
    });

    test('no answer: a fresh list tells whether it went through', () async {
      final hash = priya.pinHash;
      api.adapter.respond = unreachable;
      await expectLater(
        staff.changePin(staffId: 's1', currentPin: '142142', newPin: priyaPin),
        throwsA(isA<ApiUnreachable>()),
      );

      api.adapter.respond = (_) =>
          list([staffJson('s1', 'Aisyah Rahman', pinHash: hash)], etag: '"v2"');
      expect(
        await staff.pinChangeLanded(
          staffId: 's1',
          newPin: priyaPin,
          check: testPinChecker,
        ),
        isTrue,
      );
      expect(
        await staff.pinChangeLanded(
          staffId: 's1',
          newPin: '369258',
          check: testPinChecker,
        ),
        isFalse,
      );
    });
  });

  test("the fixtures' hashes match their PINs", () {
    expect(PinHash.check(aisyahPin, aisyah.pinHash), isTrue);
    expect(PinHash.check(faizalPin, faizal.pinHash), isTrue);
    expect(PinHash.check(meiLingPin, meiLing.pinHash), isTrue);
    expect(PinHash.check(priyaPin, priya.pinHash), isTrue);
  });
}
