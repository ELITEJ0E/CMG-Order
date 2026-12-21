import 'dart:convert';

import 'package:drift/drift.dart' show DatabaseConnection;
import 'package:drift/native.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/app/pos_app.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/device_credentials.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/widgets/pin_pad.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/domain/orders_badge.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';
import 'package:pos_terminal/features/staff/domain/pin_checker.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/domain/staff_sync.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/data/sync_state_store.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:shared_preferences_platform_interface/in_memory_shared_preferences_async.dart';
import 'package:shared_preferences_platform_interface/shared_preferences_async_platform_interface.dart';

import 'fakes.dart';
import 'orders_screen.dart';
import 'photos.dart';
import 'staff_fixtures.dart';

/// The time every test's clock shows: 2:31 pm, as in the prototype.
final testNow = DateTime(2026, 12, 10, 14, 31);

/// The prototype's tablet: 1280×800 at 1x.
const testScreen = Size(1280, 800);

/// The dev config the tests run with.
final testConfig = AppConfig.parse(
  flavor: 'dev',
  apiBaseUrl: 'http://10.0.2.2:8004',
  debugBuild: true,
);

/// Pumps the whole app (router, shell, theme, languages) on a 1280×800
/// screen, with everything that ticks or calls out replaced: the clock is
/// [testNow], the connection is [connection], settings are in memory.
///
/// The tablet is paired as [device] (null: not paired), its staff list is
/// [staff], and [signedIn] is signed in (null: the lock screen). The
/// business day follows the device unless [businessDay] is given. PINs are
/// checked on the test's isolate. Sync does not run: its status is [sync]
/// (a [FakeSyncEngine]), [pendingSync] orders wait, the stored catalogue is
/// [catalog], no feed has been read, and Order history is empty. [overrides]
/// come last, to replace any of these.
///
/// The store is [database] (an in-memory one by default), holding the
/// paired device's row, the staff (the reducers need the actor) and the
/// catalogue when given, so the Order screen's commands apply locally. It
/// closes after the test.
///
/// The menu's photos are stored when [photos], for [catalog]'s items (from
/// Hungry House's seeded files, in a folder of the test's own, loaded into
/// the image cache before the app is pumped); otherwise none are, and every
/// item shows its icon. Either way the store never downloads.
///
/// Returns the app's container, to change state from the test.
Future<ProviderContainer> pumpPosApp(
  WidgetTester tester, {
  NavLayout layout = NavLayout.topBar,
  AppLanguage language = AppLanguage.en,
  ConnectionStatus? connection,
  Object? device = _defaultDevice,
  List<StaffMember>? staff,
  Object? signedIn = _defaultSignedIn,
  BusinessDayState? businessDay,
  int ordersBadge = 3,
  int pendingSync = 0,
  SyncStatus sync = const SyncStatus(),
  Catalog? catalog,
  AppDatabase? database,
  bool photos = false,
  List<Override> overrides = const [],
}) async {
  final pairedAs = identical(device, _defaultDevice)
      ? testDevice()
      : device as PairedDevice?;
  final staffList = staff ?? testStaff;
  final signedInStaff = identical(signedIn, _defaultSignedIn)
      ? aisyah
      : signedIn as StaffMember?;

  tester.view
    ..physicalSize = testScreen
    ..devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  SharedPreferencesAsyncPlatform.instance =
      InMemorySharedPreferencesAsync.empty();
  final store = await DeviceSettingsStore.open();
  await store.write(DeviceSettings(language: language, layout: layout));

  // Streams close at once, not one timer later: a provider disposed in the
  // last microtasks of a pump would leave drift's timer pending in fake time,
  // and `db.close` waits for it (it hung "Lock POS for night", T7d).
  final db =
      database ??
      AppDatabase(
        DatabaseConnection(
          NativeDatabase.memory(),
          closeStreamsSynchronously: true,
        ),
      );
  addTearDown(db.close);
  if (database == null) {
    await seedStore(db, device: pairedAs, staff: staffList, catalog: catalog);
  }

  final PhotoShelf shelf;
  if (photos && catalog != null) {
    final folder = photoFolder();
    shelf = PhotoShelf(
      directory: folder,
      names: seedHungryHousePhotos(folder, catalog.resource.toJson()),
    );
    await precachePhotos(tester, shelf);
  } else {
    shelf = const PhotoShelf.empty();
  }

  final container = ProviderContainer(
    overrides: [
      appDatabaseProvider.overrideWithValue(db),
      appConfigProvider.overrideWithValue(testConfig),
      deviceCredentialsProvider.overrideWithValue(MemoryDeviceCredentials()),
      deviceSessionProvider.overrideWith(() => FakeDeviceSession(pairedAs)),
      staffListProvider.overrideWithValue(AsyncData(staffList)),
      staffSyncProvider.overrideWith(FakeStaffSync.new),
      pinCheckerProvider.overrideWithValue(testPinChecker),
      signedInStaffProvider.overrideWithBuild((ref, _) => signedInStaff),
      if (businessDay != null)
        businessDayProvider.overrideWithBuild((ref, _) => businessDay),
      deviceSettingsStoreProvider.overrideWithValue(store),
      clockProvider.overrideWithValue(() => testNow),
      // An [overrides] entry for the minute clock moves it.
      if (!overrides.any((o) => o.origin == wallClockProvider))
        wallClockProvider.overrideWithValue(AsyncData(testNow)),
      connectionMonitorProvider.overrideWith(
        () => FakeConnectionMonitor(
          connection ?? ConnectionOnline(lastSeen: testNow),
        ),
      ),
      ordersBadgeCountProvider.overrideWithValue(ordersBadge),
      pendingSyncCountProvider.overrideWithValue(pendingSync),
      syncEngineProvider.overrideWith(() => FakeSyncEngine(sync)),
      // An [overrides] entry for the catalogue replaces this (a cold start).
      if (!overrides.any((o) => o.origin == catalogProvider))
        catalogProvider.overrideWithValue(AsyncData(catalog)),
      // Order history reads no server: an empty one unless [overrides]
      // gives its own.
      if (!overrides.any((o) => o.origin == orderHistoryRepositoryProvider))
        orderHistoryRepositoryProvider.overrideWithValue(
          FakeOrderHistoryRepository(),
        ),
      if (!overrides.any((o) => o.origin == catalogPhotosProvider))
        catalogPhotosProvider.overrideWith(
          () => FixedCatalogPhotos(shelf: shelf),
        ),
      storedBusinessDaysProvider.overrideWithValue(const AsyncData([])),
      syncStateRowProvider.overrideWithValue(const AsyncData(null)),
      ...overrides,
    ],
  );
  addTearDown(container.dispose);

  await tester.pumpWidget(
    UncontrolledProviderScope(container: container, child: const PosApp()),
  );
  await tester.pumpAndSettle();
  return container;
}

/// Fills [db] as a paired tablet's store: [device]'s row, [staff], and
/// [catalog] as the stored catalogue.
Future<void> seedStore(
  AppDatabase db, {
  required PairedDevice? device,
  required List<StaffMember> staff,
  Catalog? catalog,
}) async {
  if (device != null) await db.into(db.devices).insert(device);
  for (final member in staff) {
    await db.into(db.staffMembers).insertOnConflictUpdate(member);
  }
  if (device != null && catalog != null) {
    await db
        .into(db.storedCatalogs)
        .insert(
          StoredCatalog(
            outletId: device.outletId,
            version: catalog.version,
            document: jsonEncode(catalog.resource.toJson()),
            fetchedAt: catalog.fetchedAt,
            checkedAt: catalog.checkedAt,
          ),
        );
  }
}

const _defaultDevice = Object();
const _defaultSignedIn = Object();

/// Types [pin] on the keypad inside [within] (the only one by default).
Future<void> enterPin(WidgetTester tester, String pin, {Finder? within}) async {
  final keypad = within == null
      ? find.byType(PinKeypad)
      : find.descendant(of: within, matching: find.byType(PinKeypad));
  for (final digit in pin.split('')) {
    await tester.tap(find.descendant(of: keypad, matching: find.text(digit)));
    await tester.pump();
  }
  await tester.pumpAndSettle();
}
