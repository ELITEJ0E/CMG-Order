import 'package:dio/dio.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'update_required.g.dart';

/// The problem code of a build below the backend's minimum version (426).
const appUpdateRequiredCode = 'app_update_required';

/// Whether [problem] is the backend refusing this build as out of date.
bool isAppUpdateRequired(ApiProblem problem) =>
    problem.status == 426 && problem.code == appUpdateRequiredCode;

/// Reports a 426 `app_update_required`, and a success of a call the gate
/// covers. The calls it leaves out (`sync/commands`, `time`, pairing) tell
/// nothing about the build, so their successes do not clear it.
class UpdateRequiredInterceptor extends Interceptor {
  new({required this.onRequired, required this.onCurrent});

  static const _ungated = {'sync/commands', 'time', 'devices/pair'};

  final void Function(String? minimumVersion) onRequired;
  final void Function() onCurrent;

  static String _path(RequestOptions options) {
    var path = options.path;
    while (path.startsWith('/')) {
      path = path.substring(1);
    }
    return path;
  }

  @override
  void onResponse(
    Response<dynamic> response,
    ResponseInterceptorHandler handler,
  ) {
    if (!_ungated.contains(_path(response.requestOptions))) onCurrent();
    handler.next(response);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final failure = ApiFailure.from(err);
    if (failure is ApiProblem && isAppUpdateRequired(failure)) {
      final minimum = failure.extensions['minimum_version'];
      onRequired(minimum is String ? minimum : null);
    }
    handler.next(err);
  }
}

/// Whether the backend has asked for a newer build, and the minimum it
/// named. The banner and the lock screen show it; selling goes on.
@Riverpod(keepAlive: true)
class AppUpdateRequired extends _$AppUpdateRequired {
  @override
  ({String? minimumVersion})? build() => null;

  void report(String? minimumVersion) =>
      state = (minimumVersion: minimumVersion);

  void clear() => state = null;
}
