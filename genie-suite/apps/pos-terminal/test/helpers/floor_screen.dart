import 'package:drift/drift.dart' show DatabaseConnection;
import 'package:drift/native.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

import 'floor_fixtures.dart';
import 'order_screen.dart';
import 'pump_app.dart';
import 'staff_fixtures.dart';

/// A test store holding the paired device, the staff and [catalog], with
/// b01's open orders when [b01].
Future<AppDatabase> floorDatabase(Catalog catalog, {bool b01 = true}) async {
  final db = AppDatabase(
    DatabaseConnection(
      NativeDatabase.memory(),
      closeStreamsSynchronously: true,
    ),
  );
  await seedStore(db, device: testDevice(), staff: testStaff, catalog: catalog);
  if (b01) await seedB01Floor(db, catalog);
  return db;
}

/// The app on the floor (Tables, the home tab) at `testNow`, Aisyah signed
/// in (on the lock screen when [signedOut]), over [catalog] (default
/// [floorCatalog]) and b01's open orders (slice T9c's screen and golden
/// fixture). The menu shows its photos when [photos].
Future<ProviderContainer> pumpFloor(
  WidgetTester tester, {
  Catalog? catalog,
  bool b01 = true,
  ConnectionStatus? connection,
  bool signedOut = false,
  bool photos = false,
  AppLanguage language = AppLanguage.en,
  List<Override> overrides = const [],
}) async {
  final shown = catalog ?? floorCatalog();
  final db = await floorDatabase(shown, b01: b01);
  return signedOut
      ? await pumpPosApp(
          tester,
          catalog: shown,
          database: db,
          connection: connection,
          photos: photos,
          language: language,
          signedIn: null,
          overrides: overrides,
        )
      : await pumpPosApp(
          tester,
          catalog: shown,
          database: db,
          connection: connection,
          photos: photos,
          language: language,
          overrides: overrides,
        );
}

/// A table's ticket (slice T9d): the app at `testNow` over [catalog]
/// (default [floorCatalog]) and [orders] (stored order JSON), then at the
/// table [name]'s ticket.
Future<ProviderContainer> pumpTable(
  WidgetTester tester,
  String name, {
  Catalog? catalog,
  List<Map<String, Object?>> orders = const [],
  bool photos = false,
  AppLanguage language = AppLanguage.en,
}) async {
  final container = await pumpFloorOrders(
    tester,
    orders,
    catalog: catalog,
    photos: photos,
    language: language,
  );
  await openTable(tester, container, name);
  return container;
}

/// The floor over [orders] instead of b01's.
Future<ProviderContainer> pumpFloorOrders(
  WidgetTester tester,
  List<Map<String, Object?>> orders, {
  Catalog? catalog,
  bool photos = false,
  AppLanguage language = AppLanguage.en,
}) async {
  final shown = catalog ?? floorCatalog();
  final db = await floorDatabase(shown, b01: false);
  await storeServerOrders(db, orders);
  return await pumpStore(
    tester,
    db,
    catalog: shown,
    photos: photos,
    language: language,
  );
}

/// The app over [db], a [floorDatabase] already filled.
Future<ProviderContainer> pumpStore(
  WidgetTester tester,
  AppDatabase db, {
  required Catalog catalog,
  bool photos = false,
  AppLanguage language = AppLanguage.en,
  List<Override> overrides = const [],
}) => pumpPosApp(
  tester,
  catalog: catalog,
  database: db,
  photos: photos,
  language: language,
  overrides: overrides,
);

/// Opens the table [name]'s ticket and waits for its order.
Future<void> openTable(
  WidgetTester tester,
  ProviderContainer container,
  String name,
) async {
  final id = tableIdOf(name);
  container
      .read(routerProvider)
      .goNamed('table', pathParameters: {'tableId': id});
  await tester.pumpAndSettle();
  await pumpUntil(
    tester,
    () =>
        container.read(ticketControllerProvider(TableTicket(id))) is! NoTicket,
  );
}

/// Puts a bill discount on T3's order (Senior Citizen) and another on T8's
/// (Mall Tenant), so the two can't share a bill (slice T9f); or the
/// [discounts] given, by table.
Future<void> discountBills(
  WidgetTester tester,
  ProviderContainer container, {
  Map<String, String> discounts = const {
    'T3': '01a2789f-b08c-766e-ac3e-d71226c80b6a',
    'T8': '01a2789f-b08e-7a08-a811-7a1387f651df',
  },
}) async {
  for (final MapEntry(key: name, value: discountId) in discounts.entries) {
    final id = tableIdOf(name);
    final order = container.read(floorViewProvider)!.table(id)!.order!.id;
    final source = ticketControllerProvider(TableTicket(id));
    // Kept alive while its order loads and the discount is applied.
    final kept = container.listen(source, (_, _) {});
    await pumpUntil(tester, () => container.read(source) is OrderTicket);
    await pumpUntilDone(
      tester,
      container.read(source.notifier).applyDiscount(order, discountId),
    );
    kept.close();
  }
}
