// Ending training at Checkout (slice T16b call 3, notes 2.7): a takeaway's,
// a table's and a split bill's, with the Paid card open and not; and an
// action tapped together with End training (check-T16a.md findings 1-3).
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/practice_store.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/training.dart';

const _takeaway = TakeawayTicket();

Finder _in<T>(String text) =>
    find.descendant(of: find.byType(T), matching: find.text(text));

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder get _end => find.widgetWithText(PosButton, 'End training');

String _path(ProviderContainer container) =>
    container.read(routerProvider).routerDelegate.currentConfiguration.uri.path;

OrderDocument? _onTicket(ProviderContainer container, TicketSource source) =>
    switch (container.read(ticketControllerProvider(source))) {
      OrderTicket(:final order) => order,
      _ => null,
    };

/// The toast on screen, if any.
String? _toast(ProviderContainer container) =>
    container.read(toastsProvider)?.text;

/// The Order screen with a real order on its ticket (T1-0421, a sundae),
/// then in training with the demo ticket as practice order TR-T1-0001;
/// answers the container and the practice order's ID.
Future<(ProviderContainer, String)> _practiceTakeaway(
  WidgetTester tester,
) async {
  final catalog = hungryHouseCatalog();
  final container = await pumpOrderScreen(tester, catalog: catalog);
  await onTicket(
    tester,
    container,
    (t) => t.quickAdd(itemByCode(catalog, 'DES-003')),
  );
  expect(_onTicket(container, _takeaway)!.displayNumber, 'T1-0421');
  await startTraining(tester, container);
  await fillDemoTicket(tester, container, catalog);
  final practice = _onTicket(container, _takeaway)!;
  expect(practice.displayNumber, 'TR-T1-0001');
  return (container, practice.id);
}

/// The practice takeaway in Checkout.
Future<(ProviderContainer, String)> _checkout(WidgetTester tester) async {
  final (container, orderId) = await _practiceTakeaway(tester);
  await _tap(tester, find.text('Pay RM 107.27'));
  expect(find.byType(CheckoutPage), findsOne);
  return (container, orderId);
}

/// Split bill, 2 guests, up to guest 1's payment.
Future<void> _splitEqually(WidgetTester tester) async {
  await _tap(tester, find.text('Split bill'));
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(tester, () => find.byType(TenderTabs).evaluate().isNotEmpty);
}

/// Taps Exact and Confirm cash payment; the payment is on its way.
Future<void> _confirmExact(WidgetTester tester) async {
  await _tap(tester, _in<CashStage>('Exact'));
  await tester.tap(find.text('Confirm cash payment'));
}

/// What ending at Checkout must leave: training off, the floor, every
/// dialog closed, no word of the practice order; the takeaway's real
/// order back on its ticket.
Future<void> _leftForHome(
  WidgetTester tester,
  ProviderContainer container,
) async {
  expect(container.read(trainingModeProvider), isFalse);
  expect(_path(container), Routes.home);
  expect(find.byType(CheckoutPage), findsNothing);
  expect(find.byType(PaidCard), findsNothing);
  expect(find.byType(PartPaidCard), findsNothing);
  expect(find.textContaining('TR-T1'), findsNothing);
  expect(_toast(container) ?? '', isNot(contains('TR-T1')));
  await openTakeaway(tester);
  expect(_onTicket(container, _takeaway)?.displayNumber, 'T1-0421');
  expect(find.byType(CheckoutPage), findsNothing);
}

/// Every command the outbox holds names a real order: none of [practiceId].
Future<void> _nothingSent(
  WidgetTester tester,
  ProviderContainer container,
  String practiceId,
) async {
  final rows = (await tester.runAsync(
    () => container.read(outboxStoreProvider).pending(limit: 1000),
  ))!;
  expect([
    for (final row in rows)
      if (row.envelope.contains(practiceId)) row.type,
  ], isEmpty);
}

Future<OrderDocument> _practice(
  WidgetTester tester,
  ProviderContainer container,
  String id,
) async => (await tester.runAsync(
  () => container.read(practiceStoreProvider).read(id),
))!;

void main() {
  group('End training at Checkout', () {
    testWidgets("a takeaway's, nothing paid: home, the real order back, the "
        'practice one not finished', (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _tap(tester, _end);
      expect(_toast(container), 'Training mode off');
      await _leftForHome(tester, container);
      final practice = await _practice(tester, container, orderId);
      expect(practice.status, OrderStatus.open);
      await _nothingSent(tester, container, orderId);
    });

    testWidgets("a takeaway's, the Paid card open when a snapshot ends it: "
        'the card closes, home, the dialog', (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _confirmExact(tester);
      await pumpUntil(
        tester,
        () => find.byType(PaidCard).evaluate().isNotEmpty,
      );
      expect(find.text('Training mode (nothing charged)'), findsOne);
      await storeTrainingEnded(container.read(appDatabaseProvider));
      await tester.pumpAndSettle();
      expect(find.text('Training mode has ended'), findsOne);
      await _tap(tester, find.widgetWithText(PosButton, 'OK'));
      expect(_toast(container) ?? '', isNot(contains('No receipt')));
      await _leftForHome(tester, container);
      final practice = await _practice(tester, container, orderId);
      expect(practice.status, OrderStatus.completed);
    });

    testWidgets("a table's, nothing paid: the floor, its real order back on "
        'its ticket', (tester) async {
      final catalog = floorCatalog();
      final db = await floorDatabase(catalog, b01: false);
      final real = t3OrderJson(catalog);
      await storeServerOrders(db, [real]);
      final container = await pumpStore(tester, db, catalog: catalog);
      await startTraining(tester, container);
      await openTable(tester, container, 'T3');
      final source = TableTicket(tableIdOf('T3'));
      await pumpUntilDone(
        tester,
        container
            .read(ticketControllerProvider(source).notifier)
            .quickAdd(itemByCode(catalog, 'DES-003')),
      );
      final practice = _onTicket(container, source)!;
      expect(practice.displayNumber, 'TR-T1-0001');
      await _tap(tester, find.text('Pay bill'));
      expect(find.byType(CheckoutPage), findsOne);

      await _tap(tester, _end);
      expect(container.read(trainingModeProvider), isFalse);
      expect(_path(container), Routes.home);
      expect(find.byType(CheckoutPage), findsNothing);
      expect(_toast(container), 'Training mode off');
      await openTable(tester, container, 'T3');
      expect(
        _onTicket(container, source)!.displayNumber,
        real['display_number'],
      );
      await _nothingSent(tester, container, practice.id);
    });

    testWidgets("a table's, paid, the Paid card open when a snapshot ends it", (
      tester,
    ) async {
      final catalog = floorCatalog();
      final db = await floorDatabase(catalog, b01: false);
      final real = t3OrderJson(catalog);
      await storeServerOrders(db, [real]);
      final container = await pumpStore(tester, db, catalog: catalog);
      await startTraining(tester, container);
      await openTable(tester, container, 'T3');
      final source = TableTicket(tableIdOf('T3'));
      await pumpUntilDone(
        tester,
        container
            .read(ticketControllerProvider(source).notifier)
            .quickAdd(itemByCode(catalog, 'DES-003')),
      );
      final practiceId = _onTicket(container, source)!.id;
      await _tap(tester, find.text('Pay bill'));
      await _confirmExact(tester);
      await pumpUntil(
        tester,
        () => find.byType(PaidCard).evaluate().isNotEmpty,
      );
      await storeTrainingEnded(container.read(appDatabaseProvider));
      await tester.pumpAndSettle();
      await _tap(tester, find.widgetWithText(PosButton, 'OK'));
      expect(_path(container), Routes.home);
      expect(find.byType(CheckoutPage), findsNothing);
      expect(find.byType(PaidCard), findsNothing);
      expect(_toast(container) ?? '', isNot(contains('is free')));
      await openTable(tester, container, 'T3');
      expect(
        _onTicket(container, source)!.displayNumber,
        real['display_number'],
      );
      expect(
        (await _practice(tester, container, practiceId)).status,
        OrderStatus.completed,
      );
    });

    testWidgets("a split bill's, before a part is paid: home", (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _splitEqually(tester);
      await _tap(tester, _end);
      expect(_toast(container), 'Training mode off');
      await _leftForHome(tester, container);
      await _nothingSent(tester, container, orderId);
    });

    testWidgets("a split bill's, guest 1 paid, between the parts: home, the "
        'order kept part-paid', (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _splitEqually(tester);
      await _confirmExact(tester);
      await pumpUntil(
        tester,
        () => find.byType(PartPaidCard).evaluate().isNotEmpty,
      );
      expect(find.text('Training mode (nothing charged)'), findsOne);
      await _tap(tester, find.widgetWithText(PosButton, 'Continue to Guest 2'));
      expect(find.byType(PartPaidCard), findsNothing);
      await _tap(tester, _end);
      await _leftForHome(tester, container);
      final practice = await _practice(tester, container, orderId);
      expect(practice.status, OrderStatus.open);
      expect(practice.payments, hasLength(1));
    });

    testWidgets("a split bill's, guest 1's card open when a snapshot ends "
        'it', (tester) async {
      final (container, orderId) = await _checkout(tester);
      await _splitEqually(tester);
      await _confirmExact(tester);
      await pumpUntil(
        tester,
        () => find.byType(PartPaidCard).evaluate().isNotEmpty,
      );
      await storeTrainingEnded(container.read(appDatabaseProvider));
      await tester.pumpAndSettle();
      await _tap(tester, find.widgetWithText(PosButton, 'OK'));
      await _leftForHome(tester, container);
      final practice = await _practice(tester, container, orderId);
      expect(practice.payments, hasLength(1));
    });
  });

  group('an action tapped together with End training', () {
    /// End training's button, pressed in code: two taps in one turn of the
    /// event loop, as fingers that land together (check-T16a step 7).
    VoidCallback endPress(WidgetTester tester) =>
        tester.widget<PosButton>(_end).onPressed!;
    VoidCallback confirmPress(WidgetTester tester) =>
        tester.widget<CommitButton>(find.byType(CommitButton)).onPressed!;

    /// Lets [steps] microtasks run: the first press's work goes that far
    /// before the second.
    Future<void> after(int steps) async {
      for (var i = 0; i < steps; i++) {
        await null;
      }
    }

    /// Every toast shown from now on.
    List<String> toasts(ProviderContainer container) {
      final told = <String>[];
      container.listen(toastsProvider, (_, next) {
        if (next != null) told.add(next.text);
      });
      return told;
    }

    /// Pumps a second, frame by frame, and counts the frames that drew a
    /// practice payment's card with training over; then settles.
    Future<int> cardsAfterTheEnd(
      WidgetTester tester,
      ProviderContainer container,
    ) async {
      var frames = 0;
      for (var i = 0; i < 60; i++) {
        await tester.pump(const Duration(milliseconds: 16));
        final card =
            find.byType(PaidCard).evaluate().isNotEmpty ||
            find.byType(PartPaidCard).evaluate().isNotEmpty;
        if (card && !container.read(trainingModeProvider)) frames++;
      }
      await tester.pumpAndSettle();
      return frames;
    }

    for (final steps in const [0, 1, 2, 4, 8, 16, 32, 64]) {
      testWidgets('finding 2: Confirm, then End $steps steps later: the '
          'payment is in the practice order or nowhere, and no Paid card '
          'shows on the real till', (tester) async {
        final (container, orderId) = await _checkout(tester);
        await _tap(tester, _in<CashStage>('Exact'));
        final told = toasts(container);
        final end = endPress(tester);
        confirmPress(tester)();
        await after(steps);
        end();
        expect(await cardsAfterTheEnd(tester, container), 0);
        expect(told, ['Training mode off']);
        final practice = await _practice(tester, container, orderId);
        expect(
          practice.payments.isEmpty
              ? practice.status
              : (practice.status, practice.payments.length),
          practice.payments.isEmpty
              ? OrderStatus.open
              : (OrderStatus.completed, 1),
        );
        await _nothingSent(tester, container, orderId);
        await _leftForHome(tester, container);
      });

      testWidgets("finding 2, a split's part: Confirm, then End $steps steps "
          "later: no part's card on the real till", (tester) async {
        final (container, orderId) = await _checkout(tester);
        await _splitEqually(tester);
        await _tap(tester, _in<CashStage>('Exact'));
        final told = toasts(container);
        final end = endPress(tester);
        confirmPress(tester)();
        await after(steps);
        end();
        expect(await cardsAfterTheEnd(tester, container), 0);
        expect(told, ['Training mode off']);
        final practice = await _practice(tester, container, orderId);
        expect(practice.status, OrderStatus.open);
        expect(practice.payments.length, lessThanOrEqualTo(1));
        await _nothingSent(tester, container, orderId);
        await _leftForHome(tester, container);
      });

      testWidgets('finding 3: End, then Confirm $steps steps later: no '
          'payment, and no word of the practice order', (tester) async {
        final (container, orderId) = await _checkout(tester);
        await _tap(tester, _in<CashStage>('Exact'));
        final told = toasts(container);
        final confirm = confirmPress(tester);
        endPress(tester)();
        await after(steps);
        confirm();
        expect(await cardsAfterTheEnd(tester, container), 0);
        expect(told, ['Training mode off']);
        final practice = await _practice(tester, container, orderId);
        expect(practice.payments, isEmpty);
        await _nothingSent(tester, container, orderId);
        await _leftForHome(tester, container);
      });

      testWidgets("finding 1: Undo on a practice add's toast, $steps steps "
          'after End: nothing more is said, both orders as they were', (
        tester,
      ) async {
        final catalog = hungryHouseCatalog();
        final (container, orderId) = await _practiceTakeaway(tester);
        await _tap(
          tester,
          find.descendant(
            of: find.byType(CategoryRail),
            matching: find.text('Desserts'),
          ),
        );
        await _tap(
          tester,
          find.byKey(ValueKey('tile-${itemByCode(catalog, 'DES-003').id}')),
        );
        expect(find.text('Undo'), findsOne);
        final lines = _onTicket(container, _takeaway)!.lines.length;
        final told = toasts(container);
        endPress(tester)();
        await after(steps);
        container.read(toastsProvider.notifier).runAction();
        await tester.pumpAndSettle();
        expect(container.read(trainingModeProvider), isFalse);
        expect(told, ['Training mode off']);
        final real = _onTicket(container, _takeaway)!;
        expect(real.displayNumber, 'T1-0421');
        expect(real.lines, hasLength(1));
        final practice = await _practice(tester, container, orderId);
        expect(practice.lines, hasLength(lines));
        await _nothingSent(tester, container, orderId);
      });
    }
  });
}
