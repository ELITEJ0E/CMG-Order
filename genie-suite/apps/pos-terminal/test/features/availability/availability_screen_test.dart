// Item availability over the Order screen, against the fake server: the
// real store, menu and client, so the tiles behind follow what is stored.
import 'dart:async';

import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/availability/domain/item_availability.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/availability/ui/availability_words.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

import '../../helpers/availability_screen.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/floor_screen.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';
import '../../helpers/training.dart';

const _combo = 'Classic Burger Combo';
const _everywhere = 'POS, Kiosk, Mini Program and Mobile App';

void main() {
  late AvailabilityServer server;

  setUp(() => server = AvailabilityServer());

  String idOf(String code) =>
      itemJsonByCode(server.sync.catalog, code)['id']! as String;

  String? toast(ProviderContainer app) => app.read(toastsProvider)?.text;

  Finder button(String item, String label) {
    final id = server.menu.items.firstWhere((i) => i.name == item).id;
    return find.descendant(
      of: find.byKey(ValueKey('availability-$id')),
      matching: find.widgetWithText(PosButton, label),
    );
  }

  /// The stored menu's item, as the Order screen has it.
  bool onPos(ProviderContainer app, String code) =>
      itemByCode(app.read(catalogProvider).value!, code).availability.pos;

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  Future<void> search(WidgetTester tester, String text) async {
    await tester.enterText(
      find.descendant(
        of: find.byType(AvailabilityDialog),
        matching: find.byType(PosTextField),
      ),
      text,
    );
    await tester.pumpAndSettle();
  }

  void setOffline(ProviderContainer app, {required bool offline}) =>
      (app.read(connectionMonitorProvider.notifier) as FakeConnectionMonitor)
          .set(
            offline
                ? ConnectionOffline(since: testNow)
                : ConnectionOnline(
                    lastSeen: testNow.add(const Duration(minutes: 1)),
                  ),
          );

  testWidgets('it opens on every item, in the outlet', (tester) async {
    await pumpAvailability(tester, server);
    expect(inAvailability('Item availability'), findsOne);
    expect(
      inAvailability('Mid Valley Megamall, changes update right away'),
      findsOne,
    );
    expect(
      inAvailability('Manage GrabFood and Foodpanda stock in Back Office.'),
      findsOne,
    );
    expect(inAvailability(_combo), findsOne);
    expect(isOn(tester, _combo, 'Mini Program'), isTrue);
    expect(find.bySemanticsLabel('Sold out 2'), findsOne);
    expect(server.sync.availabilityAsked, isEmpty);
  });

  testWidgets(
    'marked sold out: at once, then the tile behind; the ticket keeps its '
    'line, which still sells',
    (tester) async {
      final app = await pumpAvailability(tester, server, open: false);
      final combo = itemByCode(server.menu, 'COM-001');
      await onTicket(tester, app, (ticket) => ticket.quickAdd(combo));
      await openAvailability(tester);

      server.hold = Completer<void>();
      await tap(tester, button(_combo, 'Mark sold out'));
      expect(isOn(tester, _combo, 'POS'), isFalse);
      expect(isOn(tester, _combo, 'Mobile App'), isFalse);
      expect(button(_combo, 'Mark available'), findsOne);
      expect(find.bySemanticsLabel('Sold out 3'), findsOne);
      expect(onPos(app, 'COM-001'), isTrue);
      expect(toast(app), isNull);

      server.hold!.complete();
      await pumpUntil(tester, () => !onPos(app, 'COM-001'));
      expect(toast(app), '$_combo sold out on $_everywhere');
      expect(app.read(toastsProvider)!.tone, ToastTone.neutral);
      expect(server.sync.availabilityAsked.single.item, combo.id);
      expect(server.sync.availabilityAsked.single.body, {
        'staff_id': aisyah.id,
        'pos': false,
        'kiosk': false,
        'mini_program': false,
        'mobile_app': false,
      });

      await tap(tester, inAvailability('Done'));
      expect(find.byType(AvailabilityDialog), findsNothing);
      expect(
        find.descendant(
          of: find.byKey(ValueKey('tile-${combo.id}')),
          matching: find.text('Sold out'),
        ),
        findsOne,
      );
      final ticket = app.read(ticketControllerProvider(const TakeawayTicket()));
      expect(ticket.unsentQuantityOf(combo.id), 1);
      await tap(tester, find.textContaining(RegExp('^Pay RM ')));
      expect(find.byType(CheckoutPage), findsOne);
    },
  );

  testWidgets('one switch sends its channel alone, and says nothing', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server);
    await tap(tester, switchOf(_combo, 'Kiosk'));
    await pumpUntil(tester, () => server.sync.catalogFetches > 0);
    expect(server.sync.availabilityAsked.single.body, {
      'staff_id': aisyah.id,
      'kiosk': false,
    });
    expect(isOn(tester, _combo, 'Kiosk'), isFalse);
    expect(isOn(tester, _combo, 'POS'), isTrue);
    expect(onPos(app, 'COM-001'), isTrue);
    expect(toast(app), isNull);
    expect(app.read(availabilityControllerProvider).settled, isEmpty);
  });

  testWidgets('the tap area is 64 by 40', (tester) async {
    await pumpAvailability(tester, server);
    final at = tester.getCenter(switchOf(_combo, 'Kiosk'));
    await tester.tapAt(at + const Offset(-31, 19));
    await tester.pumpAndSettle();
    expect(isOn(tester, _combo, 'Kiosk'), isFalse);
  });

  testWidgets('Mark available turns every channel on, though one was off', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    expect(inAvailability(_combo), findsNothing);
    await tap(tester, button('Vanilla Milkshake', 'Mark available'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(toast(app), 'Vanilla Milkshake available on $_everywhere');
    expect(app.read(toastsProvider)!.tone, ToastTone.success);
    expect(server.sync.availabilityAsked.single.body, hasLength(5));
    // It stays in its place, and the count follows.
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    expect(find.bySemanticsLabel('Sold out 1'), findsOne);
  });

  testWidgets('under Sold out a double tap leaves the next item alone', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    final rows = app.read(availabilityListProvider)!.rows;
    final first = rows.first.item.name;
    final second = rows[1].item.name;
    server.hold = Completer<void>();
    final spot = tester.getCenter(button(first, 'Mark available'));
    await tester.tapAt(spot);
    await tester.pump(const Duration(milliseconds: 200));
    // The second tap lands where the first was: the row didn't move.
    await tester.tapAt(spot);
    await tester.pump();
    expect(inAvailability(second), findsOne);
    server.hold!.complete();
    await pumpUntil(tester, () => toast(app) != null);
    expect(server.sync.availabilityAsked, hasLength(1));
    expect(inAvailability(first), findsOne);
    expect(inAvailability(second), findsOne);

    // Another filter, and the changed item goes; the other is still off.
    await search(tester, 'a');
    await search(tester, '');
    expect(inAvailability(first), findsNothing);
    expect(inAvailability(second), findsOne);
  });

  testWidgets('a kept item leaves the list when the dialog opens again', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    await tap(tester, button('Vanilla Milkshake', 'Mark available'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    await tap(tester, inAvailability('Done'));
    await openAvailability(tester);
    expect(inAvailability('Vanilla Milkshake'), findsNothing);
  });

  testWidgets('a refused change on a kept row shows its true state', (
    tester,
  ) async {
    server.sync.availabilityProblem = (status: 500, code: 'server_error');
    final app = await pumpAvailability(tester, server);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    await tap(tester, button('Vanilla Milkshake', 'Mark available'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    expect(button('Vanilla Milkshake', 'Mark available'), findsOne);
  });

  testWidgets('while an item is sent, its taps are ignored; others work', (
    tester,
  ) async {
    await pumpAvailability(tester, server);
    server.hold = Completer<void>();
    await tap(tester, switchOf(_combo, 'POS'));
    await tester.tap(switchOf(_combo, 'POS'), warnIfMissed: false);
    await tester.tap(switchOf(_combo, 'Kiosk'), warnIfMissed: false);
    await tester.tap(button(_combo, 'Mark available'), warnIfMissed: false);
    await tap(tester, switchOf('Spicy Chicken Combo', 'POS'));
    expect(isOn(tester, _combo, 'POS'), isFalse);
    expect(isOn(tester, _combo, 'Kiosk'), isTrue);
    expect(isOn(tester, 'Spicy Chicken Combo', 'POS'), isFalse);

    server.hold!.complete();
    await pumpUntil(tester, () => server.sync.availabilityAsked.length == 2);
    expect(server.sync.availabilityAsked.map((asked) => asked.item).toSet(), {
      idOf('COM-001'),
      idOf('COM-002'),
    });
  });

  testWidgets('a second quick change is not taken back by the first one’s '
      'menu', (tester) async {
    final app = await pumpAvailability(tester, server);
    final shown = <bool>[];
    app.listen(availabilityListProvider, (_, list) {
      final row = list!.rows.firstWhere((r) => r.item.code == 'COM-002');
      shown.add(row.channels[SaleChannel.pos]!);
    });

    // The first change's menu is read, and is slow to come.
    final slow = server.holdMenu = Completer<void>();
    await tap(tester, switchOf(_combo, 'POS'));
    await tap(tester, switchOf('Spicy Chicken Combo', 'POS'));
    expect(server.sync.availabilityAsked, hasLength(2));
    shown.clear();
    server.holdMenu = null;
    slow.complete();
    await pumpUntil(tester, () => !onPos(app, 'COM-002'));
    expect(shown, isNotEmpty);
    expect(shown, everyElement(isFalse));
    expect(app.read(availabilityControllerProvider).settled, isEmpty);
  });

  testWidgets('a failure takes the change back and says so', (tester) async {
    server.sync.availabilityProblem = (status: 500, code: 'server_error');
    final app = await pumpAvailability(tester, server);
    server.hold = Completer<void>();
    await tap(tester, button(_combo, 'Mark sold out'));
    expect(isOn(tester, _combo, 'POS'), isFalse);
    server.hold!.complete();
    await pumpUntil(tester, () => toast(app) != null);
    expect(isOn(tester, _combo, 'POS'), isTrue);
    expect(toast(app), "That change wasn't made. Try again.");
    expect(app.read(toastsProvider)!.tone, ToastTone.failure);
  });

  testWidgets('an item deleted meanwhile leaves the list', (tester) async {
    final app = await pumpAvailability(tester, server);
    final items = server.sync.catalog['items']! as List;
    server.sync.catalog = {
      ...server.sync.catalog,
      'items': [
        for (final item in items.cast<Map<String, Object?>>())
          if (item['code'] != 'COM-001') item,
      ],
      'version': 'without the combo',
    };
    await tap(tester, switchOf(_combo, 'POS'));
    await pumpUntil(
      tester,
      () => app.read(catalogProvider).value!.items.length == 64,
    );
    expect(toast(app), "That change wasn't made. Try again.");
    expect(inAvailability(_combo), findsNothing);
  });

  testWidgets('no answer while still online: the menu is read at once', (
    tester,
  ) async {
    server.sync.loseAvailabilityAnswer = true;
    final app = await pumpAvailability(tester, server);
    await tap(tester, button(_combo, 'Mark sold out'));
    // It had arrived.
    await pumpUntil(tester, () => !onPos(app, 'COM-001'));
    expect(isOn(tester, _combo, 'POS'), isFalse);
    expect(server.sync.catalogFetches, 1);
  });

  testWidgets('no answer: taken back, and the menu read once back online', (
    tester,
  ) async {
    server.sync
      ..loseAvailabilityAnswer = true
      ..downWithLostAnswer = true;
    final app = await pumpAvailability(tester, server);
    await tap(tester, button(_combo, 'Mark sold out'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(
      toast(app),
      "No connection. Check the item once you're back online.",
    );
    expect(isOn(tester, _combo, 'POS'), isTrue);
    expect(server.sync.catalogFetches, 0);

    setOffline(app, offline: true);
    await tester.pumpAndSettle();
    server.sync.down = false;
    setOffline(app, offline: false);
    // It had arrived.
    await pumpUntil(tester, () => !onPos(app, 'COM-001'));
    expect(isOn(tester, _combo, 'POS'), isFalse);
    expect(server.sync.catalogFetches, 1);
  });

  testWidgets('offline it filters but changes nothing, then unlocks', (
    tester,
  ) async {
    final app = await pumpAvailability(
      tester,
      server,
      connection: ConnectionOffline(since: testNow),
    );
    expect(
      inAvailability('Changing availability needs a connection.'),
      findsOne,
    );
    await tester.tap(switchOf(_combo, 'POS'), warnIfMissed: false);
    await tester.tap(button(_combo, 'Mark sold out'), warnIfMissed: false);
    await tester.tap(inAvailability('Refresh menu'), warnIfMissed: false);
    await tester.pumpAndSettle();
    expect(isOn(tester, _combo, 'POS'), isTrue);
    expect(server.requests, isEmpty);
    await search(tester, 'milkshake');
    expect(inAvailability('Vanilla Milkshake'), findsOne);

    setOffline(app, offline: false);
    await tester.pumpAndSettle();
    expect(
      inAvailability('Manage GrabFood and Foodpanda stock in Back Office.'),
      findsOne,
    );
    await tap(tester, switchOf('Vanilla Milkshake', 'Kiosk'));
    await pumpUntil(tester, () => server.sync.availabilityAsked.isNotEmpty);
    expect(isOn(tester, 'Vanilla Milkshake', 'Kiosk'), isTrue);
  });

  testWidgets('in training the pencil says to end it, and nothing opens', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server, open: false);
    await startTraining(tester, app);
    await openAvailability(tester);
    expect(find.byType(AvailabilityDialog), findsNothing);
    expect(toast(app), 'End training first.');
  });

  testWidgets('training the server knows of takes the change back', (
    tester,
  ) async {
    server.sync.availabilityProblem = (status: 409, code: 'training_mode');
    final app = await pumpAvailability(tester, server);
    await tap(tester, switchOf(_combo, 'POS'));
    await pumpUntil(tester, () => toast(app) != null);
    // The till is not in training: the server hasn't had its end (T16b).
    expect(toast(app), 'Training has just ended. Try again.');
    expect(isOn(tester, _combo, 'POS'), isTrue);
  });

  testWidgets("another till's change comes with Refresh menu", (tester) async {
    final app = await pumpAvailability(tester, server);
    await tap(tester, inAvailability('Refresh menu'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(toast(app), 'Menu is up to date');

    server.sync
      ..setAvailability(idOf('COM-001'), {'pos': false})
      ..setAvailability(idOf('COM-002'), {'mobile_app': false});
    await tap(tester, inAvailability('Refresh menu'));
    await pumpUntil(tester, () => toast(app) != 'Menu is up to date');
    expect(toast(app), 'Menu updated (65 items, 2 changes)');
    expect(isOn(tester, _combo, 'POS'), isFalse);
    expect(isOn(tester, 'Spicy Chicken Combo', 'Mobile App'), isFalse);
    expect(find.bySemanticsLabel('Sold out 4'), findsOne);
  });

  testWidgets('Refresh menu is off while it runs, and says when it fails', (
    tester,
  ) async {
    final app = await pumpAvailability(tester, server);
    PosButton refresh() => tester.widget<PosButton>(
      find.widgetWithText(PosButton, 'Refresh menu'),
    );
    server.sync.failNext = 1;
    server.holdMenu = Completer<void>();
    await tap(tester, inAvailability('Refresh menu'));
    expect(refresh().onPressed, isNull);
    server.holdMenu!.complete();
    await pumpUntil(tester, () => toast(app) != null);
    expect(toast(app), "Couldn't sync. Try again.");
    expect(refresh().onPressed, isNotNull);
  });

  testWidgets('the filters are kept after Done', (tester) async {
    await pumpAvailability(tester, server);
    await tap(tester, inAvailability('All categories'));
    await tap(tester, find.text('Cold Drinks').last);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    await search(tester, 'VANILLA');
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    await tap(tester, inAvailability('Done'));

    await openAvailability(tester);
    expect(inAvailability('VANILLA'), findsOne);
    expect(inAvailability('Vanilla Milkshake'), findsOne);
    expect(inAvailability(_combo), findsNothing);
  });

  testWidgets('why nothing shows, and the way back', (tester) async {
    await pumpAvailability(tester, server);
    await tap(tester, find.bySemanticsLabel('Sold out 2'));
    await tap(tester, inAvailability('All categories'));
    await tap(tester, find.text('Burgers').last);
    expect(inAvailability('Nothing is sold out'), findsOne);

    await search(tester, 'zzz');
    expect(inAvailability('No items match “zzz”'), findsOne);
    await tap(tester, inAvailability('Clear search'));
    // The other two filters stay.
    expect(inAvailability('Nothing is sold out'), findsOne);
  });

  testWidgets('an empty category, then Show all', (tester) async {
    final catalog = hungryHouseCatalogJson();
    final categories = catalog['categories']! as List;
    server = AvailabilityServer(
      catalog: {
        ...catalog,
        'categories': [
          ...categories,
          {
            ...categories.first as Map<String, Object?>,
            'id': '0193a5c0-0000-7000-8000-00000000ca7e',
            'name': 'Specials',
          },
        ],
      },
    );
    await pumpAvailability(tester, server);
    await tap(tester, inAvailability('All categories'));
    await tap(tester, find.text('Specials').last);
    expect(inAvailability('No items in this category'), findsOne);
    await tap(tester, inAvailability('Show all'));
    expect(inAvailability(_combo), findsOne);
  });

  testWidgets('a tap beside it closes it', (tester) async {
    await pumpAvailability(tester, server);
    await tester.tapAt(const Offset(60, 400));
    await tester.pumpAndSettle();
    expect(find.byType(AvailabilityDialog), findsNothing);
  });

  testWidgets('the answer is told though the dialog is closed', (tester) async {
    final app = await pumpAvailability(tester, server);
    server.hold = Completer<void>();
    await tap(tester, button(_combo, 'Mark sold out'));
    await tap(tester, inAvailability('Done'));
    server.hold!.complete();
    await pumpUntil(tester, () => !onPos(app, 'COM-001'));
    expect(toast(app), '$_combo sold out on $_everywhere');
  });

  testWidgets('from a table’s ticket', (tester) async {
    final menu = floorCatalog();
    server.sync.catalog = menu.resource.toJson();
    final db = await floorDatabase(menu, b01: false);
    final app = await pumpPosApp(
      tester,
      catalog: menu,
      database: db,
      overrides: server.overrides(),
    );
    await openTable(tester, app, 'T7');
    await openAvailability(tester);
    final item = menu.items.first;
    await tap(tester, switchOf(item.name, 'POS'));
    await pumpUntil(
      tester,
      () => !app.read(catalogProvider).value!.items.first.availability.pos,
    );
    await tap(tester, inAvailability('Done'));
    expect(app.read(catalogProvider).value, isA<Catalog>());
    expect(find.byType(AvailabilityDialog), findsNothing);
  });

  testWidgets('POS only: one switch, one key, and no word of the others', (
    tester,
  ) async {
    final app = await pumpAvailability(
      tester,
      server,
      channels: [SaleChannel.pos],
    );
    expect(inAvailability('Kiosk'), findsNothing);
    expect(
      inAvailability('Manage GrabFood and Foodpanda stock in Back Office.'),
      findsNothing,
    );
    expect(find.bySemanticsLabel('Sold out 1'), findsOne);
    await tap(tester, button(_combo, 'Mark sold out'));
    await pumpUntil(tester, () => toast(app) != null);
    expect(toast(app), '$_combo sold out on POS');
    expect(server.sync.availabilityAsked.single.body, {
      'staff_id': aisyah.id,
      'pos': false,
    });
  });

  testWidgets('a toast with the keyboard up covers no footer action', (
    tester,
  ) async {
    await pumpAvailability(tester, server);
    tester.view.viewInsets = const FakeViewPadding(bottom: 380);
    addTearDown(tester.view.resetViewInsets);
    await search(tester, 'zzz');
    final refresh = tester.getRect(inAvailability('Refresh menu'));
    ProviderScope.containerOf(tester.element(inAvailability('Refresh menu')))
        .read(toastsProvider.notifier)
        .show('Café Latte sold out on POS, Kiosk, Mini Program and Mobile App');
    await tester.pumpAndSettle();
    final toast = tester.getRect(find.byType(PosToast));
    // The footer's whole row, whatever the width: the emulator's is narrower.
    expect(toast.top >= refresh.bottom || toast.bottom <= refresh.top, isTrue);
    final screen =
        tester.view.physicalSize.height / tester.view.devicePixelRatio;
    expect(toast.bottom, lessThan(screen - 380));
  });

  for (final language in AppLanguage.values) {
    testWidgets('no channel head is cut (${language.name})', (tester) async {
      await pumpAvailability(tester, server, language: language);
      final heads = find.descendant(
        of: find.byType(AvailabilityDialog),
        matching: find.byWidgetPredicate(
          (w) =>
              w is Text &&
              SaleChannel.values.any(
                (c) =>
                    w.data ==
                    tester
                        .element(find.byType(AvailabilityDialog))
                        .l10n
                        .saleChannel(c),
              ),
        ),
      );
      expect(heads, findsNWidgets(4));
      for (final head in heads.evaluate()) {
        final box = head.renderObject! as RenderParagraph;
        expect(
          box.didExceedMaxLines,
          isFalse,
          reason: '${(head.widget as Text).data}',
        );
      }
    });

    testWidgets('Clear search shows whole under the keyboard '
        '(${language.name})', (tester) async {
      await pumpAvailability(tester, server, language: language);
      // The real tablet's keyboard leaves the table about 165 px.
      tester.view.viewInsets = const FakeViewPadding(bottom: 380);
      addTearDown(tester.view.resetViewInsets);
      await search(tester, 'zzz');
      final scrolling = find
          .ancestor(
            of: find.textContaining('zzz'),
            matching: find.byType(SingleChildScrollView),
          )
          .first;
      // The room the keyboard leaves it: the Center around the scroller.
      final scroll = tester.getRect(
        find.ancestor(of: scrolling, matching: find.byType(Center)).first,
      );
      final rect = tester.getRect(
        find.descendant(of: scrolling, matching: find.byType(PosButton)),
      );
      expect(rect.bottom, lessThanOrEqualTo(scroll.bottom));
      expect(rect.top, greaterThanOrEqualTo(scroll.top));
    });

    testWidgets('a 100-letter name and the keyboard fit (${language.name})', (
      tester,
    ) async {
      final catalog = hungryHouseCatalogJson();
      final name = List.filled(10, 'Nasi Ayam').join(' ').padRight(100, 'x');
      itemJsonByCode(catalog, 'COM-001')['name'] = name;
      server = AvailabilityServer(catalog: catalog);
      await pumpAvailability(tester, server, language: language);
      expect(inAvailability(name), findsOne);
      expect(tester.takeException(), isNull);

      tester.view.viewInsets = const FakeViewPadding(bottom: 380);
      addTearDown(tester.view.resetViewInsets);
      await search(tester, 'zzz');
      expect(tester.takeException(), isNull);
    });
  }
}
