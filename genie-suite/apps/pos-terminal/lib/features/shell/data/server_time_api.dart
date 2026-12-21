import 'package:dio/dio.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/request_id.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'server_time_api.g.dart';

/// `GET /api/terminal/v1/time`: the server's time. It needs no device token,
/// so the POS uses it to tell whether the backend is reachable.
class ServerTimeApi {
  new(this._dio);

  final Dio _dio;

  /// The server's time, in UTC. Throws an [ApiFailure].
  Future<DateTime> now({Duration? timeout}) => apiCall(() async {
    final response = await _dio.get<Map<String, Object?>>(
      'time',
      options: Options(receiveTimeout: timeout, sendTimeout: timeout),
    );
    final raw = response.data?['now'];
    final parsed = raw is String ? DateTime.tryParse(raw) : null;
    if (parsed == null) {
      throw ApiBadResponse(
        status: response.statusCode,
        requestId: response.headers.value(requestIdHeader),
      );
    }
    return parsed.toUtc();
  });
}

@Riverpod(keepAlive: true)
ServerTimeApi serverTimeApi(Ref ref) =>
    ServerTimeApi(ref.watch(terminalDioProvider));
