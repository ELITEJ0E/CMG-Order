import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/ui/side_rail.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';

import 'catalog_fixtures.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';

const _takeaway = TakeawayTicket();

/// The Order screen on Hungry House's catalogue ([catalog] by default),
/// signed in as Aisyah, with the day open. The counter has sold
/// [lastOrderNumber] orders today, so the draft is T1-0421 (the
/// prototype's T-0420 is one before it, held). The menu shows its photos
/// when [photos] (as `pumpPosApp`'s).
Future<ProviderContainer> pumpOrderScreen(
  WidgetTester tester, {
  Catalog? catalog,
  bool withCatalog = true,
  int lastOrderNumber = 420,
  NavLayout layout = NavLayout.topBar,
  AppLanguage language = AppLanguage.en,
  ConnectionStatus? connection,
  int pendingSync = 0,
  int ordersBadge = 3,
  bool photos = false,
  List<Override> overrides = const [],
}) async {
  final container = await pumpPosApp(
    tester,
    device: testDevice().copyWith(lastOrderNumber: lastOrderNumber),
    catalog: withCatalog ? catalog ?? hungryHouseCatalog() : null,
    layout: layout,
    language: language,
    connection: connection,
    pendingSync: pendingSync,
    ordersBadge: ordersBadge,
    photos: photos,
    overrides: overrides,
  );
  await openTakeaway(tester, layout: layout, language: language);
  await settleTicket(tester, container);
  return container;
}

/// Taps the Takeaway tab in either layout.
Future<void> openTakeaway(
  WidgetTester tester, {
  NavLayout layout = NavLayout.topBar,
  AppLanguage language = AppLanguage.en,
}) async {
  final nav = layout == NavLayout.topBar
      ? find.byType(TopBar)
      : find.byType(SideRail);
  final label = switch (language) {
    AppLanguage.en => 'Takeaway',
    AppLanguage.ms => 'Bungkus',
    AppLanguage.zh => '外带',
  };
  final tab = find.descendant(of: nav, matching: find.text(label));
  await tester.tap(tab.first);
  await tester.pumpAndSettle();
}

/// Pumps until the ticket has left [NoTicket] (the store's first reads).
Future<void> settleTicket(
  WidgetTester tester,
  ProviderContainer container,
) async {
  for (var i = 0; i < 20; i++) {
    if (container.read(ticketControllerProvider(_takeaway)) is! NoTicket) break;
    await tester.pump(const Duration(milliseconds: 10));
  }
  await tester.pumpAndSettle();
}

/// Pumps until [condition] holds (at most 2 s of test time), then settles.
Future<void> pumpUntil(WidgetTester tester, bool Function() condition) async {
  for (var i = 0; i < 200 && !condition(); i++) {
    await tester.pump(const Duration(milliseconds: 10));
  }
  await tester.pumpAndSettle();
}

/// Runs a ticket action and pumps until it and the redraw are done. The
/// store's work needs the clock to move in a widget test, so the action is
/// not awaited bare.
Future<T> onTicket<T>(
  WidgetTester tester,
  ProviderContainer container,
  Future<T> Function(TicketController ticket) action,
) => pumpUntilDone(
  tester,
  action(container.read(ticketControllerProvider(_takeaway).notifier)),
);

/// Pumps until [future] completes, then settles; answers its value.
Future<T> pumpUntilDone<T>(WidgetTester tester, Future<T> future) async {
  var done = false;
  late T value;
  Object? error;
  StackTrace? stack;
  unawaited(
    future.then(
      (result) {
        value = result;
        done = true;
      },
      onError: (Object e, StackTrace s) {
        error = e;
        stack = s;
        done = true;
      },
    ),
  );
  for (var i = 0; i < 200 && !done; i++) {
    await tester.pump(const Duration(milliseconds: 10));
  }
  if (!done) throw StateError('The ticket action never finished.');
  if (error != null) Error.throwWithStackTrace(error!, stack!);
  await tester.pumpAndSettle();
  return value;
}

/// [draft] with the option named [name] tapped, in whichever group has it.
ItemOptionsDraft tapOption(ItemOptionsDraft draft, String name) {
  for (final group in draft.groups) {
    for (final option in group.resource.options) {
      if (option.name == name) return draft.tap(group.id, option.id);
    }
  }
  throw StateError('No option named $name');
}

/// [draft] with one more of the option named [name].
ItemOptionsDraft stepOption(ItemOptionsDraft draft, String name) {
  for (final group in draft.groups) {
    for (final option in group.resource.options) {
      if (option.name == name) return draft.step(group.id, option.id, 1);
    }
  }
  throw StateError('No option named $name');
}

/// The prototype's demo ticket (c02): Spicy Chicken Combo with Large
/// Fries, 2× Truffle Mayo and a note; 2× Classic Beef Burger with a cheese
/// slice; a Vanilla Ice Cream Sundae; a Large Café Latte. RM 107.27.
Future<void> fillDemoTicket(
  WidgetTester tester,
  ProviderContainer container,
  Catalog catalog,
) async {
  final combo = itemByCode(catalog, 'COM-002');
  var comboDraft = ItemOptionsDraft.forNew(catalog, combo);
  comboDraft = tapOption(comboDraft, 'Upgrade to Large Fries');
  comboDraft = stepOption(comboDraft, 'Truffle Mayo');
  comboDraft = stepOption(comboDraft, 'Truffle Mayo');
  comboDraft = comboDraft.withNote('Sauce on the side, extra napkins');

  final burger = itemByCode(catalog, 'BUR-001');
  final burgerDraft = stepOption(
    ItemOptionsDraft.forNew(catalog, burger),
    'Add Cheese Slice',
  ).withQuantity(2);

  final latte = itemByCode(catalog, 'DRK-002');
  final latteDraft = tapOption(
    ItemOptionsDraft.forNew(catalog, latte),
    'Large',
  );

  await onTicket(tester, container, (t) => t.addLine(combo, comboDraft));
  await onTicket(tester, container, (t) => t.addLine(burger, burgerDraft));
  await onTicket(
    tester,
    container,
    (t) => t.quickAdd(itemByCode(catalog, 'DES-003')),
  );
  await onTicket(tester, container, (t) => t.addLine(latte, latteDraft));
}
