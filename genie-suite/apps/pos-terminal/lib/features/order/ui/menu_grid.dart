import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/order/ui/menu_tile.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// The middle of the Order screen: the heading (the category, or "Search
/// results" with its count), Search with the 86 pencil beside it, and the
/// tiles two across. A search that finds nothing is c08.
class MenuGrid extends StatelessWidget {
  const new({
    required this.menu,
    required this.ticket,
    required this.categoryId,
    required this.search,
    required this.now,
    required this.onTapItem,
    required this.onClearSearch,
    required this.onMarkUnavailable,
    super.key,
    this.top,
  });

  final Menu menu;
  final Ticket ticket;

  /// The selected category; ignored while [search] has text.
  final String? categoryId;
  final TextEditingController search;

  /// The time the tiles' dayparts are read at.
  final DateTime now;
  final ValueChanged<api.CatalogItemResource> onTapItem;
  final VoidCallback onClearSearch;
  final VoidCallback onMarkUnavailable;

  /// Above the heading: the side-rail layout's category strip (j01).
  final Widget? top;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final query = search.text.trim();
    final searching = query.isNotEmpty;
    final items = searching
        ? menu.search(query)
        : categoryId == null
        ? const <api.CatalogItemResource>[]
        : menu.itemsIn(categoryId!);
    final heading = searching
        ? l10n.orderSearchResults
        : menu.category(categoryId ?? '')?.name ?? '';

    final header = SizedBox(
      height: 40,
      child: Row(
        children: [
          Expanded(
            child: Row(
              children: [
                Flexible(
                  child: Semantics(
                    header: true,
                    child: Text(
                      heading,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: tokens.text.lg.heavy.copyWith(color: c.ink),
                    ),
                  ),
                ),
                if (searching) ...[
                  SizedBox(width: tokens.space.x3),
                  _FoundChip(label: l10n.orderFound(items.length)),
                ],
              ],
            ),
          ),
          SizedBox(width: tokens.space.x3),
          // The prototype's field is as wide as its content: 236 empty,
          // 223 with text and the clear button (3 of each is the ring's).
          SizedBox(
            width: searching ? 229 : 242,
            child: PosTextField(
              controller: search,
              pill: true,
              highlighted: searching,
              icon: LucideIcons.search,
              hint: l10n.orderSearchMenu,
              semanticLabel: l10n.orderSearchMenu,
              textInputAction: TextInputAction.search,
              trailing: searching ? _ClearButton(onTap: onClearSearch) : null,
            ),
          ),
          SizedBox(width: tokens.space.x3),
          _RoundButton(
            icon: LucideIcons.pencil,
            label: l10n.availabilityTitle,
            onTap: onMarkUnavailable,
          ),
        ],
      ),
    );

    final Widget body;
    if (searching && items.isEmpty) {
      body = _NoMatch(query: query, onClear: onClearSearch);
    } else {
      final rows = <Widget>[];
      for (var i = 0; i < items.length; i += 2) {
        rows.add(
          Padding(
            padding: EdgeInsets.only(bottom: tokens.space.x3),
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Expanded(child: _tile(items[i])),
                  SizedBox(width: tokens.space.x3),
                  Expanded(
                    child: i + 1 < items.length
                        ? _tile(items[i + 1])
                        : const SizedBox.shrink(),
                  ),
                ],
              ),
            ),
          ),
        );
      }
      body = ScrollFade(
        child: ListView(padding: EdgeInsets.zero, children: rows),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (top != null) ...[top!, SizedBox(height: tokens.space.x3)],
        header,
        SizedBox(height: tokens.space.x3),
        Expanded(child: body),
      ],
    );
  }

  Widget _tile(api.CatalogItemResource item) {
    final category = menu.category(item.categoryId);
    return MenuTile(
      key: ValueKey('tile-${item.id}'),
      item: item,
      colour: category == null
          ? categoryPalette.last
          : categoryColour(category),
      availability: menu.availability(item, now),
      count: ticket.unsentQuantityOf(item.id),
      onTap: () => onTapItem(item),
    );
  }
}

class _FoundChip extends StatelessWidget {
  const new({required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      // `.k-srch-banner`: padded 4 12, 28 tall, 14 bold.
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4.25),
      decoration: BoxDecoration(
        color: c.accentSoft,
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: const Color(0xFFC7CBF8)),
      ),
      child: Text(
        label,
        style: tokens.text.xs.bold.tabular.copyWith(
          color: c.accentInk,
          height: 1.25,
        ),
      ),
    );
  }
}

class _ClearButton extends StatelessWidget {
  const new({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      label: context.l10n.orderSearchClear,
      child: GestureDetector(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.only(right: 10),
          child: Container(
            width: 28,
            height: 28,
            decoration: BoxDecoration(color: c.accent, shape: BoxShape.circle),
            child: Icon(LucideIcons.x, size: 16, color: c.surface),
          ),
        ),
      ),
    );
  }
}

/// A 40px round button on a tonal circle (the 86 pencil, the ticket's ⋯).
class _RoundButton extends StatelessWidget {
  const new({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      label: label,
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: c.surfaceTonal,
            shape: BoxShape.circle,
          ),
          child: Icon(icon, size: tokens.sizes.icon, color: c.ink),
        ),
      ),
    );
  }
}

class _NoMatch extends StatelessWidget {
  const new({required this.query, required this.onClear});

  final String query;
  final VoidCallback onClear;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    // `.k-emp`: 8 between each part, the text on the page's 1.45 line. R's
    // block sits 2.5 px above the centre of the area left under the header.
    return Center(
      child: Padding(
        padding: const EdgeInsets.only(bottom: 5),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: tokens.space.x2,
          children: [
            Container(
              width: 48,
              height: 48,
              decoration: BoxDecoration(
                color: c.surfaceTonal,
                shape: BoxShape.circle,
              ),
              child: Icon(LucideIcons.search, size: 24, color: c.inkSubtle),
            ),
            Text(
              l10n.orderNoMatchTitle(query),
              textAlign: TextAlign.center,
              style: tokens.text.md.heavy.copyWith(
                color: c.ink,
                height: 1.45,
                leadingDistribution: TextLeadingDistribution.even,
              ),
            ),
            Text(
              l10n.orderNoMatchBody,
              textAlign: TextAlign.center,
              style: tokens.text.sm.copyWith(
                color: c.inkSubtle,
                fontWeight: FontWeight.w600,
                height: 1.45,
                leadingDistribution: TextLeadingDistribution.even,
              ),
            ),
            // A button fills its width; this one is as wide as its label.
            IntrinsicWidth(
              child: PosButton(
                label: l10n.orderSearchClear,
                size: PosButtonSize.sm,
                variant: PosButtonVariant.tonal,
                onPressed: onClear,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The menu when the catalogue hasn't come yet (`t5_no_menu`).
class NoMenu extends StatelessWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Center(
      child: Padding(
        padding: EdgeInsets.all(tokens.space.x6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 76,
              height: 76,
              decoration: BoxDecoration(
                color: c.surface,
                shape: BoxShape.circle,
              ),
              child: Icon(LucideIcons.bookOpen, size: 32, color: c.inkMuted),
            ),
            SizedBox(height: tokens.space.x4),
            ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 360),
              child: Text(
                context.l10n.orderNoMenu,
                textAlign: TextAlign.center,
                style: tokens.text.sm.copyWith(color: c.inkMuted),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
