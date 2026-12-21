import 'dart:developer' as developer;

import 'package:dio/dio.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/network/request_id.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'members_repository.g.dart';

/// What the CDP, through the terminal API, answered about a number. None
/// says anything of the customer but [MemberFound].
sealed class MemberAnswer {
  const new();
}

/// The member with the number: found, or just signed up.
final class MemberFound extends MemberAnswer {
  const new(this.profile, {this.created = false});

  final MemberProfile profile;

  /// Signed up now; false when the number was a member's already.
  final bool created;
}

final class MemberNotFound extends MemberAnswer {
  const new();
}

/// The CDP does not take the number as a Malaysian mobile.
final class MemberPhoneRefused extends MemberAnswer {
  const new();
}

/// The address of a sign-up is not one.
final class MemberEmailRefused extends MemberAnswer {
  const new();
}

final class TooManySearches extends MemberAnswer {
  const new();
}

/// No answer, or none that can be read: the number can be saved instead.
final class MembersUnavailable extends MemberAnswer {
  const new();
}

/// The counter is in training: no real customer is touched.
final class MembersInTraining extends MemberAnswer {
  const new();
}

/// The Tenant has no CDP (any more).
final class MembersNotOffered extends MemberAnswer {
  const new();
}

/// The CDP's members through the terminal API (B11). It answers in a
/// [MemberAnswer] and never throws; a failure is logged as its code and
/// request ID, nothing of the customer.
class MembersRepository {
  new(this._api, this._dio, {Future<void> Function(Duration)? wait})
    : _wait = wait ?? Future<void>.delayed;

  final api.TerminalApi _api;
  final Dio _dio;
  final Future<void> Function(Duration) _wait;

  /// While the same sign-up still runs on the server: this many more tries,
  /// this far apart.
  static const inProgressRetries = 3;
  static const inProgressWait = Duration(seconds: 1);

  /// The member with the mobile number [phone] (E.164).
  Future<MemberAnswer> lookup(String phone, {CancelToken? cancel}) =>
      _answering('lookup', () async {
        final member = (await apiCall(
          () => _api.members.terminalMembersLookup(
            phone: phone,
            cancelToken: cancel,
          ),
        )).data!;
        return MemberFound(
          MemberProfile(
            memberId: member.memberId,
            firstName: _named(member.firstName),
            tier: _named(member.tier?.name),
            points: member.pointsAvailable,
            pointsOne: member.pointsName.one,
            pointsMany: member.pointsName.many,
          ),
        );
      });

  /// Makes a member of [details], or finds the one their number is already.
  /// A retry of the same details takes the same [idempotencyKey].
  ///
  /// Not the generated `terminalMembersStore`: it fails on the 201 a new
  /// member answers and takes no key.
  Future<MemberAnswer> signUp(
    MemberDetails details, {
    required String staffId,
    required String idempotencyKey,
    CancelToken? cancel,
  }) => _answering('sign-up', () async {
    final requestId = newId();
    for (var tries = 0; ; tries++) {
      try {
        return await apiCall(
          () => _post(details, staffId, idempotencyKey, requestId, cancel),
        );
      } on ApiProblem catch (problem) {
        if (problem.code != 'request_in_progress' ||
            tries == inProgressRetries) {
          rethrow;
        }
        await _wait(inProgressWait);
      }
    }
  });

  Future<MemberFound> _post(
    MemberDetails details,
    String staffId,
    String idempotencyKey,
    String requestId,
    CancelToken? cancel,
  ) async {
    final response = await _dio.post<Object?>(
      'members',
      data: {
        'phone': details.phone,
        'first_name': details.firstName,
        'email': details.email,
        'consent': {
          'sms': details.sms,
          'email': details.emailConsent,
          'whatsapp': details.whatsapp,
        },
        'staff_id': staffId,
      },
      cancelToken: cancel,
      options: Options(
        contentType: Headers.jsonContentType,
        headers: {
          'Idempotency-Key': idempotencyKey,
          requestIdHeader: requestId,
        },
        validateStatus: (status) => status == 200 || status == 201,
      ),
    );
    final member = api.TerminalMembersStoreResponse200.fromJson(
      response.data! as Map<String, Object?>,
    );
    return MemberFound(
      MemberProfile(
        memberId: member.memberId,
        firstName: _named(member.firstName),
        tier: _named(member.tier?.name),
        points: member.pointsAvailable,
        pointsOne: member.pointsName.one,
        pointsMany: member.pointsName.many,
      ),
      created: response.statusCode == 201,
    );
  }

  /// Whether the loyalty programme runs and its points are earned at the
  /// till; null when it cannot be read.
  Future<bool?> pointsAtTill() async {
    try {
      final programme = (await apiCall(_api.members.terminalLoyaltyProgramme))
          .data!;
      return programme.status ==
              api.TerminalLoyaltyProgrammeResponse200Status.active &&
          programme.earn.channels.contains(
            api.TerminalLoyaltyProgrammeResponse200EarnChannelsItem.pos,
          );
    } on ApiFailure catch (failure) {
      _log('programme', failure);
      return null;
    }
  }

  static String? _named(String? text) =>
      text == null || text.trim().isEmpty ? null : text.trim();

  Future<MemberAnswer> _answering(
    String call,
    Future<MemberAnswer> Function() run,
  ) async {
    try {
      return await run();
    } on ApiFailure catch (failure) {
      final answer = _read(failure);
      if (answer is! MemberNotFound) _log(call, failure);
      return answer;
    }
  }

  static MemberAnswer _read(ApiFailure failure) => switch (failure) {
    ApiProblem(code: 'member_not_found') => const MemberNotFound(),
    ApiProblem(code: 'training_mode') => const MembersInTraining(),
    ApiProblem(code: 'cdp_not_entitled') => const MembersNotOffered(),
    ApiProblem(status: 429) => const TooManySearches(),
    ApiProblem(status: 422, :final errors)
        when errors.containsKey('email') && !errors.containsKey('phone') =>
      const MemberEmailRefused(),
    ApiProblem(status: 422, :final code, :final errors)
        when code == 'invalid_phone' || errors.containsKey('phone') =>
      const MemberPhoneRefused(),
    _ => const MembersUnavailable(),
  };

  static void _log(String call, ApiFailure failure) {
    final code = switch (failure) {
      ApiProblem(:final code) => code,
      ApiUnreachable() => 'no answer',
      ApiBadResponse(:final status) =>
        'unreadable answer (${status ?? 'body'})',
    };
    developer.log(
      'Member $call failed: $code, request ${failure.requestId}',
      name: 'members',
    );
  }
}

@Riverpod(keepAlive: true)
MembersRepository membersRepository(Ref ref) => MembersRepository(
  ref.watch(terminalApiProvider),
  ref.watch(terminalDioProvider),
);
