import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/members/data/members_repository.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/members/domain/member_profile.dart';

import '../../helpers/api_container.dart';
import '../../helpers/fake_http.dart';
import '../../helpers/fake_members.dart';

const _details = MemberDetails(
  phone: '+60171112222',
  firstName: 'Kamal',
  email: 'kamal@example.test',
  sms: true,
  emailConsent: true,
  whatsapp: false,
);

void main() {
  late FakeMembers members;
  late ApiHarness api;
  late MembersRepository repository;
  late List<Duration> waits;

  setUp(() {
    members = FakeMembers();
    waits = [];
    api = ApiHarness(respond: (options) => members.respond(options)!);
    repository = MembersRepository(
      api.container.read(terminalApiProvider),
      api.container.read(terminalDioProvider),
      wait: (duration) async => waits.add(duration),
    );
  });

  Future<MemberAnswer> signUp({String key = 'key-1'}) =>
      repository.signUp(_details, staffId: 'stf-1', idempotencyKey: key);

  ResponseBody Function(RequestOptions) problem(
    int status,
    String code, [
    Map<String, Object?> errors = const {},
  ]) =>
      (_) => problemBody(
        status,
        code,
        extra: errors.isEmpty ? const {} : {'errors': errors},
      );

  group('lookup', () {
    test('asks by the full number and reads the member', () async {
      final answer = await repository.lookup(farahPhone);

      expect(members.lookups.single.uri.queryParameters, {'phone': farahPhone});
      final found = answer as MemberFound;
      expect(found.created, isFalse);
      expect(
        found.profile,
        isA<MemberProfile>()
            .having((m) => m.memberId, 'memberId', farahId)
            .having((m) => m.firstName, 'firstName', 'Farah Z.')
            .having((m) => m.tier, 'tier', 'Gold')
            .having((m) => m.points, 'points', 2480)
            .having((m) => m.pointsName, 'pointsName', 'pts'),
      );
    });

    test('a member with no name or tier', () async {
      final found = await repository.lookup(namelessPhone) as MemberFound;
      expect(found.profile.firstName, isNull);
      expect(found.profile.tier, isNull);
    });

    test('one point has its own name', () async {
      members.byPhone[farahPhone] = memberJson(points: 1);
      final found = await repository.lookup(farahPhone) as MemberFound;
      expect(found.profile.pointsName, 'pt');
    });

    for (final (what, answer, expected) in [
      ('404', problem(404, 'member_not_found'), isA<MemberNotFound>()),
      (
        "422, the CDP's",
        problem(422, 'invalid_phone'),
        isA<MemberPhoneRefused>(),
      ),
      (
        '422, the form',
        problem(422, 'validation_failed', {
          'phone': ['Not a phone number.'],
        }),
        isA<MemberPhoneRefused>(),
      ),
      ('429', problem(429, 'too_many_requests'), isA<TooManySearches>()),
      ('409', problem(409, 'training_mode'), isA<MembersInTraining>()),
      ('403', problem(403, 'cdp_not_entitled'), isA<MembersNotOffered>()),
      ('502', problem(502, 'cdp_error'), isA<MembersUnavailable>()),
      ('503', problem(503, 'cdp_unavailable'), isA<MembersUnavailable>()),
      ('no answer', unreachable, isA<MembersUnavailable>()),
      (
        'an unreadable answer',
        (RequestOptions _) => jsonBody(200, {'member_id': 1}),
        isA<MembersUnavailable>(),
      ),
    ]) {
      test('$what is ${expected.describe(StringDescription())}', () async {
        members.instead.add(answer);
        expect(await repository.lookup(farahPhone), expected);
      });
    }
  });

  group('sign-up', () {
    test('201 is a new member, with every answer sent', () async {
      final answer = await signUp() as MemberFound;

      expect(answer.created, isTrue);
      expect(answer.profile.memberId, FakeMembers.newMemberId);
      final sent = members.signUps.single;
      expect(sent.headers['Idempotency-Key'], 'key-1');
      expect(sent.data, {
        'phone': '+60171112222',
        'first_name': 'Kamal',
        'email': 'kamal@example.test',
        'consent': {'sms': true, 'email': true, 'whatsapp': false},
        'staff_id': 'stf-1',
      });
    });

    test('200 is the member the number was already', () async {
      members.byPhone[_details.phone] = memberJson();
      final answer = await signUp() as MemberFound;
      expect(answer.created, isFalse);
      expect(answer.profile.memberId, farahId);
    });

    test('waits for its first try to finish, with the same key', () async {
      members.instead.addAll([
        problem(409, 'request_in_progress'),
        problem(409, 'request_in_progress'),
      ]);

      expect(await signUp(), isA<MemberFound>());
      expect(waits, [const Duration(seconds: 1), const Duration(seconds: 1)]);
      expect(members.signUps, hasLength(3));
      expect(
        {for (final r in members.signUps) r.headers['Idempotency-Key']},
        {'key-1'},
      );
    });

    test('gives up on it after three more tries', () async {
      members.instead.addAll(
        List.filled(4, problem(409, 'request_in_progress')),
      );
      expect(await signUp(), isA<MembersUnavailable>());
      expect(members.signUps, hasLength(4));
    });

    test('a 422 says which field', () async {
      members.instead.addAll([
        problem(422, 'validation_failed', {
          'email': ['Not an address.'],
        }),
        problem(422, 'invalid_phone'),
        problem(422, 'validation_failed', {
          'staff_id': ['Unknown.'],
        }),
      ]);
      expect(await signUp(), isA<MemberEmailRefused>());
      expect(await signUp(), isA<MemberPhoneRefused>());
      expect(await signUp(), isA<MembersUnavailable>());
    });

    test('no answer', () async {
      members.instead.add(unreachable);
      expect(await signUp(), isA<MembersUnavailable>());
    });
  });

  test('nothing of the customer is in a failure or a toString', () async {
    const private = ['171112222', '123184417', 'Kamal', 'kamal@', 'Farah'];
    Matcher clean() => allOf([for (final p in private) isNot(contains(p))]);

    members.instead.add(unreachable);
    try {
      await apiCall(
        () => api.container
            .read(terminalApiProvider)
            .members
            .terminalMembersLookup(phone: farahPhone),
      );
      fail('It answered.');
    } on ApiFailure catch (failure) {
      expect('$failure', clean());
    }
    expect('$_details', clean());
    expect('${const CaptureMember(_details)}', clean());
    final found = await repository.lookup(farahPhone) as MemberFound;
    expect('${found.profile}', clean());
    expect('$found', clean());
  });

  group('points', () {
    Future<bool?> shown({
      String status = 'active',
      List<String> channels = const ['pos'],
    }) {
      members.programme = programmeJson(status: status, channels: channels);
      return repository.pointsAtTill();
    }

    test('are shown by an active programme that earns at the till', () async {
      expect(await shown(), isTrue);
      expect(await shown(channels: ['mini_program']), isFalse);
      expect(await shown(status: 'inactive'), isFalse);
    });

    test('are unknown when it cannot be read', () async {
      api.adapter.respond = unreachable;
      expect(await repository.pointsAtTill(), isNull);
    });

    test('are read once an hour, and again at once after a failure', () async {
      var now = DateTime(2026, 12, 10, 14);
      final members = FakeMembers();
      var down = true;
      final api = ApiHarness(
        respond: (o) => down ? unreachable(o) : members.respond(o)!,
        clock: () => now,
      );
      final points = api.container.read(pointsShownProvider.notifier);
      bool shown() => api.container.read(pointsShownProvider);

      await points.refresh();
      expect(shown(), isFalse);
      down = false;
      await points.refresh();
      expect(shown(), isTrue);
      expect(members.programmeReads, 1);

      now = now.add(const Duration(minutes: 59));
      await points.refresh();
      expect(members.programmeReads, 1);
      now = now.add(const Duration(minutes: 1));
      await points.refresh();
      expect(members.programmeReads, 2);
    });
  });
}
