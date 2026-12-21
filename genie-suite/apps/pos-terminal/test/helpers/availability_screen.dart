import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_riverpod/misc.dart' show Override;
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/pos_switch.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import 'catalog_fixtures.dart';
import 'fake_http.dart';
import 'fake_sync_server.dart';
import 'order_screen.dart';
import 'photos.dart';
import 'pump_app.dart';

/// A [FakeSyncServer] with the app's menu. An availability change waits for
/// [hold] before the server sees it; a menu is as it was when asked for, and
/// its answer waits for [holdMenu].
class AvailabilityServer extends FakeAdapter {
  new({Map<String, Object?>? catalog})
    : sync = FakeSyncServer()..catalog = catalog ?? hungryHouseCatalogJson(),
      super((_) => throw UnimplementedError()) {
    respond = sync.respond;
  }

  final FakeSyncServer sync;
  Completer<void>? hold;
  Completer<void>? holdMenu;

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (options.method == 'PUT') await hold?.future;
    final answer = await super.fetch(options, null, cancelFuture);
    if (options.path.endsWith('/catalog')) await holdMenu?.future;
    return answer;
  }

  /// The server's menu as the app keeps it.
  Catalog get menu => Catalog(
    resource: api.CatalogResource.fromJson(sync.catalog),
    fetchedAt: DateTime(2026, 12, 10, 14, 10),
    checkedAt: DateTime(2026, 12, 10, 14, 10),
  );

  /// The app against this server, its menu read from the store as it
  /// changes. [channels] are those the outlet sells on.
  List<Override> overrides({List<SaleChannel>? channels}) => [
    // The menu is past the size dio decodes in an isolate, which never
    // answers in a test's fake time.
    terminalDioProvider.overrideWith(
      (ref) =>
          createTerminalDio(testConfig, adapter: this)
            ..transformer = SyncTransformer(),
    ),
    catalogProvider.overrideWith(
      (ref) => ref.watch(catalogRepositoryProvider).watch(),
    ),
    if (channels != null) saleChannelsProvider.overrideWithValue(channels),
  ];
}

/// The Order screen over [server], then Item availability open on it unless
/// [open] is false.
Future<ProviderContainer> pumpAvailability(
  WidgetTester tester,
  AvailabilityServer server, {
  bool open = true,
  bool photos = false,
  AppLanguage language = AppLanguage.en,
  ConnectionStatus? connection,
  List<SaleChannel>? channels,
}) async {
  final container = await pumpOrderScreen(
    tester,
    catalog: server.menu,
    photos: photos,
    language: language,
    connection: connection,
    overrides: server.overrides(channels: channels),
  );
  if (photos) {
    final shelf = container.read(catalogPhotosProvider).value!;
    await precachePhotos(tester, shelf, size: 44, height: 32);
  }
  if (open) await openAvailability(tester, language: language);
  return container;
}

/// Taps the pencil beside Search menu.
Future<void> openAvailability(
  WidgetTester tester, {
  AppLanguage language = AppLanguage.en,
}) async {
  await tester.tap(
    find.bySemanticsLabel(switch (language) {
      AppLanguage.en => 'Item availability',
      AppLanguage.ms => 'Ketersediaan item',
      AppLanguage.zh => '商品供应',
    }),
  );
  await tester.pumpAndSettle();
}

/// [text] in the dialog.
Finder inAvailability(String text) => find.descendant(
  of: find.byType(AvailabilityDialog),
  matching: find.text(text),
);

/// The switch of [item] for [channel], by their names on screen.
Finder switchOf(String item, String channel) => find.byWidgetPredicate(
  (widget) => widget is PosSwitch && widget.label == '$item on $channel',
);

bool isOn(WidgetTester tester, String item, String channel) =>
    tester.widget<PosSwitch>(switchOf(item, channel)).value;
