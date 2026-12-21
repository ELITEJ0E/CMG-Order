import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';

/// The edge of a filter pill and of its menu.
const pillEdge = Color(0xFFD5DCEB);

/// A pill's menu (`.o08-menu`): under the [pill], its right edge on the
/// pill's (its left with [alignStart]), at least as wide; padding 8, its
/// options 4 apart, radius 14, white with a 1px `#D5DCEB` edge and a soft
/// shadow. Each option 40 tall, padding 0 12, radius 8, 16/700 ink; the
/// chosen one accent-soft / accent-ink. It scrolls when the screen is too short for its options.
/// Null when it is closed without a choice.
Future<T?> showPillMenu<T>(
  BuildContext pill, {
  required List<T> options,
  required T chosen,
  required String Function(T option) word,
  bool alignStart = false,
}) {
  final box = pill.findRenderObject()! as RenderBox;
  final anchor = box.localToGlobal(Offset.zero) & box.size;
  return showPosDialog<T>(
    context: pill,
    builder: (menu) {
      final tokens = PosTokens.of(menu);
      final c = tokens.colors;
      return CustomSingleChildLayout(
        delegate: _UnderPill(anchor, alignStart: alignStart),
        child: ConstrainedBox(
          constraints: BoxConstraints(minWidth: anchor.width),
          child: IntrinsicWidth(
            child: Container(
              padding: EdgeInsets.all(tokens.space.x2),
              decoration: BoxDecoration(
                color: c.surface,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: pillEdge),
                boxShadow: const [
                  BoxShadow(
                    color: Color(0x290F172A),
                    offset: Offset(0, 12),
                    blurRadius: 32,
                  ),
                ],
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: tokens.space.x1,
                  children: [
                    for (final option in options)
                      Semantics(
                        button: true,
                        selected: option == chosen,
                        child: GestureDetector(
                          behavior: HitTestBehavior.opaque,
                          onTap: () => Navigator.of(menu).pop(option),
                          child: Container(
                            height: 40,
                            padding: EdgeInsets.symmetric(
                              horizontal: tokens.space.x3,
                            ),
                            alignment: Alignment.centerLeft,
                            decoration: BoxDecoration(
                              color: option == chosen ? c.accentSoft : null,
                              borderRadius: BorderRadius.circular(8),
                            ),
                            child: Text(
                              word(option),
                              maxLines: 1,
                              softWrap: false,
                              style: tokens.text.sm.bold
                                  .lineHeight(1)
                                  .copyWith(
                                    color: option == chosen
                                        ? c.accentInk
                                        : c.ink,
                                  ),
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
    },
  );
}

/// Places a pill's menu 4 under it, right (or left) edges lined up, kept
/// 16 from the screen's edges.
class _UnderPill extends SingleChildLayoutDelegate {
  const new(this.anchor, {required this.alignStart});

  static const gap = 4.0;
  static const edge = 16.0;

  final Rect anchor;
  final bool alignStart;

  @override
  BoxConstraints getConstraintsForChild(BoxConstraints constraints) =>
      BoxConstraints.loose(constraints.biggest)
          .deflate(const EdgeInsets.all(edge));

  @override
  Offset getPositionForChild(Size size, Size childSize) => Offset(
    (alignStart ? anchor.left : anchor.right - childSize.width).clamp(
      edge,
      size.width - edge - childSize.width,
    ),
    (anchor.bottom + gap).clamp(edge, size.height - edge - childSize.height),
  );

  @override
  bool shouldRelayout(_UnderPill oldDelegate) =>
      oldDelegate.anchor != anchor || oldDelegate.alignStart != alignStart;
}
