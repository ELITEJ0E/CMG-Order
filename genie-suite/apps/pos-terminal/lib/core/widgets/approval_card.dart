import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// Pieces the manager approval, change-PIN and keypad cards share (`.k62m`).
abstract final class ApprovalColors {
  /// The right panel's tint and its edge.
  static const panel = Color(0xFFF6F8FC);
  static const panelEdge = Color(0xFFE2E7F2);

  /// A choice's border, and the line between list rows.
  static const choiceLine = Color(0xFFD5DCEB);
  static const rowLine = Color(0xFFF1F4F9);
  static const footerLine = Color(0xFFEAEEF5);
}

/// The card the approval and change-PIN dialogs sit on: 20 round, no
/// padding of its own, at most [width] wide.
class ApprovalCard extends StatelessWidget {
  const new({required this.width, required this.child, super.key});

  final double width;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Padding(
      padding: EdgeInsets.all(tokens.space.x6),
      child: Center(
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: width),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: tokens.colors.surface,
              borderRadius: BorderRadius.circular(tokens.radii.sheet),
              boxShadow: tokens.shadows.modal,
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(tokens.radii.sheet),
              child: child,
            ),
          ),
        ),
      ),
    );
  }
}

/// The footer row of an approval card: a hint on the left, then buttons.
class ApprovalFooter extends StatelessWidget {
  const new({required this.actions, super.key, this.hint, this.gap});

  final Widget? hint;
  final List<Widget> actions;

  /// Between the buttons: 12 by default; 16 on the keypad card.
  final double? gap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    // `.k62-foot`: padded 16 24 around 48 buttons. The primary's keycap lip
    // is laid out under it, so it takes 4 of the bottom 16, and the row
    // lines the buttons up by their tops (CSS centres the 48 faces).
    return Container(
      padding: EdgeInsets.fromLTRB(
        tokens.space.x6,
        tokens.space.x4,
        tokens.space.x6,
        tokens.space.x4 - 4,
      ),
      decoration: const BoxDecoration(
        border: Border(top: BorderSide(color: ApprovalColors.footerLine)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Container(
              height: tokens.sizes.buttonMd,
              alignment: AlignmentDirectional.centerStart,
              child: DefaultTextStyle.merge(
                style: tokens.text.xs.bold.copyWith(
                  color: tokens.colors.inkSubtle,
                ),
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                child: hint ?? const SizedBox.shrink(),
              ),
            ),
          ),
          for (final action in actions) ...[
            SizedBox(width: gap ?? tokens.space.x3),
            action,
          ],
        ],
      ),
    );
  }
}
