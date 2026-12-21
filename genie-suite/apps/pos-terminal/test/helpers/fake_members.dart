import 'dart:async';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:pos_terminal/core/network/api_client.dart';

import 'fake_http.dart';
import 'pump_app.dart' show testConfig;

/// Farah, d03's member: Gold with 2,480 points.
const farahId = '0193b000-0000-4000-8000-0000000000fa';
const farahPhone = '+60123184417';

/// [farahPhone] as the cashier types it.
const farahDigits = '123184417';

/// A member with no name and no tier.
const namelessId = '0193b000-0000-4000-8000-0000000000fb';
const namelessPhone = '+60199998888';

/// A member as the terminal API passes them on.
Map<String, Object?> memberJson({
  String id = farahId,
  String? firstName = 'Farah Z.',
  String? tier = 'Gold',
  int points = 2480,
  String one = 'pt',
  String many = 'pts',
}) => {
  'member_id': id,
  'first_name': firstName,
  'tier': tier == null
      ? null
      : {'code': 'T', 'name': tier, 'multiplier_bp': 12500, 'perk': null},
  'points_balance': points,
  'points_held': 0,
  'points_available': points,
  'points_expiring': null,
  'points_name': {'one': one, 'many': many},
  'next_tier': null,
};

Map<String, Object?> programmeJson({
  String status = 'active',
  List<String> channels = const ['pos', 'mini_program'],
}) => {
  'status': status,
  'version': 3,
  'earn': {'points_per_ringgit': 1, 'channels': channels},
  'tiers': <Object?>[],
  'tier_counting': {
    'period': 'rolling_12',
    'review': 'monthly',
    'move_down': 'one_tier',
  },
  'points_name': {'one': 'pt', 'many': 'pts'},
  'expiry': null,
};

/// The terminal API's member routes (B11), for `FakeAdapter`,
/// `FakeSyncServer` or [asServer].
class FakeMembers implements HttpClientAdapter {
  /// The CDP's members, by phone.
  final byPhone = <String, Map<String, Object?>>{
    farahPhone: memberJson(),
    namelessPhone: memberJson(id: namelessId, firstName: null, tier: null),
  };

  Map<String, Object?> programme = programmeJson();

  /// What the next calls of the member routes answer instead, one each.
  final instead = <ResponseBody Function(RequestOptions)>[];

  /// Holds every answer until it completes.
  Completer<void>? gate;

  final lookups = <RequestOptions>[];
  final signUps = <RequestOptions>[];
  int programmeReads = 0;

  /// Calls dropped by the client while held at the [gate].
  int cancelled = 0;

  /// The member a sign-up makes of a number that has none.
  static const newMemberId = '0193b000-0000-4000-8000-0000000000fc';

  ResponseBody? respond(RequestOptions options) {
    final path = options.uri.path.replaceFirst('/api/terminal/v1', '');
    switch ((options.method, path)) {
      case ('GET', '/members/lookup'):
        lookups.add(options);
        if (instead.isNotEmpty) return instead.removeAt(0)(options);
        final member = byPhone[options.uri.queryParameters['phone']];
        return member == null
            ? problemBody(404, 'member_not_found')
            : jsonBody(200, member);
      case ('POST', '/members'):
        signUps.add(options);
        if (instead.isNotEmpty) return instead.removeAt(0)(options);
        final body = options.data! as Map<String, Object?>;
        final phone = body['phone']! as String;
        final known = byPhone[phone];
        final member = byPhone[phone] ??= memberJson(
          id: newMemberId,
          firstName: body['first_name'] as String?,
          tier: 'Silver',
          points: 0,
        );
        return jsonBody(known == null ? 201 : 200, member);
      case ('GET', '/loyalty/programme'):
        programmeReads++;
        return jsonBody(200, programme);
      case _:
        return null;
    }
  }

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    final answer = respond(options) ?? unreachable(options);
    if (gate case final gate?) {
      unawaited(cancelFuture?.then((_) => cancelled++));
      await gate.future;
    }
    return answer;
  }

  @override
  void close({bool force = false}) {}

  /// The app's server, for a test whose app calls nothing else.
  Override get asServer => terminalDioProvider.overrideWith(
    (ref) => createTerminalDio(testConfig, adapter: this),
  );
}
