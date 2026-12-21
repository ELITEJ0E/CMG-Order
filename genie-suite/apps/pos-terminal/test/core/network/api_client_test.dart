import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/request_id.dart';
import 'package:pos_terminal/features/shell/data/server_time_api.dart';

/// Answers every request with [respond], and keeps the requests.
class _FakeAdapter implements HttpClientAdapter {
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

ResponseBody _json(
  int status,
  Object body, {
  String type = 'application/json',
  Map<String, String> headers = const {},
}) => ResponseBody.fromString(
  jsonEncode(body),
  status,
  headers: {
    Headers.contentTypeHeader: [type],
    for (final MapEntry(:key, :value) in headers.entries) key: [value],
  },
);

final _config = AppConfig.parse(
  flavor: 'dev',
  apiBaseUrl: 'http://10.0.2.2:8004',
  debugBuild: true,
);

void main() {
  test('requests go to the terminal API with a UUIDv7 request ID', () async {
    final adapter = _FakeAdapter(
      (_) => _json(200, {'now': '2026-12-10T06:28:00.000Z'}),
    );
    final api = ServerTimeApi(createTerminalDio(_config, adapter: adapter));

    expect(await api.now(), DateTime.utc(2026, 12, 10, 6, 28));

    final request = adapter.requests.single;
    expect(request.uri.toString(), 'http://10.0.2.2:8004/api/terminal/v1/time');
    expect(
      request.headers[requestIdHeader],
      matches(RegExp('^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-')),
    );
  });

  test('a request that has an ID keeps it, as a retry must', () async {
    final adapter = _FakeAdapter((_) => _json(200, {'ok': true}));
    final dio = createTerminalDio(_config, adapter: adapter);

    await dio.get<Object?>(
      'x',
      options: Options(headers: {requestIdHeader: 'fixed'}),
    );
    expect(adapter.requests.single.headers[requestIdHeader], 'fixed');
  });

  test('a problem+json answer becomes an ApiProblem', () async {
    final adapter = _FakeAdapter(
      (_) => _json(422, {
        'type': 'about:blank',
        'title': 'Unprocessable Content',
        'status': 422,
        'detail': 'The name is missing.',
        'code': 'validation_failed',
        'request_id': 'req-1',
        'errors': {
          'name': ['The name is required.'],
        },
      }, type: 'application/problem+json'),
    );
    final api = ServerTimeApi(createTerminalDio(_config, adapter: adapter));

    await expectLater(
      api.now(),
      throwsA(
        const ApiProblem(
          status: 422,
          code: 'validation_failed',
          title: 'Unprocessable Content',
          detail: 'The name is missing.',
          requestId: 'req-1',
          errors: {
            'name': ['The name is required.'],
          },
        ),
      ),
    );
  });

  test('an error page that is not a problem is an ApiBadResponse', () async {
    final adapter = _FakeAdapter(
      (_) => ResponseBody.fromString(
        '<html>Bad gateway</html>',
        502,
        headers: {
          Headers.contentTypeHeader: ['text/html'],
          requestIdHeader: ['req-2'],
        },
      ),
    );
    final api = ServerTimeApi(createTerminalDio(_config, adapter: adapter));

    await expectLater(
      api.now(),
      throwsA(
        isA<ApiBadResponse>()
            .having((f) => f.status, 'status', 502)
            .having((f) => f.requestId, 'requestId', 'req-2'),
      ),
    );
  });

  test('a success outside the contract is an ApiBadResponse', () async {
    final adapter = _FakeAdapter((_) => _json(200, {'time': 'soon'}));
    final api = ServerTimeApi(createTerminalDio(_config, adapter: adapter));

    await expectLater(
      api.now(),
      throwsA(isA<ApiBadResponse>().having((f) => f.status, 'status', 200)),
    );
  });

  test('no answer is ApiUnreachable, with the request ID sent', () async {
    final adapter = _FakeAdapter(
      (options) => throw DioException.connectionError(
        requestOptions: options,
        reason: 'refused',
      ),
    );
    final api = ServerTimeApi(createTerminalDio(_config, adapter: adapter));

    await expectLater(
      api.now(),
      throwsA(
        isA<ApiUnreachable>()
            .having((f) => f.kind, 'kind', DioExceptionType.connectionError)
            .having((f) => f.requestId, 'requestId', isNotNull),
      ),
    );
  });

  group('ApiProblem.tryParse', () {
    test('needs an integer status and a string code', () {
      expect(ApiProblem.tryParse(null), isNull);
      expect(ApiProblem.tryParse('oops'), isNull);
      expect(ApiProblem.tryParse({'status': '404', 'code': 'x'}), isNull);
      expect(ApiProblem.tryParse({'status': 404}), isNull);
    });

    test('fills what is missing and takes the header request ID', () {
      expect(
        ApiProblem.tryParse({
          'status': 404,
          'code': 'not_found',
        }, requestId: 'from-header'),
        const ApiProblem(
          status: 404,
          code: 'not_found',
          title: '',
          detail: '',
          requestId: 'from-header',
        ),
      );
    });
  });
}
