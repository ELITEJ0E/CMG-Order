import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';

/// The header that traces a request through the backend's logs. The backend
/// echoes it on the response (and puts it in a problem's `request_id`).
const requestIdHeader = 'Genie-Request-Id';

/// Gives every request a `Genie-Request-Id` (a UUIDv7) unless it has one.
///
/// A retry of the same [RequestOptions] keeps its ID, as the contract asks:
/// "the same on each retry of it".
class RequestIdInterceptor extends Interceptor {
  new({String Function()? newId}) : _newId = newId ?? const Uuid().v7;

  final String Function() _newId;

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    options.headers.putIfAbsent(requestIdHeader, _newId);
    handler.next(options);
  }
}
