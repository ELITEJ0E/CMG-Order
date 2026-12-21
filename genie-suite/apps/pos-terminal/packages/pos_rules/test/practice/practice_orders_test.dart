import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

import '../sync/support/sync_cases.dart';

/// The two doors at the reducer: what [ReducerContext.practice] takes the
/// outlet's path refuses, and the other way round. The practice cases
/// (`practice_cases_test.dart`) hold the practice rules themselves.
void main() {
  final cases = {
    for (final each in readPracticeCases('orders')) each.name: each,
  };
  SyncCase named(String start) =>
      cases.entries.firstWhere((each) => each.key.startsWith(start)).value;

  final opens = named('a training takeaway');
  final holds = named('holds a training order');
  final merge = readPracticeCases('merge').single;
  final session =
      (opens.context['terminal']! as Json)['training_session_id']! as String;

  final training = throwsA(
    isA<CommandRejected>().having(
      (r) => r.reason,
      'reason',
      RejectionCode.trainingMode,
    ),
  );

  OrderDocument? apply(
    SyncCase syncCase, {
    required bool practice,
    String? inSession,
    OrderDocument? Function(OrderDocument?)? state,
    Json Function(Json payload)? payload,
  }) {
    final context = contextOf(syncCase.context, practice: practice);
    var order = syncCase.state == null
        ? null
        : OrderDocument.fromJson(syncCase.state);
    if (state != null) order = state(order);
    for (final command in syncCase.commands) {
      order = SyncReducers.apply(
        order,
        CommandEnvelope.fromJson({
          ...command,
          if (payload != null) 'payload': payload(command['payload']! as Json),
        }),
        context.copyWith(terminal: context.terminal.inSession(inSession)),
      ) as OrderDocument;
    }
    return order;
  }

  group("the outlet's path", () {
    test("refuses an order opened in the terminal's own session", () {
      expect(() => apply(opens, practice: false, inSession: session), training);
      expect(() => apply(opens, practice: false), training);
    });

    test("refuses a practice order's command, in its session or out", () {
      expect(() => apply(holds, practice: false, inSession: session), training);
      expect(() => apply(holds, practice: false), training);
    });

    test('refuses two practice orders merged', () {
      final context = contextOf(merge.context);
      expect(context.terminal.trainingSessionId, isNotNull);
      expect(
        () => SyncReducers.applyMerge(
          mergeSide(merge.state, 'into'),
          mergeSide(merge.state, 'from'),
          CommandEnvelope.fromJson(merge.commands.single),
          context,
        ),
        training,
      );
    });
  });

  group('the practice path', () {
    Json real(Json payload) => {...payload}..remove('training_session_id');

    test('opens an order of the open session only', () {
      expect(
        apply(opens, practice: true, inSession: session)!.trainingSessionId,
        session,
      );
      expect(
        () => apply(opens, practice: true, inSession: 'another'),
        training,
      );
      expect(() => apply(opens, practice: true), training);
    });

    test('opens no real order, in training or not', () {
      expect(
        () => apply(opens, practice: true, inSession: session, payload: real),
        training,
      );
      expect(() => apply(opens, practice: true, payload: real), training);
    });

    test('touches no real order, in training or not', () {
      OrderDocument? asReal(OrderDocument? order) => OrderDocument.fromJson({
        ...order!.toJson(),
        'training_session_id': null,
      });
      for (final open in [session, null]) {
        expect(
          () => apply(holds, practice: true, inSession: open, state: asReal),
          training,
        );
      }
    });
  });

  test('a context copied keeps its mode and everything not given', () {
    final context = contextOf(opens.context, practice: true);
    final copy = context.copyWith(orders: const [], drawers: const []);
    expect(copy.practice, isTrue);
    expect(copy.terminal, same(context.terminal));
    expect(copy.settings, same(context.settings));
    expect(copy.items, context.items);
    expect(copy.staff, context.staff);
    expect(copy.tables, context.tables);
    expect(copy.businessDays, context.businessDays);
    expect(copy.membersOffered, context.membersOffered);
    expect(copy.drawers, isEmpty);
  });

  test('practice numbers are their own series', () {
    expect(OrderReducer.practiceNumber('T', 1, 1), 'TR-T1-0001');
    expect(OrderReducer.displayNumber('T', 1, 1), 'T1-0001');
  });
}
