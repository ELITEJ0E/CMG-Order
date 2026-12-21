import 'package:dio/dio.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/app_version.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:pos_terminal/core/network/device_token.dart';
import 'package:pos_terminal/core/network/request_id.dart';
import 'package:pos_terminal/core/network/update_required.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart';

part 'api_client.g.dart';

/// A [Dio] for the terminal API (`<origin>/api/terminal/v1/`).
///
/// Every request carries a `Genie-Request-Id` and a `Genie-App-Version`,
/// every request but the pairing's and the clock's carries the device token ([deviceToken]), and
/// every failure reaches the caller as a [DioException] whose `error` is an
/// [ApiFailure]; [apiCall] unwraps it. The generated [TerminalApi] takes
/// this same [Dio].
Dio createTerminalDio(
  AppConfig config, {
  HttpClientAdapter? adapter,
  DeviceTokenInterceptor? deviceToken,
  AppVersionInterceptor? appVersion,
  UpdateRequiredInterceptor? updateRequired,
}) {
  final dio = Dio(
    BaseOptions(
      baseUrl: config.terminalApiUrl.toString(),
      connectTimeout: const Duration(seconds: 5),
      sendTimeout: const Duration(seconds: 10),
      receiveTimeout: const Duration(seconds: 10),
      headers: {'Accept': 'application/json'},
    ),
  );
  if (adapter != null) dio.httpClientAdapter = adapter;
  dio.interceptors.addAll([
    RequestIdInterceptor(),
    ?appVersion,
    ?deviceToken,
    ?updateRequired,
    ApiErrorInterceptor(),
  ]);
  return dio;
}

/// Turns every dio error into one carrying an [ApiFailure].
class ApiErrorInterceptor extends Interceptor {
  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    handler.next(err.copyWith(error: ApiFailure.from(err)));
  }
}

/// Runs a call to the backend and throws an [ApiFailure] if it fails, so the
/// data layer's callers never see dio.
///
/// A success whose body the generated client cannot read (a field missing or
/// of another type: the backend is not the contract's) is an
/// [ApiBadResponse] with no status.
Future<T> apiCall<T>(Future<T> Function() call) async {
  try {
    return await call();
  } on DioException catch (e) {
    throw ApiFailure.from(e);
    // The generated models cast JSON (`as String`) and throw a TypeError or
    // an ArgumentError on a body outside the contract; nothing else in a
    // call throws them.
    // ignore: avoid_catching_errors
  } on TypeError {
    throw const ApiBadResponse(status: null);
    // As above: a missing required field in a generated model.
    // ignore: avoid_catching_errors
  } on ArgumentError {
    throw const ApiBadResponse(status: null);
  } on FormatException {
    throw const ApiBadResponse(status: null);
  }
}

@Riverpod(keepAlive: true)
Dio terminalDio(Ref ref) {
  final dio = createTerminalDio(
    ref.watch(appConfigProvider),
    deviceToken: DeviceTokenInterceptor(
      credentials: ref.watch(deviceCredentialsProvider),
      onRevoked: () => ref.read(deviceRevocationsProvider.notifier).report(),
    ),
    appVersion: AppVersionInterceptor(
      version: () => ref.read(appVersionProvider.future),
    ),
    updateRequired: UpdateRequiredInterceptor(
      onRequired: (minimum) =>
          ref.read(appUpdateRequiredProvider.notifier).report(minimum),
      onCurrent: () {
        if (ref.read(appUpdateRequiredProvider) != null) {
          ref.read(appUpdateRequiredProvider.notifier).clear();
        }
      },
    ),
  );
  ref.onDispose(dio.close);
  return dio;
}

/// The generated client over [terminalDioProvider]'s [Dio].
@Riverpod(keepAlive: true)
TerminalApi terminalApi(Ref ref) => TerminalApi(ref.watch(terminalDioProvider));
