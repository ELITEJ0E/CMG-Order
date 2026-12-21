import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:collection/collection.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photo_store.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/staff/data/staff_repository.dart';

import '../../helpers/api_container.dart';
import '../../helpers/catalog_fixtures.dart';
import '../../helpers/fakes.dart';
import '../../helpers/photos.dart';

/// Hungry House's first [count] items with a photo, and one without.
Map<String, Object?> menuOf(int count, {int skip = 0}) {
  final json = hungryHouseCatalogJson();
  final items = (json['items']! as List<Object?>).cast<Map<String, Object?>>();
  return {
    ...json,
    'items': [
      ...items.where((i) => i['image_url'] != null).skip(skip).take(count),
      items.firstWhere((i) => i['image_url'] == null),
    ],
  };
}

List<String> urlsOf(Map<String, Object?> menu) => [
  for (final item
      in (menu['items']! as List<Object?>).cast<Map<String, Object?>>())
    ?item['image_url'] as String?,
];

/// Serves the seeded photos by URL; a test sets an answer per URL, or holds
/// them all until [release].
class PhotoServer implements HttpClientAdapter {
  new(Map<String, Object?> catalog) {
    for (final item
        in (catalog['items']! as List<Object?>).cast<Map<String, Object?>>()) {
      final url = item['image_url'] as String?;
      if (url != null) _bytes[url] = photoBytes(item['code']! as String);
    }
  }

  final _bytes = <String, Uint8List>{};
  final requests = <String>[];
  final status = <String, int>{};
  Completer<void>? held;

  int asked(String url) => requests.where((r) => r == url).length;

  void hold() => held = Completer<void>();
  void release() => held?.complete();

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    final path = options.uri.path;
    requests.add(path);
    await held?.future;
    final code = status[path] ?? 200;
    return ResponseBody.fromBytes(
      code == 200 ? _bytes[path]! : Uint8List(0),
      code,
      headers: {
        Headers.contentTypeHeader: ['image/jpeg'],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

/// Counts the stored catalogue's reads: one per fill.
class CountingCatalogs extends CatalogRepository {
  new({required super.database, required super.api, required super.staff});

  int reads = 0;

  @override
  Future<StoredCatalog?> stored() {
    reads++;
    return super.stored();
  }
}

void main() {
  late Directory folder;
  late PhotoServer server;
  late ApiHarness harness;
  late FakeConnectionMonitor monitor;
  late CountingCatalogs catalogs;
  var now = DateTime(2026, 12, 10, 14, 31);
  final everything = hungryHouseCatalogJson();

  ProviderContainer start() {
    folder = photoFolder();
    server = PhotoServer(everything);
    now = DateTime(2026, 12, 10, 14, 31);
    monitor = FakeConnectionMonitor(ConnectionOnline(lastSeen: now));
    harness = ApiHarness(
      clock: () => now,
      overrides: [
        catalogPhotosProvider.overrideWith(CatalogPhotos.new),
        catalogPhotoDirectoryProvider.overrideWith((ref) async => folder),
        catalogPhotoDioProvider.overrideWithValue(
          Dio()..httpClientAdapter = server,
        ),
        connectionMonitorProvider.overrideWith(() => monitor),
        catalogRepositoryProvider.overrideWith(
          (ref) => catalogs = CountingCatalogs(
            database: ref.watch(appDatabaseProvider),
            api: ref.watch(terminalApiProvider),
            staff: ref.watch(staffRepositoryProvider),
          ),
        ),
      ],
    );
    // The menu's tiles watch the shelf: unwatched, the store is paused, and
    // so is its watch on the catalogue (the sync engine's nudge still fills).
    harness.container.listen(catalogPhotosProvider, (_, _) {});
    return harness.container;
  }

  Future<void> store(Object? menu, {String version = 'v1'}) async {
    final db = harness.database;
    await db.delete(db.storedCatalogs).go();
    if (menu == null) return;
    await db
        .into(db.storedCatalogs)
        .insert(
          StoredCatalog(
            outletId: 'out-mvm',
            version: version,
            document: menu is String ? menu : jsonEncode(menu),
            fetchedAt: now,
            checkedAt: now,
          ),
        );
  }

  Set<String> namesOf(Iterable<String> urls) => {
    for (final url in urls) CatalogPhotoStore.fileNameOf(url),
  };

  Set<String> files() => {
    for (final file in folder.listSync()) file.uri.pathSegments.last,
  };

  /// Waits for [done], polling (downloads write real files).
  Future<void> until(bool Function() done) async {
    final deadline = DateTime.now().add(const Duration(seconds: 5));
    while (!done()) {
      if (DateTime.now().isAfter(deadline)) fail('Timed out');
      await Future<void>.delayed(const Duration(milliseconds: 5));
    }
  }

  /// Starts the store and waits for its first fill (and the one the
  /// catalogue's first version asks for) to end.
  Future<CatalogPhotos> started(ProviderContainer container) async {
    await container.read(catalogPhotosProvider.future);
    final photos = container.read(catalogPhotosProvider.notifier);
    await photos.fillSoon();
    return photos;
  }

  PhotoShelf shelfOf(ProviderContainer container) =>
      container.read(catalogPhotosProvider).requireValue;

  test('fills on start: each listed photo is stored and on the shelf, in the '
      "catalogue's order", () async {
    final container = start();
    final menu = menuOf(6);
    await store(menu);

    await started(container);

    final urls = urlsOf(menu);
    expect(server.requests.toSet(), urls.toSet());
    expect(server.requests.take(4).toSet(), urls.take(4).toSet());
    expect(files(), namesOf(urls));
    expect(shelfOf(container).names, namesOf(urls));
    expect(
      shelfOf(container).fileFor(urls.first)!.readAsBytesSync(),
      photoBytes('COM-001'),
    );
    expect(shelfOf(container).fileFor(null), isNull);
  });

  test('a new catalogue version fills again and deletes the photos it no '
      'longer lists', () async {
    final container = start();
    final first = menuOf(3);
    await store(first);
    await started(container);

    final second = menuOf(3, skip: 3);
    await store(second, version: 'v2');

    // The shelf takes a photo just after its file lands: wait for the shelf.
    await until(
      () => const SetEquality<String>().equals(
        shelfOf(container).names,
        namesOf(urlsOf(second)),
      ),
    );
    expect(files(), namesOf(urlsOf(second)));
    expect(shelfOf(container).fileFor(urlsOf(first).first), isNull);
  });

  test('no stored catalogue deletes every photo; one that cannot be read '
      'deletes none', () async {
    final container = start();
    final kept = CatalogPhotoStore.fileNameOf(urlsOf(everything).first);
    File('${folder.path}/$kept').writeAsBytesSync([1]);
    await store('{"version": "v1"}');

    final photos = await started(container);
    expect(files(), {kept});

    await store(null);
    await photos.fillSoon();
    expect(files(), isEmpty);
    expect(shelfOf(container).names, isEmpty);
  });

  test('a 404 is not asked for again until the version changes', () async {
    final container = start();
    final menu = menuOf(2);
    final missing = urlsOf(menu).first;
    server.status[missing] = 404;
    await store(menu);

    final photos = await started(container);
    now = now.add(const Duration(hours: 1));
    await photos.fillSoon();
    expect(server.asked(missing), 1);

    await store(menu, version: 'v2');
    await photos.fillSoon();
    expect(server.asked(missing), 2);
  });

  test('a failure worth retrying waits 1 minute, then 2', () async {
    final container = start();
    final menu = menuOf(2);
    final flaky = urlsOf(menu).first;
    server.status[flaky] = 503;
    await store(menu);
    final photos = await started(container);
    expect(server.asked(flaky), 1);

    await photos.fillSoon();
    expect(server.asked(flaky), 1, reason: 'within the first minute');

    now = now.add(const Duration(minutes: 1));
    await photos.fillSoon();
    expect(server.asked(flaky), 2);

    now = now.add(const Duration(minutes: 1));
    await photos.fillSoon();
    expect(server.asked(flaky), 2, reason: 'the back-off doubled');

    now = now.add(const Duration(minutes: 1));
    server.status.remove(flaky);
    await photos.fillSoon();
    expect(server.asked(flaky), 3);
    expect(shelfOf(container).names, namesOf(urlsOf(menu)));
  });

  test('a photo whose content is not its name is tried once more, then not '
      'again', () async {
    final container = start();
    final menu = menuOf(2);
    final [wrong, other] = urlsOf(menu);
    server._bytes[wrong] = server._bytes[other]!;
    await store(menu);
    final photos = await started(container);

    now = now.add(const Duration(minutes: 1));
    await photos.fillSoon();
    now = now.add(const Duration(hours: 1));
    await photos.fillSoon();

    expect(server.asked(wrong), 2);
    expect(files(), namesOf([other]));
  });

  test('offline, a fill does nothing', () async {
    final container = start()..read(connectionMonitorProvider);
    monitor.set(ConnectionOffline(since: now));
    final stray = File('${folder.path}/stray.jpg')..writeAsBytesSync([1]);
    await store(menuOf(2));

    await started(container);

    expect(server.requests, isEmpty);
    expect(stray.existsSync(), isTrue);
  });

  test('fills asked for while one runs make one more, not one each', () async {
    final container = start();
    final menu = menuOf(2);
    await store(menu);
    await container.read(catalogPhotosProvider.future);
    final photos = container.read(catalogPhotosProvider.notifier);
    server.hold();
    final first = photos.fillSoon();
    await until(() => server.requests.isNotEmpty);
    final readsBefore = catalogs.reads;

    unawaited(photos.fillSoon());
    unawaited(photos.fillSoon());
    server.release();
    await first;

    expect(catalogs.reads - readsBefore, 1);
  });

  test('the shelf gains each photo as it lands', () async {
    final container = start();
    final menu = menuOf(6);
    final urls = urlsOf(menu);
    await store(menu);
    await container.read(catalogPhotosProvider.future);
    final photos = container.read(catalogPhotosProvider.notifier);
    final shelves = <int>[];
    container.listen(
      catalogPhotosProvider,
      (previous, next) => shelves.add(next.requireValue.names.length),
    );

    await photos.fillSoon();

    expect(shelves, containsAllInOrder([1, 2, 3, 4, 5, 6]));
    expect(shelfOf(container).names, namesOf(urls));
  });
}
