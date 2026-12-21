import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/ui/change_pin_dialog.dart';

import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// Changes PINs as told by [answer].
class _FakeStaffRepository implements StaffRepository {
  new(this.answer, {this.landed = false});

  final Future<StaffMember> Function() answer;
  final bool landed;
  final calls = <(String, String, String)>[];

  @override
  Future<StaffMember> changePin({
    required String staffId,
    required String currentPin,
    required String newPin,
  }) {
    calls.add((staffId, currentPin, newPin));
    return answer();
  }

  @override
  Future<bool> pinChangeLanded({
    required String staffId,
    required String newPin,
    required Future<bool> Function(String pin, String hash) check,
  }) async => landed;

  @override
  Object? noSuchMethod(Invocation invocation) =>
      throw UnimplementedError('${invocation.memberName}');
}

Future<_FakeStaffRepository> _open(
  WidgetTester tester,
  Future<StaffMember> Function() answer, {
  bool landed = false,
  ConnectionStatus? connection,
}) async {
  final repository = _FakeStaffRepository(answer, landed: landed);
  await pumpPosApp(
    tester,
    connection: connection,
    overrides: [staffRepositoryProvider.overrideWithValue(repository)],
  );
  await tester.tap(find.text('Aisyah R.'));
  await tester.pumpAndSettle();
  await tester.tap(find.text('Change my PIN'));
  await tester.pumpAndSettle();
  return repository;
}

final Finder _dialog = find.byType(ChangePinDialog);
final Finder _close = find.descendant(
  of: _dialog,
  matching: find.byType(DialogCloseButton),
);

Future<void> _save(WidgetTester tester) async {
  await tester.tap(
    find.descendant(of: _dialog, matching: find.text('Save new PIN')),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('the staff menu opens it, and a good change closes it', (
    tester,
  ) async {
    final repository = await _open(tester, () async => aisyah);
    expect(_dialog, findsOneWidget);

    await enterPin(tester, '$aisyahPin$priyaPin$priyaPin', within: _dialog);
    await _save(tester);

    expect(repository.calls, [(aisyah.id, aisyahPin, priyaPin)]);
    expect(_dialog, findsNothing);
    expect(find.text('PIN changed'), findsOneWidget);
  });

  testWidgets('the close X closes it, as Cancel does', (tester) async {
    final repository = await _open(tester, () async => aisyah);

    await tester.tap(_close);
    await tester.pumpAndSettle();

    expect(_dialog, findsNothing);
    expect(repository.calls, isEmpty);
  });

  testWidgets('the close X does nothing while saving', (tester) async {
    final answer = Completer<StaffMember>();
    final repository = await _open(tester, () => answer.future);
    await enterPin(tester, '$aisyahPin$priyaPin$priyaPin', within: _dialog);
    await tester.tap(
      find.descendant(of: _dialog, matching: find.text('Save new PIN')),
    );
    await tester.pump();
    expect(repository.calls, hasLength(1));

    await tester.tap(_close, warnIfMissed: false);
    await tester.pump();
    expect(_dialog, findsOneWidget);

    answer.complete(aisyah);
    await tester.pumpAndSettle();
    expect(_dialog, findsNothing);
  });

  testWidgets('a weak new PIN and a mismatch are caught before sending', (
    tester,
  ) async {
    final repository = await _open(tester, () async => aisyah);
    await enterPin(tester, '${aisyahPin}123456', within: _dialog);
    expect(find.text('Not a run like 123456 or 654321.'), findsOneWidget);

    await _save(tester);
    expect(repository.calls, isEmpty);
  });

  testWidgets('a confirm that differs is caught before sending', (
    tester,
  ) async {
    final repository = await _open(tester, () async => aisyah);
    await enterPin(tester, '$aisyahPin$priyaPin$faizalPin', within: _dialog);
    expect(find.text("Doesn't match the new PIN."), findsOneWidget);
    await _save(tester);
    expect(repository.calls, isEmpty);
  });

  testWidgets('a wrong current PIN says the tries left', (tester) async {
    await _open(
      tester,
      () async => throw const ApiProblem(
        status: 422,
        code: 'pin_incorrect',
        title: 'Incorrect',
        detail: 'Incorrect',
        extensions: {'tries_left': 2},
      ),
    );
    await enterPin(tester, '000000$priyaPin$priyaPin', within: _dialog);
    await _save(tester);
    expect(find.text('Wrong current PIN, 2 tries left'), findsOneWidget);
    expect(_dialog, findsOneWidget);
  });

  testWidgets('locked says when to try again', (tester) async {
    await _open(
      tester,
      () async => throw const ApiProblem(
        status: 429,
        code: 'pin_change_locked',
        title: 'Locked',
        detail: 'Locked',
        retryAfter: Duration(minutes: 5),
      ),
    );
    await enterPin(tester, '000000$priyaPin$priyaPin', within: _dialog);
    await _save(tester);
    expect(
      find.text('Too many wrong PINs. Try again in 5 minutes.'),
      findsOneWidget,
    );
  });

  testWidgets('no answer, but the new PIN landed: done', (tester) async {
    await _open(
      tester,
      () async => throw const ApiUnreachable(kind: DioExceptionType.unknown),
      landed: true,
    );
    await enterPin(tester, '$aisyahPin$priyaPin$priyaPin', within: _dialog);
    await _save(tester);
    expect(_dialog, findsNothing);
    expect(find.text('PIN changed'), findsOneWidget);
  });

  testWidgets('no answer, and it did not land: says so', (tester) async {
    await _open(
      tester,
      () async => throw const ApiUnreachable(kind: DioExceptionType.unknown),
    );
    await enterPin(tester, '$aisyahPin$priyaPin$priyaPin', within: _dialog);
    await _save(tester);
    expect(find.text('Your PIN was not changed. Try again.'), findsOneWidget);
  });

  testWidgets('offline: says a connection is needed, and cannot save', (
    tester,
  ) async {
    final repository = await _open(
      tester,
      () async => aisyah,
      connection: ConnectionOffline(since: testNow),
    );
    expect(find.text('Changing a PIN needs a connection.'), findsOneWidget);
    await enterPin(tester, '$aisyahPin$priyaPin$priyaPin', within: _dialog);
    await _save(tester);
    expect(repository.calls, isEmpty);
  });
}
