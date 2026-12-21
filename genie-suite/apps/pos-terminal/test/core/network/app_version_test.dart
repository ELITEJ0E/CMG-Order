import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/app_version.dart';
import 'package:pos_terminal/core/network/update_required.dart';

class _Adapter implements HttpClientAdapter {
  new(this.respond);

  final ResponseBody Function(RequestOptions options) respond;
  final requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    return respond(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody _json(int status, Object body) => ResponseBody.fromString(
  jsonEncode(body),
  status,
  headers: {
    Headers.contentTypeHeader: ['application/json'],
  },
);

ResponseBody _updateRequired() => _json(426, {
  'type': 'about:blank',
  'title': 'Update required',
  'status': 426,
  'detail': 'Update the app.',
  'code': 'app_update_required',
  'minimum_version': '1.2.0',
});

final _config = AppConfig.parse(
  flavor: 'dev',
  apiBaseUrl: 'http://10.0.2.2:8004',
  debugBuild: true,
);

void main() {
  late List<String?> required;
  late int current;

  Dio dio(_Adapter adapter) => createTerminalDio(
    _config,
    adapter: adapter,
    appVersion: AppVersionInterceptor(version: () async => '0.1.0+7'),
    updateRequired: UpdateRequiredInterceptor(
      onRequired: required.add,
      onCurrent: () => current++,
    ),
  );

  setUp(() {
    required = [];
    current = 0;
  });

  test('every request carries the version and build', () async {
    final adapter = _Adapter((_) => _json(200, {}));
    final client = dio(adapter);

    await client.get<Object?>('time');
    await client.get<Object?>('sync/changes');
    await client.post<Object?>('devices/pair');

    expect(adapter.requests, hasLength(3));
    for (final request in adapter.requests) {
      expect(request.headers[appVersionHeader], '0.1.0+7');
    }
  });

  test('a 426 app_update_required is reported with its minimum', () async {
    final client = dio(_Adapter((_) => _updateRequired()));

    await expectLater(
      client.get<Object?>('sync/changes'),
      throwsA(
        isA<DioException>().having(
          (e) => e.error,
          'error',
          isA<ApiProblem>().having((p) => p.status, 'status', 426),
        ),
      ),
    );
    expect(required, ['1.2.0']);
  });

  test(
    'another problem, even a 426 of another code, is not reported',
    () async {
      final client = dio(
        _Adapter(
          (_) => _json(426, {
            'type': 'about:blank',
            'title': 'x',
            'status': 426,
            'detail': 'x',
            'code': 'upgrade',
          }),
        ),
      );

      await expectLater(
        client.get<Object?>('sync/changes'),
        throwsA(isA<DioException>()),
      );
      expect(required, isEmpty);
    },
  );

  test(
    'a success of a gated call clears it; the ungated ones do not',
    () async {
      final client = dio(_Adapter((_) => _json(200, {})));

      await client.post<Object?>('sync/commands');
      await client.get<Object?>('time');
      await client.post<Object?>('devices/pair');
      expect(current, 0);

      await client.get<Object?>('sync/changes');
      expect(current, 1);
    },
  );
}
