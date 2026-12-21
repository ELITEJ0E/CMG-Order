import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/theme/pos_colors.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';

/// Shows a menu card ([PosMenuCard]) by the widget whose [context] is
/// given (a chip, the ticket's ⋯): under it with the right edges lined up
/// when it sits in the right half of the screen, else to its right with the
/// bottoms lined up. Over a scrim, closed by a tap outside.
///
/// With [within] it is a popover of that part of the screen (Checkout's
/// console): always under its widget, from its left edge, kept inside
/// [within], and with no scrim.
Future<T?> showAnchoredMenu<T>(
  BuildContext context, {
  required WidgetBuilder builder,
  Rect? within,
}) {
  final box = context.findRenderObject()! as RenderBox;
  final anchor = box.localToGlobal(Offset.zero) & box.size;
  return showPosDialog<T>(
    context: context,
    scrim: within == null,
    builder: (menuContext) => CustomSingleChildLayout(
      delegate: _BesideAnchor(anchor, within: within),
      child: builder(menuContext),
    ),
  );
}

/// Places the menu under [anchor] when it sits in the right half of the
/// screen (the top bar's chip, the ticket's ⋯), else to its right (the side
/// rail's), kept 16 from the screen's edges. With [within], under it from its
/// left edge, kept 16 from [within]'s.
class _BesideAnchor extends SingleChildLayoutDelegate {
  const new(this.anchor, {this.within});

  static const gap = 8.0;
  static const edge = 16.0;

  final Rect anchor;
  final Rect? within;

  @override
  BoxConstraints getConstraintsForChild(BoxConstraints constraints) =>
      BoxConstraints.loose(within?.size ?? constraints.biggest)
          .deflate(const EdgeInsets.all(edge));

  @override
  Offset getPositionForChild(Size size, Size childSize) {
    final bounds = (within ?? Offset.zero & size).deflate(edge);
    final Offset wanted;
    if (within != null) {
      wanted = Offset(anchor.left, anchor.bottom + gap);
    } else if (anchor.center.dx > size.width / 2) {
      wanted = Offset(anchor.right - childSize.width, anchor.bottom + gap);
    } else {
      wanted = Offset(anchor.right + gap, anchor.bottom - childSize.height);
    }
    return Offset(
      wanted.dx.clamp(bounds.left, bounds.right - childSize.width),
      wanted.dy.clamp(bounds.top, bounds.bottom - childSize.height),
    );
  }

  @override
  bool shouldRelayout(_BesideAnchor oldDelegate) =>
      oldDelegate.anchor != anchor || oldDelegate.within != within;
}

/// A menu's card: 440 wide, a title, a line under it, and its rows 8
/// apart.
class PosMenuCard extends StatelessWidget {
  const new({
    required this.title,
    required this.rows,
    super.key,
    this.subtitle,
  });

  final String title;
  final String? subtitle;
  final List<Widget> rows;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      width: PosDialogWidth.narrow.width,
      padding: EdgeInsets.all(tokens.space.x6),
      decoration: BoxDecoration(
        color: c.surface,
        borderRadius: BorderRadius.circular(tokens.radii.dialog),
        boxShadow: tokens.shadows.modal,
      ),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            header: true,
            child: Text(title, style: tokens.text.lg.copyWith(color: c.ink)),
          ),
          if (subtitle case final subtitle?) ...[
            SizedBox(height: tokens.space.x1),
            Text(
              subtitle,
              style: tokens.text.sm.copyWith(color: c.inkSubtle, height: 1.5),
            ),
          ],
          SizedBox(height: tokens.space.x4),
          Flexible(
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (i, row) in rows.indexed) ...[
                    if (i > 0) SizedBox(height: tokens.space.x2),
                    row,
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// A row of a menu card: an icon, a label, and on the right a [note] (why a
/// disabled row is) or a check when [selected].
///
/// The staff menu's rows are 56 tall with a strong border (g15); the order
/// screen's are [dense]: 48 tall with a light one (c11, c12). A [danger]
/// row is crimson on a crimson wash.
class PosMenuRow extends StatelessWidget {
  const new({
    required this.label,
    super.key,
    this.icon,
    this.onTap,
    this.note,
    this.danger = false,
    this.selected = false,
    this.dense = false,
  });

  /// None leaves the label at the row's start (the category list).
  final IconData? icon;
  final String label;

  /// Null disables the row.
  final VoidCallback? onTap;
  final String? note;
  final bool danger;
  final bool selected;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final enabled = onTap != null;
    // `.k08-mrow.on`: the label in the deep indigo, heavier; the icons in
    // indigo.
    final ink = danger
        ? c.dangerInk
        : selected
        ? c.accentInk
        : c.ink;
    final iconColour = danger
        ? c.dangerInk
        : selected
        ? c.accent
        : dense
        ? c.ink
        : c.inkSubtle;
    return Semantics(
      button: true,
      enabled: enabled,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Opacity(
          opacity: enabled ? 1 : 0.5,
          child: Container(
            height: dense ? 48 : 56,
            padding: EdgeInsets.symmetric(horizontal: tokens.space.x4),
            decoration: BoxDecoration(
              color: danger ? PosColors.crimsonWash : c.surface,
              borderRadius: BorderRadius.circular(
                dense ? 12 : tokens.radii.card,
              ),
              // `.k-menu-row`: a 1px #DCE2EE border.
              border: Border.all(
                color: danger
                    ? PosColors.crimsonLine
                    : dense
                    ? const Color(0xFFDCE2EE)
                    : c.lineStrong,
                width: dense ? 1 : 1.5,
              ),
            ),
            child: Row(
              children: [
                if (icon != null) ...[
                  Icon(icon, size: tokens.sizes.icon, color: iconColour),
                  SizedBox(width: tokens.space.x3),
                ],
                Expanded(
                  child: Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.md.copyWith(
                      color: ink,
                      fontWeight: selected ? FontWeight.w800 : FontWeight.w700,
                    ),
                  ),
                ),
                if (note != null)
                  Text(
                    note!,
                    style: tokens.text.xs.copyWith(color: c.inkSubtle),
                  ),
                if (selected)
                  Icon(
                    LucideIcons.check,
                    size: tokens.sizes.icon,
                    color: c.accent,
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
