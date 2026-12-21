import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/device_token.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';

import '../../helpers/api_container.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/photos.dart';
import '../../helpers/staff_fixtures.dart';

final PairingCode _code = PairingCode.tryParse('ABCD2345')!;

void main() {
  group('PairingCode', () {
    test('reads what staff type, ignoring case, spaces and dashes', () {
      expect(PairingCode.tryParse('abcd-2345')?.value, 'ABCD2345');
      expect(PairingCode.tryParse(' ABCD 2345 ')?.value, 'ABCD2345');
    });

    test('refuses a wrong length or a character outside the alphabet', () {
      expect(PairingCode.tryParse('ABCD234'), isNull);
      expect(PairingCode.tryParse('ABCD23450'), isNull);
      // 0, 1, I, L and O are left out.
      expect(PairingCode.tryParse('ABCD2340'), isNull);
      expect(PairingCode.tryParse('ABCD234I'), isNull);
    });
  });

  group('pairing', () {
    test(
      'sends the code with a key and no token, and keeps what it gets',
      () async {
        final api = ApiHarness(respond: (_) => jsonBody(201, pairedJson()));
        final repository = api.container.read(deviceRepositoryProvider);

        final device = await repository.pair(_code);

        final request = api.adapter.requests.single;
        expect(request.method, 'POST');
        expect(
          request.uri.toString(),
          'http://10.0.2.2:8004/api/terminal/v1/devices/pair',
        );
        expect(request.headers['Idempotency-Key'], isNotEmpty);
        expect(request.headers['Authorization'], isNull);
        expect(jsonDecode(request.data as String), {
          'code': 'ABCD2345',
          'name': 'Samsung SM-X200',
          'platform': 'android',
          'app_version': '0.1.0+1',
        });

        expect(device.counterName, 'Counter 1');
        expect(device.outletName, 'Mid Valley Megamall');
        expect(device.lastOrderNumber, 12);
        expect(device.businessDate, '2026-12-10');
        expect(api.credentials.token, 'tok-1');
        expect(api.credentials.pending, isNull);
        expect(await repository.current(), device);
      },
    );

    test('a retry after no answer sends the same key', () async {
      final api = ApiHarness(respond: unreachable);
      final repository = api.container.read(deviceRepositoryProvider);

      await expectLater(repository.pair(_code), throwsA(isA<ApiUnreachable>()));
      api.adapter.respond = (_) => jsonBody(201, pairedJson());
      await repository.pair(_code);

      final keys = [
        for (final r in api.adapter.requests) r.headers['Idempotency-Key'],
      ];
      expect(keys[0], keys[1]);
    });

    test('another code is another pairing, with a new key', () async {
      final api = ApiHarness(respond: unreachable);
      final repository = api.container.read(deviceRepositoryProvider);

      await expectLater(repository.pair(_code), throwsA(isA<ApiUnreachable>()));
      await expectLater(
        repository.pair(PairingCode.tryParse('WXYZ6789')!),
        throwsA(isA<ApiUnreachable>()),
      );

      final keys = {
        for (final r in api.adapter.requests) r.headers['Idempotency-Key'],
      };
      expect(keys, hasLength(2));
    });

    test('a refusal ends the pairing in flight', () async {
      final api = ApiHarness(
        respond: (_) => problemBody(422, 'counter_has_device'),
      );
      final repository = api.container.read(deviceRepositoryProvider);

      await expectLater(
        repository.pair(_code),
        throwsA(
          isA<ApiProblem>().having((p) => p.code, 'code', 'counter_has_device'),
        ),
      );
      expect(api.credentials.pending, isNull);
      expect(api.credentials.token, isNull);
      expect(await repository.current(), isNull);
    });

    test(
      'a token with no device stored is a pairing cut short: cleared',
      () async {
        final api = ApiHarness();
        api.credentials.token = 'orphan';
        expect(
          await api.container.read(deviceRepositoryProvider).current(),
          isNull,
        );
        expect(api.credentials.token, isNull);
      },
    );
  });

  group('the sync count', () {
    test("pairing starts it at the server's last_sequence", () async {
      final paired = pairedJson();
      (paired['device']! as Map<String, Object?>)['last_sequence'] = 12;
      final api = ApiHarness(respond: (_) => jsonBody(201, paired));
      await api.container.read(deviceRepositoryProvider).pair(_code);

      final state = await api.database
          .select(api.database.syncState)
          .getSingle();
      expect(state.deviceId, 'dev-1');
      expect(state.lastIssuedSequence, 12);
      expect(state.cursor, isNull);
    });

    test('GET /device raises it, never lowers it', () async {
      final api = ApiHarness(respond: (_) => jsonBody(201, pairedJson()));
      final repository = api.container.read(deviceRepositoryProvider);
      await repository.pair(_code);
      final identity = {...pairedJson()}..remove('device_token');
      Future<int> issuedAfter(int serverLast) async {
        (identity['device']! as Map<String, Object?>)['last_sequence'] =
            serverLast;
        api.adapter.respond = (_) => jsonBody(200, identity);
        await repository.refresh();
        return (await api.database.select(api.database.syncState).getSingle())
            .lastIssuedSequence;
      }

      expect(await issuedAfter(9), 9);
      expect(await issuedAfter(4), 9);
    });
  });

  group('the tax invoices (B14a)', () {
    test('pairing and GET /device keep whether the outlet issues '
        'them', () async {
      final api = ApiHarness(
        respond: (_) => jsonBody(201, {...pairedJson(), 'tax_invoices': true}),
      );
      final repository = api.container.read(deviceRepositoryProvider);
      expect((await repository.pair(_code)).taxInvoices, isTrue);

      final identity = {...pairedJson()}..remove('device_token');
      api.adapter.respond = (_) =>
          jsonBody(200, {...identity, 'tax_invoices': false});
      expect((await repository.refresh())!.taxInvoices, isFalse);

      api.adapter.respond = (_) =>
          jsonBody(200, {...identity, 'tax_invoices': true});
      expect((await repository.refresh())!.taxInvoices, isTrue);
    });
  });

  test('pairing and GET /device keep whether the Tenant has members '
      '(B11)', () async {
    final api = ApiHarness(
      respond: (_) => jsonBody(201, {...pairedJson(), 'members': true}),
    );
    final repository = api.container.read(deviceRepositoryProvider);
    expect((await repository.pair(_code)).members, isTrue);

    final identity = {...pairedJson()}..remove('device_token');
    for (final members in [false, true]) {
      api.adapter.respond = (_) =>
          jsonBody(200, {...identity, 'members': members});
      expect((await repository.refresh())!.members, members);
    }
  });

  group('the device token', () {
    Future<ApiHarness> paired(
      ResponseBody Function(RequestOptions) then,
    ) async {
      final api = ApiHarness(respond: (_) => jsonBody(201, pairedJson()));
      await api.container.read(deviceRepositoryProvider).pair(_code);
      api.adapter.respond = then;
      return api;
    }

    test('goes on every request but pairing and the clock', () async {
      final api = await paired(
        (o) => o.path.contains('time')
            ? jsonBody(200, {'now': '2026-12-10T06:28:00Z'})
            : jsonBody(200, {'data': <Object?>[]}),
      );
      await api.container.read(staffRepositoryProvider).refresh();
      await api.container.read(terminalApiProvider).time.terminalTime();

      final [staff, time] = api.adapter.requests.sublist(1);
      expect(staff.uri.path, '/api/terminal/v1/staff');
      expect(staff.headers['Authorization'], 'Bearer tok-1');
      expect(time.headers['Authorization'], isNull);
    });

    test(
      'revoked: the device forgets its token and data, and unpairs',
      () async {
        final api = await paired(
          (_) => problemBody(401, 'invalid_device_token'),
        );
        final container = api.container;
        final sessions = <Object?>[];
        container.listen(
          deviceSessionProvider,
          (_, next) => sessions.add(next.value),
          fireImmediately: true,
        );
        await container.read(deviceSessionProvider.future);
        container.read(signedInStaffProvider.notifier).signIn(aisyah);

        await expectLater(
          container.read(staffRepositoryProvider).refresh(),
          throwsA(isA<ApiProblem>()),
        );
        await pumpEventQueue();

        expect(api.credentials.token, isNull);
        expect(await api.database.select(api.database.devices).get(), isEmpty);
        expect(container.read(deviceSessionProvider).value, isNull);
        expect(container.read(signedInStaffProvider), isNull);
      },
    );

    test('unpairing (revoked or not) empties the photo folder', () async {
      final folder = photoFolder();
      File('${folder.path}/a.jpg').writeAsBytesSync([1, 2, 3]);
      Directory('${folder.path}/sub').createSync();
      final api = ApiHarness(
        respond: (_) => jsonBody(201, pairedJson()),
        overrides: [
          catalogPhotoDirectoryProvider.overrideWith((ref) async => folder),
        ],
      );
      final repository = api.container.read(deviceRepositoryProvider);
      await repository.pair(_code);

      await repository.forget();

      expect(folder.listSync(), isEmpty);
      expect(await api.credentials.readToken(), isNull);
    });

    test('a 401 to a request sent without a token unpairs nothing', () async {
      final api = ApiHarness(
        respond: (_) => problemBody(401, 'invalid_device_token'),
      );
      api.container.read(deviceSessionProvider);
      await expectLater(
        api.container.read(terminalApiProvider).time.terminalTime(),
        throwsA(isA<DioException>()),
      );
      expect(api.container.read(deviceRevocationsProvider), 0);
    });
  });
}
