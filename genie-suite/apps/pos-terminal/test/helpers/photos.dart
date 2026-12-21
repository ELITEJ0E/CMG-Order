import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:crypto/crypto.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/widgets/cover_file_image.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photo_store.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';

/// Hungry House's photos as the backend seeds them (`<item code>.jpg`), read
/// in place: the same files the fixture's `image_url`s name by content.
const hungryHousePhotos =
    '../pos/database/seeders/catalogs/hungry-house-images';

/// The seeded photo of the item with [code].
Uint8List photoBytes(String code) =>
    File('$hungryHousePhotos/$code.jpg').readAsBytesSync();

/// A folder of its own for the test, deleted after it.
Directory photoFolder() {
  final folder = Directory.systemTemp.createTempSync('catalog-photos-');
  addTearDown(() {
    if (folder.existsSync()) folder.deleteSync(recursive: true);
  });
  return folder;
}

/// Stores in [folder], as the photo store would, the photo of each item of
/// [catalogJson] (a catalogue document) that lists one; gives their names.
/// Synchronous, so it runs in a widget test's fake time.
Set<String> seedHungryHousePhotos(
  Directory folder,
  Map<String, Object?> catalogJson,
) {
  final names = <String>{};
  final items = catalogJson['items']! as List<Object?>;
  for (final item in items.cast<Map<String, Object?>>()) {
    final url = item['image_url'] as String?;
    if (url == null) continue;
    final bytes = photoBytes(item['code']! as String);
    // The URL names the bytes: the fixture and the seeds agree.
    final stem = url.split('/').last.split('.').first;
    expect(sha256.convert(bytes).toString(), stem, reason: url);
    final name = CatalogPhotoStore.fileNameOf(url);
    File('${folder.path}/$name').writeAsBytesSync(bytes);
    names.add(name);
  }
  return names;
}

/// Loads every photo on [shelf] into the image cache for real, as
/// `ItemPhoto` asks for it at [size] by [height] ([size] unless given;
/// logical pixels, on the test's 1.0 device pixel ratio). A file image loads
/// only outside the test's fake time, and one first asked for inside it never
/// completes: so this runs before what shows them is pumped, which then finds
/// each in the cache.
Future<void> precachePhotos(
  WidgetTester tester,
  PhotoShelf shelf, {
  double size = 64,
  double? height,
}) async {
  final directory = shelf.directory;
  if (directory == null) return;
  await tester.runAsync(() async {
    for (final name in shelf.names) {
      await _load(
        CoverFileImage(
          File('${directory.path}/$name'),
          width: size.round(),
          height: (height ?? size).round(),
        ),
      );
    }
  });
}

/// Resolves [provider] and waits for its first frame or its error.
Future<void> _load(ImageProvider provider) {
  final done = Completer<void>();
  final stream = provider.resolve(ImageConfiguration.empty);
  late final ImageStreamListener listener;
  void finish() {
    stream.removeListener(listener);
    if (!done.isCompleted) done.complete();
  }

  listener = ImageStreamListener(
    (image, synchronous) => finish(),
    onError: (error, stack) => finish(),
  );
  stream.addListener(listener);
  return done.future;
}

/// A [CatalogPhotos] with a set shelf that never fills: a fill asked for
/// calls `onFill`, and throws when `fillThrows`.
class FixedCatalogPhotos extends CatalogPhotos {
  new({
    this._shelf = const PhotoShelf.empty(),
    this._onFill,
    this._fillThrows = false,
  });

  final PhotoShelf _shelf;
  final void Function()? _onFill;
  final bool _fillThrows;

  @override
  Future<PhotoShelf> build() async => _shelf;

  @override
  Future<void> fillSoon() {
    _onFill?.call();
    if (_fillThrows) throw StateError('fill failed');
    return Future.value();
  }

  /// Sets the shelf, as a landing download would.
  void show(PhotoShelf shelf) => state = AsyncData(shelf);
}
