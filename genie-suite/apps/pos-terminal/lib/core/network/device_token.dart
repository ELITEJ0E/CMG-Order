import 'package:dio/dio.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'device_token.g.dart';

/// The problem code of a token the backend no longer knows: the device was
/// revoked in the Back Office (or its counter or outlet closed).
const invalidDeviceTokenCode = 'invalid_device_token';

/// Puts the device token on every request but the two that work without one
/// (`devices/pair`, `time`), and reports a revoked token.
///
/// A 401 `invalid_device_token` to a request that carried a token means the
/// device was revoked: [onRevoked] runs (the app forgets the token and its
/// data, and goes back to pairing), and the error carries on to the caller.
class DeviceTokenInterceptor extends Interceptor {
  new({required this.credentials, required this.onRevoked});

  /// The terminal API's paths that need no token.
  static const tokenlessPaths = {'devices/pair', 'time'};

  final DeviceCredentials credentials;
  final void Function() onRevoked;

  static String _path(RequestOptions options) {
    var path = options.path;
    while (path.startsWith('/')) {
      path = path.substring(1);
    }
    return path;
  }

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    if (!tokenlessPaths.contains(_path(options))) {
      final token = await credentials.readToken();
      if (token != null) options.headers['Authorization'] = 'Bearer $token';
    }
    handler.next(options);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final failure = ApiFailure.from(err);
    if (failure is ApiProblem &&
        failure.status == 401 &&
        failure.code == invalidDeviceTokenCode &&
        err.requestOptions.headers['Authorization'] != null) {
      onRevoked();
    }
    handler.next(err);
  }
}

/// Counts the backend's answers that this device's token is revoked. The
/// device session listens, and unpairs the device on the first.
@Riverpod(keepAlive: true)
class DeviceRevocations extends _$DeviceRevocations {
  @override
  int build() => 0;

  void report() => state++;
}
