import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/pairing/data/device_repository.dart';
import 'package:pos_terminal/features/pairing/domain/pairing_code.dart';
import 'package:pos_terminal/features/pairing/ui/pairing_page.dart';

import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// Pairs as told: [answer] gives the device, or throws.
class _FakeDeviceRepository implements DeviceRepository {
  new(this.answer);

  final Future<PairedDevice> Function(PairingCode code) answer;
  final codes = <String>[];

  @override
  Future<PairedDevice> pair(PairingCode code) {
    codes.add(code.value);
    return answer(code);
  }

  /// Commands kept from a revoked pairing (option B).
  ({int orders, int commands}) unsent = (orders: 0, commands: 0);

  @override
  Future<({int orders, int commands})> unsentCount() async => unsent;

  @override
  Object? noSuchMethod(Invocation invocation) =>
      throw UnimplementedError('${invocation.memberName}');
}

Future<_FakeDeviceRepository> _pump(
  WidgetTester tester,
  Future<PairedDevice> Function(PairingCode code) answer,
) async {
  final repository = _FakeDeviceRepository(answer);
  await pumpPosApp(
    tester,
    device: null,
    signedIn: null,
    overrides: [deviceRepositoryProvider.overrideWithValue(repository)],
  );
  return repository;
}

Future<void> _type(WidgetTester tester, String code) async {
  await tester.enterText(find.byType(EditableText), code);
  await tester.pump();
}

Future<void> _pair(WidgetTester tester) async {
  await tester.tap(find.text('Pair tablet'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('an unpaired tablet opens on pairing', (tester) async {
    await _pump(tester, (_) async => testDevice());
    expect(find.byType(PairingPage), findsOneWidget);
    expect(find.text('Set up this tablet'), findsOneWidget);
  });

  testWidgets('the code field stays above the soft keyboard', (tester) async {
    await _pump(tester, (_) async => testDevice());
    // The emulator's keyboard: about half the 800 high screen.
    tester.view.viewInsets = const FakeViewPadding(bottom: 420);
    addTearDown(tester.view.resetViewInsets);
    await tester.pumpAndSettle();

    final field = tester.getRect(find.byType(EditableText));
    expect(field.bottom, lessThanOrEqualTo(800 - 420));
    expect(field.top, greaterThanOrEqualTo(0));
  });

  testWidgets('a good code pairs the tablet and says where it is', (
    tester,
  ) async {
    final repository = await _pump(tester, (_) async => testDevice());
    await _type(tester, 'abcd-2345');
    expect(find.text('ABCD2345'), findsOneWidget);
    await _pair(tester);

    expect(repository.codes, ['ABCD2345']);
    expect(find.text('Tablet paired'), findsOneWidget);
    expect(
      find.text('This tablet is Counter 1 at Mid Valley Megamall.'),
      findsOneWidget,
    );
  });

  testWidgets('with unsent orders from a revoked pairing, asks first', (
    tester,
  ) async {
    final repository = await _pump(tester, (_) async => testDevice());
    repository.unsent = (orders: 3, commands: 7);
    await _type(tester, 'ABCD2345');

    await _pair(tester);
    expect(find.text('Orders not synced'), findsOneWidget);
    expect(
      find.text(
        "3 orders made before this tablet was revoked haven't synced. "
        'Pairing at the same outlet sends them; a code from another outlet '
        'discards them.',
      ),
      findsOneWidget,
    );
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(repository.codes, isEmpty);

    await _pair(tester);
    await tester.tap(find.text('Pair tablet').last);
    await tester.pumpAndSettle();
    expect(repository.codes, ['ABCD2345']);
    expect(find.text('Tablet paired'), findsOneWidget);
  });

  testWidgets('Continue goes on to the lock screen', (tester) async {
    await _pump(tester, (_) async => testDevice());
    await _type(tester, 'ABCD2345');
    await _pair(tester);
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();
    // The fake session stays unpaired, so the router sends it back: the
    // redirect, not the page, decides.
    expect(find.byType(LockPage), findsNothing);
  });

  testWidgets('a short code cannot be sent', (tester) async {
    final repository = await _pump(tester, (_) async => testDevice());
    await _type(tester, 'ABCD234');
    await _pair(tester);
    expect(repository.codes, isEmpty);
  });

  testWidgets('a code that does not work says to make a new one', (
    tester,
  ) async {
    await _pump(
      tester,
      (_) async => throw const ApiProblem(
        status: 422,
        code: 'pairing_code_invalid',
        title: 'Invalid',
        detail: 'Invalid',
      ),
    );
    await _type(tester, 'ABCD2345');
    await _pair(tester);
    expect(
      find.text(
        "That code doesn't work. A code works once, for 10 minutes: make a "
        'new one in the Back Office.',
      ),
      findsOneWidget,
    );
  });

  testWidgets('a counter with a tablet says to revoke the old one', (
    tester,
  ) async {
    await _pump(
      tester,
      (_) async => throw const ApiProblem(
        status: 422,
        code: 'counter_has_device',
        title: 'Taken',
        detail: 'Taken',
      ),
    );
    await _type(tester, 'ABCD2345');
    await _pair(tester);
    expect(
      find.text(
        'That counter already has a tablet. Revoke the old tablet in the '
        'Back Office (Devices) first, then make a new code.',
      ),
      findsOneWidget,
    );

    // Typing again clears the message.
    await _type(tester, 'ABCD2346');
    expect(find.textContaining('already has a tablet'), findsNothing);
  });

  testWidgets('no connection says to check the Wi-Fi', (tester) async {
    await _pump(
      tester,
      (_) async =>
          throw const ApiUnreachable(kind: DioExceptionType.connectionError),
    );
    await _type(tester, 'ABCD2345');
    await _pair(tester);
    expect(
      find.text("Can't reach Genie. Check the tablet's Wi-Fi, then try again."),
      findsOneWidget,
    );
  });
}
