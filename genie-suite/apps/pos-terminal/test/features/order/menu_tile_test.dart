import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/l10n/gen/app_localizations.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/order/ui/menu_tile.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';

final Map<String, Object?> _menu = hungryHouseCatalogJson();

api.CatalogItemResource _item({String? name}) =>
    api.CatalogItemResource.fromJson({
      ...itemJsonByCode(_menu, 'BUR-001'),
      'name': ?name,
      'image_url': null,
    });

const _longName =
    'Triple stacked wagyu beef burger with caramelised onions, smoked '
    'cheddar, pickles, jalapenos and our house special barbecue sauce';

void main() {
  Future<void> pump(
    WidgetTester tester,
    MenuTile tile, {
    double width = 320,
    double? rowHeight,
  }) async {
    tester.view
      ..physicalSize = const Size(1280, 800)
      ..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      ProviderScope(
        child: MaterialApp(
          theme: buildPosTheme(),
          localizationsDelegates: AppLocalizations.localizationsDelegates,
          supportedLocales: AppLocalizations.supportedLocales,
          home: Align(
            alignment: Alignment.topLeft,
            child: SizedBox(
              width: width,
              height: rowHeight,
              child: Row(
                crossAxisAlignment: rowHeight == null
                    ? CrossAxisAlignment.start
                    : CrossAxisAlignment.stretch,
                children: [Expanded(child: tile)],
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pump();
  }

  MenuTile tile({
    String? name,
    ItemAvailability availability = const Available(),
    int count = 0,
    VoidCallback? onTap,
  }) => MenuTile(
    item: _item(name: name),
    colour: const Color(0xFFE11D48),
    availability: availability,
    count: count,
    onTap: onTap ?? () {},
  );

  testWidgets('a three-line name is cut at two lines with an ellipsis, '
      'without overflow', (tester) async {
    await pump(tester, tile(name: _longName));
    expect(tester.takeException(), isNull);
    final name = tester.widget<Text>(find.text(_longName));
    expect(name.maxLines, 2);
    expect(name.overflow, TextOverflow.ellipsis);
    final box = tester.renderObject<RenderBox>(find.text(_longName));
    final tileBox = tester.renderObject<RenderBox>(find.byType(MenuTile));
    expect(box.size.height, lessThanOrEqualTo(2 * 18 * 1.25 + 1.5));
    expect(tileBox.size.height, greaterThanOrEqualTo(92));
    final tileTop = tester.getTopLeft(find.byType(MenuTile)).dy;
    expect(
      tester.getBottomLeft(find.byType(MenuTile)).dy - tileTop,
      tileBox.size.height,
    );
  });

  testWidgets('a sold-out tile in a taller row fills it, centres its '
      'content and does not overflow', (tester) async {
    await pump(
      tester,
      tile(availability: const SoldOut(), count: 2),
      rowHeight: 160,
    );
    expect(tester.takeException(), isNull);
    expect(tester.getSize(find.byType(MenuTile)).height, 160);
    final reason = find.text('Sold out');
    expect(reason, findsOneWidget);
    final tileRect = tester.getRect(find.byType(MenuTile));
    final photoRect = tester.getRect(find.byType(ItemPhoto));
    expect(photoRect.center.dy, closeTo(tileRect.center.dy, 1));
    final badge = tester.getRect(find.text('2'));
    expect(badge.center.dy, closeTo(tileRect.center.dy, 1));
    final reasonRect = tester.getRect(reason);
    expect(reasonRect.top, greaterThan(tileRect.top));
    expect(reasonRect.bottom, lessThan(tileRect.bottom));
  });

  testWidgets('a count shows its badge, and none shows no badge', (
    tester,
  ) async {
    await pump(tester, tile(count: 3));
    expect(find.text('3'), findsOneWidget);
    await pump(tester, tile());
    expect(find.text('0'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('tapping calls back, a sold-out tile too', (tester) async {
    var taps = 0;
    await pump(tester, tile(onTap: () => taps++));
    await tester.tap(find.byType(MenuTile));
    expect(taps, 1);
    await pump(
      tester,
      tile(availability: const SoldOut(), onTap: () => taps++),
    );
    await tester.tap(find.byType(MenuTile));
    expect(taps, 2);
  });
}
