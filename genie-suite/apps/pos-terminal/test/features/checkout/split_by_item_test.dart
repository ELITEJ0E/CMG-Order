// Splitting a bill by item (slice T10d): ticking items, moving them to
// checks and sharing them, leaving, and each check's own bill and payment.
// T3 (RM 191.34) and T5's demo takeaway (RM 107.27) on the screens, and both
// kinds of order on a till against the fake server.
import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/check_board.dart';
import 'package:pos_terminal/features/checkout/ui/check_items.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/equal_setup.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/share_checks_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/order_bill.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fake_sync_server.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/split_orders.dart';
import '../../helpers/till.dart';

void main() {
  _onScreen();
  _onTheTill();

  test('a check’s part of a line reads as units and a fraction', () {
    String read(int quantity, int weight, int total) =>
        shareText(quantity: quantity, weight: weight, total: total);
    expect(read(1, 1, 1), '1×');
    expect(read(2, 1, 1), '2×');
    expect(read(2, 1, 2), '1×');
    expect(read(1, 1, 2), '1/2');
    expect(read(2, 3, 4), '1 1/2');
    expect(read(2, 1, 4), '1/2');
    expect(read(2, 1, 3), '2/3');
  });
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _in<T>(String text) =>
    find.descendant(of: find.byType(T), matching: find.text(text));

/// The bill's rows: the items on no check.
Finder get _rows => find.descendant(
  of: find.byType(CheckItems),
  matching: find.byWidgetPredicate(
    (widget) => widget is Semantics && widget.properties.checked != null,
  ),
);

/// Ticks the [rows] of the bill, from 0.
Future<void> _tick(WidgetTester tester, List<int> rows) async {
  for (final row in rows) {
    await _tap(tester, _rows.at(row));
  }
}

/// Ticks the [rows] and moves them to check [check], from 1.
Future<void> _move(WidgetTester tester, List<int> rows, int check) async {
  await _tick(tester, rows);
  await _tap(
    tester,
    find.bySemanticsLabel('Move ${rows.length} here, Check $check'),
  );
}

Future<void> _byItem(WidgetTester tester) async {
  await _tap(tester, find.text('Split bill'));
  await _tap(tester, find.text('By item'));
  expect(find.byType(CheckBoard), findsOne);
}

/// e29's checks: T3's units in turn.
Future<void> _inTurn(WidgetTester tester) async {
  await _move(tester, [0, 2, 4, 6], 1);
  await _move(tester, [0, 1, 2], 2);
}

Future<void> _continue(WidgetTester tester) async {
  await tester.tap(find.textContaining('Continue to pay'));
  await pumpUntil(tester, () => find.byType(TenderTabs).evaluate().isNotEmpty);
}

Future<void> _exactCash(WidgetTester tester) async {
  await _tap(tester, _in<CashStage>('Exact'));
  await tester.tap(find.text('Confirm cash payment'));
}

/// A toast, said and then let go.
Future<void> _says(WidgetTester tester, Finder tap, String text) async {
  await _tap(tester, tap);
  expect(find.text(text), findsOne);
  await tester.pumpAndSettle(const Duration(seconds: 6));
  expect(find.text(text), findsNothing);
}

Future<ProviderContainer> _t3(
  WidgetTester tester, {
  Json? order,
  Json? split,
  Catalog? catalog,
  AppLanguage language = AppLanguage.en,
}) async {
  final shown = catalog ?? floorCatalog();
  return await pumpTableCheckout(
    tester,
    order ?? t3SplitJson(shown, split: split),
    catalog: shown,
    language: language,
  );
}

/// [order] with [change] made to its lines' JSON, billed again.
Json _withLines(
  Catalog catalog,
  Json order,
  List<Json> Function(List<Json> lines) change,
) {
  final lines = change([
    for (final line in order['lines']! as List<Object?>) {...line! as Json},
  ]);
  final changed = OrderDocument.fromJson({...order, 'lines': lines});
  return changed
      .copyWith(
        bill: billAfter(
          catalog,
          changed.type,
          changed.lines,
          changed.discounts,
        ),
      )
      .toJson();
}

/// T3 with its Cheesy Potato Wedges free.
Json _freeWedges(Catalog catalog) => _withLines(
  catalog,
  t3SplitJson(catalog),
  (lines) => [
    for (final line in lines)
      {
        ...line,
        if (line['name'] == 'Cheesy Potato Wedges') ...{
          'item_price': 0,
          'unit_price': 0,
        },
      },
  ],
);

Future<OrderDocument> _stored(ProviderContainer container) async =>
    (await container
            .read(recordStoreProvider)
            .read(const RecordRef(RecordType.order, t3OrderId)))!
        as OrderDocument;

/// The payloads of the [type] commands waiting in the outbox, oldest first.
Future<List<Json>> _sent(ProviderContainer container, String type) async => [
  for (final row in await container.read(outboxStoreProvider).pending())
    if (row.type == type)
      (jsonDecode(row.envelope) as Json)['payload']! as Json,
];

/// Another till's [order] reaches this one.
Future<void> _arrives(
  WidgetTester tester,
  ProviderContainer container,
  Json order,
) => pumpUntilDone(
  tester,
  container.read(recordStoreProvider).saveLocal(OrderDocument.fromJson(order)),
);

void _onScreen() {
  group('assigning', () {
    testWidgets('a row for each unit; one moved to check 1 pays RM 30.08 '
        'there, and its × returns it', (tester) async {
      await _t3(tester);
      await _byItem(tester);
      expect(_in<CheckoutBill>('7 items'), findsOne);
      expect(_rows, findsNWidgets(7));
      expect(_in<CheckItems>('Spicy Chicken Combo'), findsNWidgets(3));
      expect(find.text('None selected'), findsOne);
      expect(find.textContaining('here'), findsNothing);
      expect(_in<CheckBoard>('No items yet'), findsNWidgets(2));
      expect(_in<CheckBoard>('RM 191.34'), findsOne);

      await _tick(tester, [0]);
      expect(find.text('1 selected'), findsOne);
      expect(find.text('Move 1 here'), findsNWidgets(2));
      await _tap(tester, find.text('Move 1 here').first);
      expect(_in<CheckoutBill>('6 items'), findsOne);
      expect(_in<CheckBoard>('RM 30.08'), findsOne);
      expect(_in<CheckBoard>('1 item, with SC & SST'), findsOne);
      expect(_in<CheckBoard>('1×'), findsOne);
      expect(find.text('None selected'), findsOne);

      // The line's other unit joins it; the × takes one off.
      await _move(tester, [0], 1);
      expect(_in<CheckBoard>('2×'), findsOne);
      expect(_in<CheckBoard>('51.60'), findsOne);
      final cross = find.bySemanticsLabel(
        'Take Spicy Chicken Combo off Check 1',
      );
      await _tap(tester, cross);
      expect(_in<CheckBoard>('1×'), findsOne);
      await _tap(tester, cross);
      expect(_in<CheckoutBill>('7 items'), findsOne);
      expect(_in<CheckBoard>('RM 0.00'), findsNWidgets(2));
    });

    testWidgets('an item shared by 2 checks is 1/2 on both, and off one it '
        'is whole on the other', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _tick(tester, [0]);
      await _tap(tester, find.text('Share between checks'));
      expect(_in<ShareChecksDialog>('1 item, RM 25.80'), findsOne);
      expect(_in<ShareChecksDialog>('RM 12.90'), findsOne);
      await _tap(tester, _in<ShareChecksDialog>('Share'));
      expect(_in<CheckBoard>('1/2'), findsNWidgets(2));
      expect(_in<CheckBoard>('12.90'), findsNWidgets(2));
      expect(_in<CheckoutBill>('6 items'), findsOne);

      await _says(
        tester,
        find.text('Continue to pay'),
        'Put every item on a check first (6 left)',
      );
      expect(await _sent(container, 'SplitSet'), isEmpty);

      await _tap(
        tester,
        find.bySemanticsLabel('Take Spicy Chicken Combo off Check 2'),
      );
      expect(_in<CheckBoard>('1×'), findsOne);
      expect(_in<CheckBoard>('RM 30.08'), findsOne);
      expect(_in<CheckoutBill>('6 items'), findsOne);
    });

    testWidgets('shared 3 ways it adds up to the sen', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _tap(tester, find.text('Add check'));
      await _tick(tester, [3]); // Creamy Carbonara, RM 24.70.
      await _tap(tester, find.text('Share between checks'));
      // One check is no share.
      await _tap(tester, _in<ShareChecksDialog>('Check 2'));
      expect(_in<ShareChecksDialog>('Pick 2 or more checks'), findsOne);
      await _tap(tester, _in<ShareChecksDialog>('Share'));
      expect(find.byType(ShareChecksDialog), findsOne);
      await _tap(tester, _in<ShareChecksDialog>('Check 2'));
      await _tap(tester, _in<ShareChecksDialog>('Check 3'));
      expect(_in<ShareChecksDialog>('RM 8.24'), findsOne);
      await _tap(tester, _in<ShareChecksDialog>('Share'));
      expect(_in<CheckBoard>('1/3'), findsNWidgets(3));
      expect(_in<CheckBoard>('8.23'), findsNWidgets(2));
      expect(_in<CheckBoard>('8.24'), findsOne);

      await _move(tester, [0, 1, 2, 3, 4, 5], 2);
      await _continue(tester);
      expect(find.text('Split into 3 checks'), findsOne);
      final parts = (await _stored(container)).split!.parts;
      expect(
        Money.sum(parts.map((part) => part.amount)),
        const Money.sen(t3SplitTotal),
      );
      final carbonara = [
        for (final part in parts)
          for (final line in part.lines)
            if (line.lineId == t3LineId(3)) line.gross,
      ];
      expect(carbonara, hasLength(3));
      expect(Money.sum(carbonara), const Money.sen(2470));
    });

    testWidgets('cancelled, the share leaves the items ticked', (tester) async {
      await _t3(tester);
      await _byItem(tester);
      await _tick(tester, [0, 3]);
      await _tap(tester, find.text('Share between checks'));
      expect(_in<ShareChecksDialog>('2 items, RM 50.50'), findsOne);
      await _tap(tester, _in<ShareChecksDialog>('Cancel'));
      expect(find.text('2 selected'), findsOne);
      expect(_in<CheckoutBill>('7 items'), findsOne);
    });

    testWidgets('up to 6 checks, the new one in view; an empty one past the '
        'second goes, and moves nothing else', (tester) async {
      await _t3(tester);
      await _byItem(tester);
      await _move(tester, [0], 1);
      expect(find.bySemanticsLabel(RegExp('^Remove Check')), findsNothing);
      for (var check = 3; check <= 6; check++) {
        await _tap(tester, find.text('Add check'));
        final title = tester.getRect(_in<CheckBoard>('Check $check'));
        expect(title.right, lessThan(1247));
      }
      expect(find.text('Add check'), findsNothing);
      // Its × stands in place of an empty check's amount, easy to hit.
      expect(_in<CheckBoard>('RM 0.00'), findsOne);
      expect(
        tester.getSize(find.bySemanticsLabel('Remove Check 6')),
        const Size(48, 50),
      );
      await _move(tester, [0], 4);
      expect(find.bySemanticsLabel('Remove Check 4'), findsNothing);

      await _tap(tester, find.bySemanticsLabel('Remove Check 3'));
      expect(find.text('Add check'), findsOne);
      expect(_in<CheckBoard>('Check 6'), findsNothing);
      // What was on check 4 is on check 3 now, check 1 as it was.
      for (final check in [1, 3]) {
        expect(
          find.bySemanticsLabel('Take Spicy Chicken Combo off Check $check'),
          findsOne,
        );
      }
      expect(_in<CheckoutBill>('5 items'), findsOne);
    });

    testWidgets('everything on one check is not a split; an empty third '
        'check is not sent', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _tap(tester, find.text('Add check'));
      await _move(tester, [0, 1, 2, 3, 4, 5, 6], 1);
      expect(find.text('Every item is on a check'), findsOne);
      await _says(tester, find.text('Continue to pay'), 'Use 2 checks or more');
      await _tap(
        tester,
        find.bySemanticsLabel('Take Creamy Carbonara off Check 1'),
      );
      await _move(tester, [0], 3);
      expect(find.text('Continue to pay (2 checks)'), findsOne);
      await _continue(tester);
      final [split] = await _sent(container, 'SplitSet');
      expect(split['parts'], hasLength(2));
      expect(find.text('Split, 2 checks'), findsOne);
    });

    testWidgets('another till takes a line off: its units leave the board', (
      tester,
    ) async {
      final catalog = floorCatalog();
      final container = await _t3(tester, catalog: catalog);
      await _byItem(tester);
      await _move(tester, [0, 3], 1);
      await _tick(tester, [0, 1]);
      await _arrives(
        tester,
        container,
        _withLines(
          catalog,
          t3SplitJson(catalog),
          (lines) => [
            for (final line in lines)
              if (line['id'] != t3LineId(1)) line,
          ],
        ),
      );
      // Both Spicy Chicken Combos were one line: one on the check, one
      // ticked.
      expect(_in<CheckBoard>('Creamy Carbonara'), findsOne);
      expect(_in<CheckBoard>('Spicy Chicken Combo'), findsNothing);
      expect(find.text('1 selected'), findsOne);
      expect(_in<CheckoutBill>('4 items'), findsOne);
    });

    testWidgets('a check of more lines than a split can send holds Continue '
        'and says why', (tester) async {
      final catalog = floorCatalog();
      final container = await _t3(tester, catalog: catalog);
      await _arrives(
        tester,
        container,
        _withLines(
          catalog,
          t3SplitJson(catalog),
          (lines) => [
            ...lines,
            for (var line = 0; line < 100; line++)
              {
                ...lines.last,
                'id': '0193b000-0000-7000-8000-${'$line'.padLeft(12, 'e')}',
              },
          ],
        ),
      );
      await _byItem(tester);
      // The units in one go: a tap on each row takes a minute.
      final order = await pumpUntilDone(tester, _stored(container));
      final controller = container.read(
        checkoutControllerProvider(t3OrderId).notifier,
      );
      const CheckDraft().free(order).forEach(controller.pickUnit);
      controller
        ..assignPicked(1)
        ..takeOff((lineId: order.lines.first.id, unit: 0), 1)
        ..pickUnit((lineId: order.lines.first.id, unit: 0))
        ..assignPicked(0);
      await tester.pumpAndSettle();
      await _says(
        tester,
        find.text('Continue to pay'),
        'Check 2 has more than 100 different items. '
        'Move some to another check.',
      );
      expect(
        await pumpUntilDone(tester, _sent(container, 'SplitSet')),
        isEmpty,
      );
    });

    testWidgets('a check of free items holds Continue and says why', (
      tester,
    ) async {
      final catalog = floorCatalog();
      final container = await _t3(
        tester,
        catalog: catalog,
        order: _freeWedges(catalog),
      );
      await _byItem(tester);
      expect(_in<CheckItems>('Free'), findsOne);
      await _move(tester, [4], 2);
      expect(_in<CheckBoard>('1 item'), findsOne);
      await _move(tester, [0, 1, 2, 3, 4, 5], 1);
      await _says(
        tester,
        find.text('Continue to pay'),
        'Check 2 has nothing to pay. Add an item with a price to it.',
      );
      expect(await _sent(container, 'SplitSet'), isEmpty);
      // With an item that costs something it goes.
      await _tap(
        tester,
        find.bySemanticsLabel('Take Creamy Carbonara off Check 1'),
      );
      await _move(tester, [0], 2);
      await _continue(tester);
      expect(find.text('Split into 2 checks'), findsOne);
      expect(_in<CheckoutBill>('Check 1 total'), findsOne);
    });

    for (final language in [AppLanguage.ms, AppLanguage.zh]) {
      testWidgets('6 checks and the share dialog fit in ${language.name}', (
        tester,
      ) async {
        await _t3(tester, language: language);
        final l10n = language == AppLanguage.ms
            ? ('Pisah bil', 'Ikut item', 'Tambah bil', 'Kongsi antara bil')
            : ('分单', '按餐点', '添加分单', '多张分单共享');
        await _tap(tester, find.text(l10n.$1));
        await _tap(tester, find.text(l10n.$2));
        for (var i = 0; i < 4; i++) {
          await _tap(tester, find.text(l10n.$3));
        }
        await _tick(tester, [0, 5]);
        await _tap(tester, find.text(l10n.$4));
        expect(find.byType(ShareChecksDialog), findsOne);
        expect(tester.takeException(), isNull);
      });
    }
  });

  group('paying', () {
    testWidgets('units in turn: check 2 first from its chip, then check 1 in '
        'cash, each with its own bill', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _inTurn(tester);
      expect(_in<CheckBoard>('RM 95.61'), findsOne);
      expect(_in<CheckBoard>('RM 95.73'), findsOne);
      await _continue(tester);
      expect(find.text('Split into 2 checks'), findsOne);
      expect(find.text('Check 1, cash due (rounded)'), findsOne);

      // Check 1's bill (e29).
      for (final figure in ['RM 82.00', 'RM 8.20', 'RM 5.41', 'RM 95.61']) {
        expect(_in<CheckoutBill>(figure), findsOne);
      }
      expect(_in<CheckoutBill>('Check 1 total'), findsOne);
      expect(_in<CheckoutBill>('1×'), findsNWidgets(4));
      expect(_in<CheckoutBill>('25.80'), findsOne);
      expect(_in<CheckoutBill>('Creamy Carbonara'), findsNothing);
      expect(_in<CheckoutBill>('Discounts share'), findsNothing);

      final semantics = tester.ensureSemantics();
      await _tap(tester, find.bySemanticsLabel('Pay Check 2 now, RM 95.73'));
      semantics.dispose();
      expect(_in<CheckoutBill>('Check 2 total'), findsOne);
      expect(_in<CheckoutBill>('RM 95.73'), findsOne);
      expect(_in<CheckoutBill>('Creamy Carbonara'), findsOne);
      await _exactCash(tester);
      await pumpUntil(
        tester,
        () => find.byType(PartPaidCard).evaluate().isNotEmpty,
      );
      expect(_in<PartPaidCard>('Check 2 paid'), findsOne);
      expect(_in<PartPaidCard>('RM 95.61'), findsOne);
      // The next check's bill stands behind the card, with nothing of
      // check 2's payment on it.
      expect(_in<CheckoutBill>('Check 1 total'), findsOne);
      expect(_in<CheckoutBill>('Paid so far'), findsNothing);
      await _tap(tester, find.text('Continue to Check 1'));

      await _exactCash(tester);
      await pumpUntil(
        tester,
        () => find.byType(PaidCard).evaluate().isNotEmpty,
      );
      expect(find.textContaining('Table T3, 2 checks'), findsOne);
      final order = await _stored(container);
      expect(order.status, OrderStatus.completed);
      expect(
        [for (final payment in order.payments) payment.partId],
        [order.split!.parts[1].id, order.split!.parts[0].id],
      );
      expect([
        for (final flag in order.flags) flag.code,
      ], isNot(contains('split_differs')));
    });

    testWidgets('the toast over the keypad lets its 0 through', (tester) async {
      await _t3(tester);
      await _byItem(tester);
      await _inTurn(tester);
      await _continue(tester);
      expect(find.text('Split into 2 checks'), findsOne);
      await _tap(tester, _in<CashKeypad>('5'));
      await _tap(tester, _in<CashKeypad>('0'));
      expect(find.text('Split into 2 checks'), findsOne);
      expect(_in<CashStage>('RM 50.00'), findsOne);
    });

    testWidgets('a shared unit and a whole one of a line read 1 1/2 and 1/2', (
      tester,
    ) async {
      await _t3(tester);
      await _byItem(tester);
      await _move(tester, [0, 4], 1);
      await _tick(tester, [0]);
      await _tap(tester, find.text('Share between checks'));
      await _tap(tester, _in<ShareChecksDialog>('Share'));
      await _move(tester, [0, 1, 2, 3], 2);
      await _continue(tester);
      expect(_in<CheckoutBill>('1 1/2'), findsOne);
      expect(_in<CheckoutBill>('38.70'), findsOne);
      await _tap(tester, find.bySemanticsLabel(RegExp('^Pay Check 2 now')));
      expect(_in<CheckoutBill>('1/2'), findsOne);
      expect(_in<CheckoutBill>('12.90'), findsOne);
    });

    testWidgets('a bill discount is shared, in one row of the check', (
      tester,
    ) async {
      final container = await _t3(tester);
      await pumpUntilDone(
        tester,
        container
            .read(
              ticketControllerProvider(TableTicket(tableIdOf('T3'))).notifier,
            )
            // Mall Tenant 15%.
            .applyDiscount(t3OrderId, '01a2789f-b08e-7a08-a811-7a1387f651df'),
      );
      await _byItem(tester);
      await _inTurn(tester);
      await _continue(tester);
      final order = await _stored(container);
      final [first, second] = [
        for (final part in order.split!.parts) part.bill!,
      ];
      expect(first.discount.isPositive, isTrue);
      expect(first.discount + second.discount, order.bill.discount);
      expect(_in<CheckoutBill>('Discounts share'), findsOne);
      expect(_in<CheckoutBill>('Mall Tenant 15%'), findsNothing);
      expect(
        _in<CheckoutBill>(
          '−RM ${(first.discount.sen / 100).toStringAsFixed(2)}',
        ),
        findsOne,
      );
    });

    testWidgets('a line to go carries no service charge on its check', (
      tester,
    ) async {
      final catalog = floorCatalog();
      await _t3(
        tester,
        catalog: catalog,
        order: t3OrderJson(catalog, wedgesTakeaway: true),
      );
      await _byItem(tester);
      await _move(tester, [4], 2);
      expect(_in<CheckBoard>('1 item, with SST'), findsOne);
      await _move(tester, [0, 1, 2, 3], 1);
      expect(_in<CheckBoard>('4 items, with SC & SST'), findsOne);
      await _continue(tester);
      // Nothing to go on check 1: no "(dine-in items)".
      expect(_in<CheckoutBill>('Service charge 10%'), findsOne);
      await _tap(tester, find.bySemanticsLabel(RegExp('^Pay Check 2 now')));
      expect(
        find.descendant(
          of: find.byType(CheckoutBill),
          matching: find.textContaining('Service charge'),
        ),
        findsNothing,
      );
      expect(_in<CheckoutBill>('SST 6%'), findsOne);
    });

    testWidgets('a takeaway splits by item too', (tester) async {
      final catalog = hungryHouseCatalog();
      final container = await pumpOrderScreen(tester, catalog: catalog);
      await fillDemoTicket(tester, container, catalog);
      await _tap(tester, find.text('Pay RM 107.27'));
      await _byItem(tester);
      final units = _rows.evaluate().length;
      await _move(tester, [0], 1);
      expect(_in<CheckBoard>('1 item, with SST'), findsOne);
      await _move(tester, [for (var i = 0; i < units - 1; i++) i], 2);
      await _continue(tester);
      expect(find.text('Split into 2 checks'), findsOne);
      await _exactCash(tester);
      await pumpUntil(
        tester,
        () => find.byType(PartPaidCard).evaluate().isNotEmpty,
      );
      await _tap(tester, find.text('Continue to Check 2'));
      expect(_in<CheckoutBill>('Check 2 total'), findsOne);
      await _exactCash(tester);
      await pumpUntil(
        tester,
        () => find.byType(PaidCard).evaluate().isNotEmpty,
      );
      expect(
        find.descendant(
          of: find.byType(PaidCard),
          matching: find.textContaining(', 2 checks'),
        ),
        findsOne,
      );
    });
  });

  group('leaving', () {
    testWidgets('nothing on a check, it goes back at once', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _tick(tester, [0]);
      await _tap(tester, find.text('Back to full bill'));
      expect(find.byType(PosDialog), findsNothing);
      expect(find.byType(CheckBoard), findsNothing);
      expect(_in<CheckoutBill>('Total'), findsOne);
      expect(await _sent(container, 'SplitCleared'), isEmpty);
    });

    testWidgets('checks that hold something are asked about: kept, or '
        'discarded with the stored split', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _inTurn(tester);
      await _continue(tester);
      await _tap(tester, find.text('Change split'));
      // The same checks, and the same bill panel as before.
      expect(_in<CheckBoard>('RM 95.61'), findsOne);
      expect(_in<CheckBoard>('RM 95.73'), findsOne);
      expect(find.text('Every item is on a check'), findsOne);

      await _tap(tester, find.text('Back to full bill'));
      expect(find.text('Discard these checks?'), findsOne);
      expect(find.text('The bill goes back to one payment.'), findsOne);
      await _tap(tester, find.text('Keep editing'));
      expect(_in<CheckBoard>('RM 95.61'), findsOne);
      expect((await _stored(container)).split, isNotNull);

      await _tap(tester, find.text('Back to full bill'));
      await tester.tap(find.text('Discard'));
      await pumpUntil(tester, () => find.byType(CheckBoard).evaluate().isEmpty);
      expect((await _stored(container)).split, isNull);
      expect(await _sent(container, 'SplitCleared'), hasLength(1));
      expect(_in<CheckoutBill>('RM 191.34'), findsOne);
      expect(find.textContaining('the split was removed'), findsNothing);
    });

    testWidgets('Change split and Continue as it was sends nothing new; '
        'another tab and back keeps the checks', (tester) async {
      final container = await _t3(tester);
      await _byItem(tester);
      await _inTurn(tester);
      await _continue(tester);
      await _tap(tester, find.text('Change split'));
      await _tap(tester, find.text('Equally'));
      expect(find.byType(EqualSetup), findsOne);
      // The whole bill is back beside another way of splitting.
      expect(_in<CheckoutBill>('RM 191.34'), findsOne);
      await _tap(tester, find.text('By item'));
      expect(_in<CheckBoard>('RM 95.61'), findsOne);
      await _continue(tester);
      expect(await _sent(container, 'SplitSet'), hasLength(1));
      expect(_in<CheckoutBill>('Check 1 total'), findsOne);
    });

    for (final (name, open) in [
      (
        'the question',
        (WidgetTester tester) => _tap(tester, find.text('Back to full bill')),
      ),
      (
        'the share dialog',
        (WidgetTester tester) async {
          await _tick(tester, [0]);
          await _tap(tester, find.text('Share between checks'));
        },
      ),
    ]) {
      testWidgets('the order cancelled elsewhere under $name leaves Checkout', (
        tester,
      ) async {
        final catalog = hungryHouseCatalog();
        final container = await pumpOrderScreen(tester, catalog: catalog);
        await fillDemoTicket(tester, container, catalog);
        final order = (container.read(
          ticketControllerProvider(const TakeawayTicket()),
        ) as OrderTicket).order;
        await _tap(tester, find.text('Pay RM 107.27'));
        await _byItem(tester);
        await _move(tester, [0], 1);
        await open(tester);
        expect(find.byType(PosDialog), findsOne);
        await _arrives(tester, container, {
          ...order.toJson(),
          'status': 'voided',
        });
        expect(find.byType(PosDialog), findsNothing);
        expect(find.byType(CheckoutPage), findsNothing);
      });
    }
  });

  testWidgets('it reads to a screen reader', (tester) async {
    final semantics = tester.ensureSemantics();
    await _t3(tester);
    await _byItem(tester);
    final row = find.bySemanticsLabel(
      'Classic Burger Combo\nRegular Fries\nCoca-Cola\n24.70',
    );
    expect(
      tester.getSemantics(row),
      isSemantics(hasCheckedState: true, isChecked: false, hasTapAction: true),
    );
    await _tap(tester, row);
    expect(
      tester.getSemantics(row),
      isSemantics(hasCheckedState: true, isChecked: true, hasTapAction: true),
    );
    expect(
      tester.getSemantics(find.bySemanticsLabel('7 items')),
      isSemantics(isLiveRegion: true),
    );
    await _tap(tester, find.bySemanticsLabel('Move 1 here, Check 2'));
    final cross = find.bySemanticsLabel(
      'Take Classic Burger Combo off Check 2',
    );
    expect(
      tester.getSemantics(cross),
      isSemantics(isButton: true, hasTapAction: true),
    );
    expect(tester.getSize(cross).width, 44);
    expect(tester.getSize(cross).height, greaterThanOrEqualTo(44));
    semantics.dispose();
  });
}

/// The same on a till against the fake server: it makes the order the
/// tablet did.
void _onTheTill() {
  final catalog = hungryHouseCatalog();

  late Till till;

  Future<T> settled<T extends Ticket>(TicketSource source) async {
    for (var i = 0; i < 200; i++) {
      final state = till.container.read(ticketControllerProvider(source));
      if (state is T) return state;
      await pumpEventQueue();
    }
    throw StateError('The ticket never settled on $T.');
  }

  Future<OrderDocument> stored(String id) async =>
      (await till.records.read(RecordRef(RecordType.order, id)))!
          as OrderDocument;

  Future<void> agreed(String id) async {
    final here = (await stored(id)).toJson();
    await till.sync();
    expect(await till.pending(), isEmpty);
    expect(till.server.records[(RecordType.order, id)], here);
    expect((await stored(id)).flags, isEmpty);
  }

  setUp(() async {
    till = Till(server: FakeSyncServer()..catalog = hungryHouseCatalogJson());
    till.container.listen(floorViewProvider, (_, _) {});
    await till.pairAndSync();
    final cashier = (await till.db.select(till.db.staffMembers).get())
        .firstWhere((member) => member.id == cashierId);
    till.container.read(signedInStaffProvider.notifier).signIn(cashier);
  });

  tearDown(() => till.container.dispose());

  for (final (name, source) in [
    ('a takeaway', const TakeawayTicket()),
    ('a table', TableTicket(tableIdOf('T3'))),
  ]) {
    test('$name by item, one shared 3 ways, check 2 paid first: the server '
        'agrees at each step', () async {
      till.container.listen(ticketControllerProvider(source), (_, _) {});
      await settled<DraftTicket>(source);
      final ticket = till.container.read(
        ticketControllerProvider(source).notifier,
      );
      for (final code in ['BUR-003', 'PIT-002', 'STK-002', 'BUR-003']) {
        final item = itemByCode(catalog, code);
        await ticket.addLine(
          item,
          ItemOptionsDraft.forNew(
            catalog,
            item,
            atTable: source is TableTicket,
          ),
        );
      }
      final id = (await settled<OrderTicket>(source)).order.id;
      final provider = checkoutControllerProvider(id);
      till.container.listen(provider, (_, _) {});
      final checkout = till.container.read(provider.notifier)
        ..openSplit()
        ..pickMode(SplitMode.item)
        ..addCheck();

      final order = await stored(id);
      final units = const CheckDraft().free(order);
      expect(units, hasLength(4));
      for (final (index, unit) in units.take(3).indexed) {
        checkout
          ..pickUnit(unit)
          ..assignPicked(index);
      }
      checkout
        ..pickUnit(units.last)
        ..sharePicked({0, 1, 2});
      expect(await checkout.continueToPay(order, catalog.charges), 3);
      await agreed(id);

      final parts = (await stored(id)).split!.parts;
      checkout.pickCheck(parts[1].id);
      for (final part in [parts[1], parts[0], parts[2]]) {
        final now = await stored(id);
        final stage = CheckoutStage.of(now, till.container.read(provider));
        expect((stage as PayPart).target.partId, part.id);
        checkout
          ..selectTab(CheckoutTab.card)
          ..setApprovalCode('A10422');
        final paid = await checkout.commit(
          CashDue.of(stage.target.amount, cashRounding: true),
        );
        expect(paid!.payments.last.partId, part.id);
        expect(paid.payments.last.amount, part.amount);
        await agreed(id);
      }
      final done = await stored(id);
      expect(done.status, OrderStatus.completed);
      expect(SplitView.of(done)!.left, Money.zero);
    });
  }
}
