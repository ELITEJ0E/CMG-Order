import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:pos_terminal/core/network/request_id.dart';

/// Why a call to the backend failed, as the app acts on it.
///
/// - [ApiProblem]: the backend answered with an RFC 9457 problem document;
///   its `code` is stable, so code branches on it.
/// - [ApiUnreachable]: no answer (no network, refused, timed out). The POS
///   carries on offline.
/// - [ApiBadResponse]: an answer that is neither a success nor a problem
///   document (a proxy's error page, a body that is not the contract's).
sealed class ApiFailure implements Exception {
  const new({this.requestId});

  /// Maps a dio error. A [DioException] already carrying an [ApiFailure]
  /// (from `ApiErrorInterceptor`) gives that one back.
  factory from(DioException error) {
    final carried = error.error;
    if (carried is ApiFailure) return carried;

    final requestId =
        error.response?.headers.value(requestIdHeader) ??
        error.requestOptions.headers[requestIdHeader] as String?;
    final response = error.response;

    if (response == null) {
      return ApiUnreachable(kind: error.type, requestId: requestId);
    }
    final problem = ApiProblem.tryParse(
      response.data,
      requestId: requestId,
      retryAfter: _retryAfter(response.headers.value('retry-after')),
    );
    if (problem != null) return problem;
    return ApiBadResponse(status: response.statusCode, requestId: requestId);
  }

  /// The request's `Genie-Request-Id`, to quote to support.
  final String? requestId;

  /// `Retry-After` in seconds (the API never sends the date form).
  static Duration? _retryAfter(String? header) {
    final seconds = header == null ? null : int.tryParse(header.trim());
    return seconds == null || seconds < 0 ? null : Duration(seconds: seconds);
  }
}

/// An `application/problem+json` answer.
@immutable
final class ApiProblem extends ApiFailure {
  const new({
    required this.status,
    required this.code,
    required this.title,
    required this.detail,
    super.requestId,
    this.errors = const {},
    this.extensions = const {},
    this.retryAfter,
  });

  /// The members every problem document has; anything else is an
  /// [extensions] member.
  static const _standardMembers = {
    'type',
    'title',
    'status',
    'detail',
    'code',
    'request_id',
    'errors',
  };

  /// Reads a problem document, or gives null if [body] is not one (it needs
  /// at least an integer `status` and a string `code`).
  static ApiProblem? tryParse(
    Object? body, {
    String? requestId,
    Duration? retryAfter,
  }) {
    if (body is! Map<String, Object?>) return null;
    final status = body['status'];
    final code = body['code'];
    if (status is! int || code is! String) return null;

    final title = body['title'];
    final detail = body['detail'];
    final bodyRequestId = body['request_id'];
    return ApiProblem(
      status: status,
      code: code,
      title: title is String ? title : '',
      detail: detail is String ? detail : '',
      requestId: bodyRequestId is String ? bodyRequestId : requestId,
      errors: _fieldErrors(body['errors']),
      extensions: {
        for (final MapEntry(:key, :value) in body.entries)
          if (!_standardMembers.contains(key)) key: value,
      },
      retryAfter: retryAfter,
    );
  }

  static Map<String, List<String>> _fieldErrors(Object? raw) {
    if (raw is! Map<String, Object?>) return const {};
    return {
      for (final MapEntry(:key, :value) in raw.entries)
        if (value is List<Object?>) key: value.whereType<String>().toList(),
    };
  }

  /// The HTTP status, repeated in the body.
  final int status;

  /// What went wrong, for code: stable (`not_found`, `validation_failed`,
  /// `invalid_device_token`, …).
  final String code;

  /// The HTTP status phrase.
  final String title;

  /// What went wrong, for people, in English. Never shown to a cashier as
  /// is: the app words its own message from [code].
  final String detail;

  /// For `validation_failed`: what is wrong, by field.
  final Map<String, List<String>> errors;

  /// The members a code adds, such as `pin_incorrect`'s `tries_left`.
  final Map<String, Object?> extensions;

  /// For a 429 (`too_many_requests`, `pin_change_locked`): how long to wait,
  /// from the `Retry-After` header.
  final Duration? retryAfter;

  /// `pin_incorrect`'s `tries_left`: wrong current PINs left before changing
  /// the PIN locks.
  int? get triesLeft => switch (extensions['tries_left']) {
    final int n => n,
    _ => null,
  };

  @override
  bool operator ==(Object other) =>
      other is ApiProblem &&
      other.status == status &&
      other.code == code &&
      other.title == title &&
      other.detail == detail &&
      other.requestId == requestId &&
      other.retryAfter == retryAfter &&
      _sameErrors(other.errors, errors) &&
      mapEquals(other.extensions, extensions);

  @override
  int get hashCode => Object.hash(status, code, title, detail, requestId);

  static bool _sameErrors(
    Map<String, List<String>> a,
    Map<String, List<String>> b,
  ) =>
      a.length == b.length &&
      a.entries.every((e) => listEquals(b[e.key], e.value));

  @override
  String toString() => 'ApiProblem($status $code: $detail, $requestId)';
}

/// No answer from the backend.
final class ApiUnreachable extends ApiFailure {
  const new({required this.kind, super.requestId});

  /// How it failed: a timeout, a refused connection, a bad certificate, …
  final DioExceptionType kind;

  @override
  String toString() => 'ApiUnreachable(${kind.name}, $requestId)';
}

/// An answer outside the contract.
final class ApiBadResponse extends ApiFailure {
  const new({required this.status, super.requestId});

  /// The HTTP status, or null when a success's body could not be read.
  final int? status;

  @override
  String toString() => 'ApiBadResponse($status, $requestId)';
}
