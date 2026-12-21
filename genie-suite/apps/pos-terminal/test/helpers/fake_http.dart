import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// Answers every request with [respond], and keeps the requests.
class FakeAdapter implements HttpClientAdapter {
  new(this.respond);

  ResponseBody Function(RequestOptions options) respond;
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

/// A JSON answer.
ResponseBody jsonBody(
  int status,
  Object? body, {
  String type = 'application/json',
  Map<String, String> headers = const {},
}) => ResponseBody.fromString(
  body == null ? '' : jsonEncode(body),
  status,
  headers: {
    if (body != null) Headers.contentTypeHeader: [type],
    for (final MapEntry(:key, :value) in headers.entries) key: [value],
  },
);

/// A problem document.
ResponseBody problemBody(
  int status,
  String code, {
  Map<String, Object?> extra = const {},
  Map<String, String> headers = const {},
}) => jsonBody(
  status,
  {
    'type': 'about:blank',
    'title': 'Problem',
    'status': status,
    'detail': code,
    'code': code,
    ...extra,
  },
  type: 'application/problem+json',
  headers: headers,
);

/// No answer at all.
Never unreachable(RequestOptions options) =>
    throw DioException.connectionError(requestOptions: options, reason: 'down');

/// The terminal API's JSON for the fixtures' shapes.
Map<String, Object?> pairedJson({String token = 'tok-1'}) => {
  'device_token': token,
  'device': {'id': 'dev-1', 'name': 'Samsung SM-X200', 'last_sequence': 0},
  'outlet': {
    'id': 'out-mvm',
    'name': 'Mid Valley Megamall',
    'timezone': 'Asia/Kuala_Lumpur',
  },
  'business_day': {
    'id': 'bd-1',
    'business_date': '2026-12-10',
    'status': 'open',
  },
  'counter': {
    'id': 'ctr-1',
    'name': 'Counter 1',
    'number': 1,
    'last_order_number': 12,
  },
  'tenant_id': 3,
  'receipt_base_url': 'https://receipts.example.test',
  'members': false,
  'tax_invoices': false,
};

Map<String, Object?> staffJson(
  String id,
  String name, {
  String role = 'cashier',
  List<String> permissions = const [],
  String pinHash =
      r'$2b$04$abcdefghijklmnopqrstuuJ6sVvK8oO7r1oZ0VdZz5p5rP3s0bq1W',
}) => {
  'id': id,
  'code': 'HH-$id',
  'name': name,
  'short_name': '${name.split(' ').first} ${name.split(' ').last[0]}.',
  'role': role,
  'permissions': permissions,
  'pin_hash': pinHash,
  'pin_changed_at': '2026-11-01T00:00:00Z',
};
