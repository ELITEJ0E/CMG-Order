import 'dart:async';
import 'dart:developer' as developer;
import 'dart:io';
import 'dart:math' as math;

import 'package:collection/collection.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:path_provider/path_provider.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photo_store.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'catalog_photos.g.dart';

/// The photos stored, for the screens: which of the catalogue's `image_url`s
/// have a file.
@immutable
class PhotoShelf {
  const new({required Directory this.directory, required this.names});

  /// No photos (and no folder): every item shows its icon.
  const new empty() : directory = null, names = const {};

  final Directory? directory;

  /// The stored files' names ([CatalogPhotoStore.fileNameOf]).
  final Set<String> names;

  /// The path of the stored photo for [imageUrl], or null when it has none
  /// or it is not stored (yet). A string, so a `select` on it rebuilds only
  /// when it changes.
  String? pathFor(String? imageUrl) {
    final directory = this.directory;
    if (imageUrl == null || directory == null) return null;
    final name = CatalogPhotoStore.fileNameOf(imageUrl);
    return names.contains(name) ? '${directory.path}/$name' : null;
  }

  /// The stored photo for [imageUrl], as [pathFor].
  File? fileFor(String? imageUrl) {
    final path = pathFor(imageUrl);
    return path == null ? null : File(path);
  }

  PhotoShelf _with(Set<String> names) =>
      PhotoShelf(directory: directory!, names: names);

  @override
  bool operator ==(Object other) =>
      other is PhotoShelf &&
      other.directory?.path == directory?.path &&
      const SetEquality<String>().equals(other.names, names);

  @override
  int get hashCode =>
      Object.hash(directory?.path, const SetEquality<String>().hash(names));
}

/// The folder the photos are kept in: in the app's support directory, which
/// Android does not empty under storage pressure (the cache would be), as
/// the photos must last offline as the menu does.
@Riverpod(keepAlive: true)
Future<Directory> catalogPhotoDirectory(Ref ref) async {
  final support = await getApplicationSupportDirectory();
  return await Directory('${support.path}/catalog-photos')
      .create(recursive: true);
}

/// The photos' own [Dio]: none of the terminal API's interceptors, so no
/// device token reaches a photo's host (it may be another), and a 401 from
/// one never reports the device revoked.
@Riverpod(keepAlive: true)
Dio catalogPhotoDio(Ref ref) {
  final dio = Dio(
    BaseOptions(
      connectTimeout: const Duration(seconds: 5),
      receiveTimeout: const Duration(seconds: 20),
    ),
  );
  ref.onDispose(dio.close);
  return dio;
}

/// Keeps a file for each photo the stored catalogue lists, so the menu shows
/// them offline: it fills the store when built (app start), when the
/// catalogue's version changes, and when the sync engine nudges it after
/// each pull ([fillSoon]), which is how a failed download is tried again.
///
/// A fill deletes what the catalogue no longer lists, then downloads what is
/// missing, four at a time in the catalogue's order, adding each to the
/// shelf as it lands. A photo refused for good (a 4xx, too large, its
/// content not its name twice) is not asked for again until the catalogue's
/// version changes; after a fill with a failure worth retrying, the next
/// waits 1 minute, doubling to 15. Nothing runs while offline.
@Riverpod(keepAlive: true)
class CatalogPhotos extends _$CatalogPhotos {
  static const downloadsAtOnce = 4;
  static const firstBackOff = Duration(minutes: 1);
  static const longestBackOff = Duration(minutes: 15);

  late CatalogPhotoStore _store;
  Future<void>? _running;
  var _again = false;

  /// The stored catalogue's version the memory below is about.
  String? _version;
  final _refused = <String>{};
  final _mismatched = <String>{};
  Duration? _backOff;
  DateTime? _retryAt;

  @override
  Future<PhotoShelf> build() async {
    ref.listen(
      catalogProvider.select((catalog) => catalog.value?.resource.version),
      (previous, next) {
        if (next != null && next != previous) unawaited(fillSoon());
      },
    );
    final directory = await ref.watch(catalogPhotoDirectoryProvider.future);
    _store = CatalogPhotoStore(
      directory: directory,
      dio: ref.watch(catalogPhotoDioProvider),
      apiBaseUrl: ref.watch(appConfigProvider).apiBaseUrl,
    );
    final shelf = PhotoShelf(directory: directory, names: await _store.names());
    // Files may be missing from a past failure: fill once the shelf is up.
    unawaited(Future<void>(fillSoon));
    return shelf;
  }

  /// Fills the store; one fill at a time, and one asked for while one runs
  /// runs once more after it. Never throws: a fill's failure is logged and
  /// the next one tries again.
  Future<void> fillSoon() {
    if (_running case final running?) {
      _again = true;
      return running;
    }
    return _running = _fillWhileAsked().whenComplete(() => _running = null);
  }

  Future<void> _fillWhileAsked() async {
    do {
      _again = false;
      try {
        await _fill();
        // Logged, never thrown: photos must not fail their caller (the sync
        // engine's pull).
      } on Object catch (error) {
        developer.log('Catalogue photos fill failed: $error', name: 'photos');
      }
    } while (_again && ref.mounted);
  }

  Future<void> _fill() async {
    await future;
    if (!ref.mounted) return;
    if (ref.read(connectionMonitorProvider) is ConnectionOffline) return;

    final row = await ref.read(catalogRepositoryProvider).stored();
    if (row == null) {
      // Never fetched, or unpaired: any photos are another outlet's.
      await _store.prune(const []);
      _remember(null);
      await _showStored();
      return;
    }
    final catalog = Catalog.tryFromRow(row);
    // What it lists is unknown: keep everything.
    if (catalog == null) return;
    _remember(row.version);

    final listed = <String>{
      for (final item in catalog.resource.items) ?item.imageUrl,
    };
    await _store.prune(listed);
    final stored = await _showStored();
    final missing = [
      for (final url in listed)
        if (!stored.contains(CatalogPhotoStore.fileNameOf(url)) &&
            !_refused.contains(url))
          url,
    ];
    if (missing.isEmpty) {
      _backOff = _retryAt = null;
      return;
    }
    final now = ref.read(clockProvider);
    if (_retryAt case final at? when now().isBefore(at)) return;

    var retry = false;
    final queue = missing.iterator;
    Future<void> worker() async {
      while (ref.mounted && queue.moveNext()) {
        final url = queue.current;
        switch (await _store.download(url)) {
          case PhotoStored(:final name):
            _add(name);
          case PhotoPermanentFailure():
            _refused.add(url);
          case PhotoTransientFailure(hashMismatch: true)
              when !_mismatched.add(url):
            _refused.add(url);
          case PhotoTransientFailure():
            retry = true;
        }
      }
    }

    await Future.wait([
      for (var i = 0; i < math.min(downloadsAtOnce, missing.length); i++)
        worker(),
    ]);
    if (retry) {
      final doubled = _backOff == null ? firstBackOff : _backOff! * 2;
      final backOff = doubled > longestBackOff ? longestBackOff : doubled;
      _backOff = backOff;
      _retryAt = now().add(backOff);
    } else {
      _backOff = _retryAt = null;
    }
  }

  /// A new catalogue version forgets the refusals and the back-off.
  void _remember(String? version) {
    if (version == _version) return;
    _version = version;
    _refused.clear();
    _mismatched.clear();
    _backOff = _retryAt = null;
  }

  /// Sets the shelf to the files stored; gives their names.
  Future<Set<String>> _showStored() async {
    final names = await _store.names();
    final shelf = state.value;
    if (ref.mounted && shelf != null) state = AsyncData(shelf._with(names));
    return names;
  }

  void _add(String name) {
    final shelf = state.value;
    if (!ref.mounted || shelf == null || shelf.names.contains(name)) return;
    state = AsyncData(shelf._with({...shelf.names, name}));
  }
}
