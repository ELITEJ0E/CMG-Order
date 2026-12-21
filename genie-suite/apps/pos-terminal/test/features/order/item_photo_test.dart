import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photo_store.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/order/ui/menu_tile.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/photos.dart';

final Map<String, Object?> _menu = hungryHouseCatalogJson();

/// Hungry House's item [code], without its photo when [photo] is false.
api.CatalogItemResource _item(String code, {bool photo = true}) =>
    api.CatalogItemResource.fromJson({
      ...itemJsonByCode(_menu, code),
      if (!photo) 'image_url': null,
    });

void main() {
  late Directory folder;
  late FixedCatalogPhotos photos;

  setUp(() => folder = photoFolder());

  /// The shelf with the photos of [codes] stored.
  PhotoShelf shelfWith(List<String> codes) {
    final names = <String>{};
    for (final code in codes) {
      final url = _item(code).imageUrl!;
      final name = CatalogPhotoStore.fileNameOf(url);
      File('${folder.path}/$name').writeAsBytesSync(photoBytes(code));
      names.add(name);
    }
    return PhotoShelf(directory: folder, names: names);
  }

  Future<void> pumpPhotos(
    WidgetTester tester,
    List<api.CatalogItemResource> items, {
    PhotoShelf shelf = const PhotoShelf.empty(),
  }) async {
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    photos = FixedCatalogPhotos(shelf: shelf);
    await precachePhotos(tester, shelf);
    await tester.pumpWidget(
      ProviderScope(
        overrides: [catalogPhotosProvider.overrideWith(() => photos)],
        child: Directionality(
          textDirection: TextDirection.ltr,
          child: Row(
            children: [
              for (final item in items)
                ItemPhoto(key: ValueKey(item.code), item: item, size: 64),
            ],
          ),
        ),
      ),
    );
    await tester.pump();
  }

  Finder within(String code, Finder finder) =>
      find.descendant(of: find.byKey(ValueKey(code)), matching: finder);

  IconData? iconOf(WidgetTester tester, String code) {
    final icons = within(code, find.byType(Icon));
    if (icons.evaluate().isEmpty) return null;
    return tester.widget<Icon>(icons).icon;
  }

  testWidgets('a stored photo shows, cover-fitted in the 64 slot, with no '
      'icon', (tester) async {
    await pumpPhotos(tester, [_item('BUR-001')], shelf: shelfWith(['BUR-001']));

    final image = tester.widget<Image>(within('BUR-001', find.byType(Image)));
    expect(image.fit, BoxFit.cover);
    expect(image.width, 64);
    expect(iconOf(tester, 'BUR-001'), isNull);
    expect(
      tester.getSize(find.byKey(const ValueKey('BUR-001'))),
      const Size(64, 64),
    );
  });

  testWidgets('with no photo, or one not stored yet, the icon of its kind '
      'shows', (tester) async {
    await pumpPhotos(tester, [
      _item('COM-001', photo: false),
      _item('ADD-001'),
      _item('BUR-001'),
    ]);

    expect(iconOf(tester, 'COM-001'), LucideIcons.shoppingBag);
    expect(iconOf(tester, 'ADD-001'), LucideIcons.plus);
    expect(iconOf(tester, 'BUR-001'), LucideIcons.soup);
    expect(find.byType(Image), findsNothing);
  });

  testWidgets('a file that will not decode shows the icon', (tester) async {
    final url = _item('BUR-001').imageUrl!;
    final name = CatalogPhotoStore.fileNameOf(url);
    File('${folder.path}/$name').writeAsStringSync('not a photo');
    await pumpPhotos(tester, [
      _item('BUR-001'),
    ], shelf: PhotoShelf(directory: folder, names: {name}));
    await tester.runAsync(
      () => Future<void>.delayed(const Duration(milliseconds: 100)),
    );
    await tester.pump();

    expect(tester.takeException(), isNull);
    expect(iconOf(tester, 'BUR-001'), LucideIcons.soup);
  });

  testWidgets('a photo landing swaps its icon and rebuilds no other tile', (
    tester,
  ) async {
    await pumpPhotos(tester, [_item('BUR-001'), _item('BUR-002')]);
    final rebuilt = <String>[];
    debugOnRebuildDirtyWidget = (element, builtOnce) {
      if (element.widget case ItemPhoto(:final item)) rebuilt.add(item.code);
    };
    addTearDown(() => debugOnRebuildDirtyWidget = null);

    final landed = shelfWith(['BUR-001']);
    await precachePhotos(tester, landed);
    photos.show(landed);
    await tester.pump();

    expect(rebuilt, ['BUR-001']);
    expect(iconOf(tester, 'BUR-001'), isNull);
    expect(iconOf(tester, 'BUR-002'), LucideIcons.soup);
  });
}
