import 'package:flutter/widgets.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_page.dart';
import 'package:pos_terminal/features/cash_setup/ui/cash_setup_rail.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/lock/ui/day_closed_view.dart';
import 'package:pos_terminal/features/lock/ui/lock_page.dart';
import 'package:pos_terminal/features/order/ui/takeaway_page.dart';
import 'package:pos_terminal/features/orders/ui/orders_page.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/pairing/ui/pairing_page.dart';
import 'package:pos_terminal/features/shell/domain/shell_tab.dart';
import 'package:pos_terminal/features/shell/ui/app_shell.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/domain/move_merge_session.dart';
import 'package:pos_terminal/features/tables/ui/floor_editor_page.dart';
import 'package:pos_terminal/features/tables/ui/table_page.dart';
import 'package:pos_terminal/features/tables/ui/tables_page.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'router.g.dart';

abstract final class Routes {
  /// Full service signs in to Tables (the prototype's `b28`).
  static const home = '/tables';
  static const lock = '/lock';

  /// Pairing: the first screen of a tablet not paired.
  static const pair = '/pair';

  /// While the device's pairing is read from storage, at start.
  static const start = '/start';
}

/// Where the app must be, given the pairing and who is signed in; null to
/// stay at [location].
///
/// - Reading the pairing: the start screen.
/// - Not paired: pairing. Paired on the pairing page: it stays, to show
///   what the tablet was paired as; its Continue goes on.
/// - Nobody signed in: the lock screen (pages outside it need someone).
/// - Signed in, on the lock or start screen: home.
String? redirectFor({
  required AsyncValue<Object?> device,
  required bool signedIn,
  required String location,
}) {
  if (!device.hasValue && !device.hasError) {
    return location == Routes.start ? null : Routes.start;
  }
  if (device.value == null) return location == Routes.pair ? null : Routes.pair;
  if (location == Routes.pair) return null;
  if (!signedIn) return location == Routes.lock ? null : Routes.lock;
  if (location == Routes.lock || location == Routes.start) return Routes.home;
  return null;
}

/// Routes inside the shell that hide the navigation, by route name: Checkout
/// (T6, with split bill in it), a table's (T9d) and the floor plan editor
/// (T9g). The lock screen is outside the shell altogether.
const routesWithoutNav = <String>{'checkout', 'table-checkout', 'floor-editor'};

@Riverpod(keepAlive: true)
GoRouter router(Ref ref) {
  // The router asks again whenever the pairing or the signed-in staff
  // member changes.
  final refresh = ValueNotifier(0);
  ref
    ..listen(deviceSessionProvider, (_, _) => refresh.value++)
    ..listen(signedInStaffProvider, (_, _) => refresh.value++);

  final router = GoRouter(
    initialLocation: Routes.start,
    refreshListenable: refresh,
    redirect: (context, state) => redirectFor(
      device: ref.read(deviceSessionProvider),
      signedIn: ref.read(signedInStaffProvider) != null,
      location: state.matchedLocation,
    ),
    routes: [
      StatefulShellRoute.indexedStack(
        builder: (context, state, shell) => AppShell(
          current: ShellTab.values[shell.currentIndex],
          showNav: !routesWithoutNav.contains(state.topRoute?.name),
          // Cash & Setup's sections, docked beside the side rail (call 2).
          subRail: ShellTab.values[shell.currentIndex] == ShellTab.cashSetup
              ? CashSetupRail(
                  current: CashSetupSection.of(state.uri.toString()),
                  docked: true,
                )
              : null,
          onSelect: (tab) {
            // Leaving Tables ends Move or Merge there, nothing changed.
            if (tab != ShellTab.tables) {
              ref.read(moveMergeSessionProvider.notifier).end();
            }
            shell.goBranch(
              tab.index,
              // Tapping the open page again goes back to its start; Tables
              // always opens the floor (slice T9d call 2: a table's ticket
              // keeps its items when left).
              initialLocation:
                  tab == ShellTab.tables || tab.index == shell.currentIndex,
            );
          },
          // Signing out: the router then shows the lock screen.
          onLock: () => ref.read(signedInStaffProvider.notifier).lock(),
          child: shell,
        ),
        branches: [
          for (final tab in ShellTab.values)
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: tab.path,
                  name: tab.name,
                  pageBuilder: (context, state) =>
                      NoTransitionPage(child: _page(tab)),
                  routes: [
                    // Checkout, named for the order it takes payment for:
                    // the Paid card still shows it after the ticket moves
                    // on.
                    if (tab == ShellTab.takeaway)
                      GoRoute(
                        path: 'checkout/:orderId',
                        name: 'checkout',
                        pageBuilder: (context, state) => NoTransitionPage(
                          child: CheckoutPage(
                            orderId: state.pathParameters['orderId']!,
                          ),
                        ),
                      ),
                    // A table's ticket (slice T9 call 4): the navigation
                    // stays, with Tables lit.
                    if (tab == ShellTab.tables)
                      GoRoute(
                        path: 'table/:tableId',
                        name: 'table',
                        pageBuilder: (context, state) => NoTransitionPage(
                          child: BusinessDayGate(
                            child: TablePage(
                              tableId: state.pathParameters['tableId']!,
                            ),
                          ),
                        ),
                        routes: [
                          // Under the ticket, so Checkout's back lands on
                          // it.
                          GoRoute(
                            path: 'checkout/:orderId',
                            name: 'table-checkout',
                            pageBuilder: (context, state) => NoTransitionPage(
                              child: CheckoutPage(
                                orderId: state.pathParameters['orderId']!,
                              ),
                            ),
                          ),
                        ],
                      ),
                    // The floor plan editor (slice T9g), entered with a
                    // manager's approval only; a route restored without
                    // one is the floor.
                    if (tab == ShellTab.tables)
                      GoRoute(
                        path: 'edit',
                        name: 'floor-editor',
                        redirect: (context, state) =>
                            state.extra is FloorEditorStart
                            ? null
                            : Routes.home,
                        pageBuilder: (context, state) => NoTransitionPage(
                          child: BusinessDayGate(
                            child: FloorEditorPage(
                              start: state.extra! as FloorEditorStart,
                            ),
                          ),
                        ),
                      ),
                    // Cash & Setup's sections but Current drawer, which is
                    // the branch's root (call 1).
                    if (tab == ShellTab.cashSetup)
                      for (final section in CashSetupSection.values)
                        if (section.segment.isNotEmpty)
                          GoRoute(
                            path: section.segment,
                            name: 'cash-setup-${section.segment}',
                            pageBuilder: (context, state) => NoTransitionPage(
                              child: CashSetupPage(section: section),
                            ),
                          ),
                  ],
                ),
              ],
            ),
        ],
      ),
      GoRoute(
        path: Routes.lock,
        name: 'lock',
        builder: (context, state) => const LockPage(),
      ),
      GoRoute(
        path: Routes.pair,
        name: 'pair',
        builder: (context, state) => const PairingPage(),
      ),
      GoRoute(
        path: Routes.start,
        name: 'start',
        builder: (context, state) =>
            ColoredBox(color: PosTokens.of(context).colors.background),
      ),
    ],
  );
  ref.onDispose(() {
    router.dispose();
    refresh.dispose();
  });
  return router;
}

Widget _page(ShellTab tab) => switch (tab) {
  // The pages that sell need an open business day (a08 in their place).
  ShellTab.tables => const BusinessDayGate(child: TablesPage()),
  ShellTab.takeaway => const BusinessDayGate(child: TakeawayPage()),
  ShellTab.orders => const OrdersPage(),
  ShellTab.cashSetup => const CashSetupPage(section: CashSetupSection.drawer),
};
