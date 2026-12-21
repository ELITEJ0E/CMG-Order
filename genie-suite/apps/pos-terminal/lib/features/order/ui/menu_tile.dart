import 'dart:io';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/cover_file_image.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photos.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// A menu tile (c01, c09): the category's colour bar on the left edge, the
/// photo slot, the name and price, and on the right the item's unsent count
/// on the ticket. An item that can't be sold now is greyed, with its reason
/// ("Sold out", "Breakfast, 7–11 am") between the name and the price.
class MenuTile extends StatelessWidget {
  const new({
    required this.item,
    required this.colour,
    required this.availability,
    required this.count,
    required this.onTap,
    super.key,
  });

  final api.CatalogItemResource item;
  final Color colour;
  final ItemAvailability availability;

  /// This item's unsent quantity on the ticket; 0 shows no badge.
  final int count;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final reason = switch (availability) {
      Available() => null,
      SoldOut() => l10n.orderSoldOut,
      OutsideDaypart(:final name, :final starts, :final ends) =>
        l10n.orderDaypart(
          name,
          formatHours(starts, ends, Localizations.localeOf(context)),
        ),
    };
    final dimmed = reason != null;

    // `.k-stile` (k-r5): content-sized, at least 92 tall; the name 18 bold
    // on 1.25, the reason 16 semibold on 1.4 and the price 18 heavy on 1.45
    // (measured off R: 92 / 103 / 125 tall). A tile that can't be sold is
    // the whole tile at half opacity.
    final content = Row(
      children: [
        ItemPhoto(item: item, size: 64),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                item.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.md.bold.copyWith(color: c.ink, height: 1.25),
              ),
              if (reason != null)
                Text(
                  reason,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.sm.copyWith(
                    color: c.inkSubtle,
                    fontWeight: FontWeight.w600,
                    height: 1.4,
                  ),
                ),
              const SizedBox(height: 2),
              Padding(
                padding: const EdgeInsets.only(bottom: 2),
                child: Text(
                  formatRinggit(Money.sen(item.price)),
                  style: tokens.text.md.heavy.tabular.copyWith(
                    color: c.inkMuted,
                    height: 1.45,
                  ),
                ),
              ),
            ],
          ),
        ),
        if (count > 0) ...[
          const SizedBox(width: 12),
          _CountBadge(count: count),
        ],
      ],
    );

    return Semantics(
      button: true,
      enabled: !dimmed,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: dimmed ? 0.5 : 1,
          child: Container(
            constraints: const BoxConstraints(minHeight: 92),
            decoration: BoxDecoration(
              color: c.surface,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: _tileLine, width: _border),
            ),
            child: Stack(
              fit: StackFit.passthrough,
              children: [
                // Container insets its child by the border, as CSS's
                // padding box: the bar sits on the border's inner edge.
                Positioned(
                  left: 0,
                  top: 14,
                  bottom: 14,
                  child: Container(
                    width: 4,
                    decoration: BoxDecoration(
                      color: colour,
                      borderRadius: const BorderRadius.horizontal(
                        right: Radius.circular(3),
                      ),
                    ),
                  ),
                ),
                Padding(
                  padding: const EdgeInsets.fromLTRB(14, 12, 12, 12),
                  child: content,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

const _tileLine = Color(0xFFC8D0E0);
const _border = 1.5;

/// The item's photo (`.k-sph`: cover-fitted on a soft tile), once the photo
/// store has it ([catalogPhotosProvider]). Until then, or when the item has
/// none or its file will not decode, an icon on the same tile stands in
/// (`.k-sph.none`): a bag for a combo, a plus for an add-on with no options,
/// a bowl for the rest. The photo replaces the icon with no fade, so the
/// menu never flickers.
class ItemPhoto extends ConsumerWidget {
  const new({
    required this.item,
    required double size,
    super.key,
    double? height,
    this.radius = 10,
    this.placeholder,
  }) : width = size,
       height = height ?? size;

  final api.CatalogItemResource item;

  /// The box's size: square, unless given another height.
  final double width;
  final double height;
  final double radius;

  /// Drawn when there is no photo; the item's icon on the photo's tile
  /// unless given. It should be the box's size.
  final Widget? placeholder;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final path = ref.watch(
      catalogPhotosProvider.select(
        (shelf) => shelf.value?.pathFor(item.imageUrl),
      ),
    );
    final icon =
        placeholder ?? _IconSlot(item: item, size: width, radius: radius);
    if (path == null) return ExcludeSemantics(child: icon);
    final ratio = MediaQuery.devicePixelRatioOf(context);
    return ExcludeSemantics(
      child: ClipRRect(
        borderRadius: BorderRadius.circular(radius),
        child: ColoredBox(
          color: _photoSlot,
          child: Image(
            image: CoverFileImage(
              File(path),
              width: (width * ratio).round(),
              height: (height * ratio).round(),
            ),
            width: width,
            height: height,
            fit: BoxFit.cover,
            gaplessPlayback: true,
            frameBuilder: (context, child, frame, synchronous) =>
                frame == null && !synchronous ? icon : child,
            errorBuilder: (context, error, stack) => icon,
          ),
        ),
      ),
    );
  }
}

const _photoSlot = Color(0xFFE2E6F0);

/// `.k-sph.none`: the item's icon on the photo's tile.
class _IconSlot extends StatelessWidget {
  const new({required this.item, required this.size, required this.radius});

  final api.CatalogItemResource item;
  final double size;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final icon = (item.comboContents ?? const []).isNotEmpty
        ? LucideIcons.shoppingBag
        : item.modifierGroups.isEmpty
        ? LucideIcons.plus
        : LucideIcons.soup;
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: _photoSlot,
        borderRadius: BorderRadius.circular(radius),
      ),
      child: Icon(icon, size: size * 0.42, color: const Color(0xFF8A94A8)),
    );
  }
}

class _CountBadge extends StatelessWidget {
  const new({required this.count});

  final int count;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      constraints: const BoxConstraints(minWidth: 28),
      height: 28,
      padding: const EdgeInsets.symmetric(horizontal: 6),
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: c.accent,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Text(
        '$count',
        style: tokens.text.sm.bold.tabular.copyWith(
          color: c.surface,
          height: 1,
        ),
      ),
    );
  }
}
