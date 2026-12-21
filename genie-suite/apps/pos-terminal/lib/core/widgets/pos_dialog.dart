import 'dart:math' as math;

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';

/// A dialog's fixed width, by its job (the prototype's `DLGW4`).
enum PosDialogWidth {
  /// Confirmations and one-field dialogs: cancel an order, email a receipt.
  narrow(440),

  /// Forms and lists: clock in or out, the tax invoice, a history detail.
  regular(560),

  /// Two-column dialogs: add float, cash pickup.
  wide(680),

  /// Fields on the left, a keypad on the right: change my PIN, find member
  /// (the approval card's layout at 760).
  keypad(760),

  /// Manager approval: reasons on the left, the PIN pad on the right.
  approval(848);

  new(this.width);

  final double width;
}

/// Shows a dialog over a scrim. The dialog lifts above the soft keyboard (see
/// [PosDialog]); tapping the scrim closes it unless [dismissible] is false (a
/// dialog that commits something and must be answered). Without a [scrim] the
/// page under it stays as bright (a popover).
Future<T?> showPosDialog<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool dismissible = true,
  bool scrim = true,
}) {
  final tokens = PosTokens.of(context);
  return showGeneralDialog<T>(
    context: context,
    barrierDismissible: dismissible,
    barrierLabel: context.l10n.dialogClose,
    barrierColor: scrim ? tokens.colors.scrim : const Color(0x00000000),
    transitionDuration: tokens.motion.enter,
    pageBuilder: (context, _, _) => builder(context),
    transitionBuilder: (context, animation, _, child) {
      final curved = CurvedAnimation(
        parent: animation,
        curve: tokens.motion.enterCurve,
      );
      return FadeTransition(
        opacity: curved,
        child: SlideTransition(
          position: Tween(
            begin: const Offset(0, 0.02),
            end: Offset.zero,
          ).animate(curved),
          child: child,
        ),
      );
    },
  );
}

/// The keyboard lift: [child] is laid out in the space the soft keyboard
/// leaves, so a dialog with a text field moves up when the keyboard opens and
/// never sits under it. [margin] is kept clear on every side.
class KeyboardLift extends StatelessWidget {
  const new({required this.child, required this.margin, super.key});

  final Widget child;
  final EdgeInsets margin;

  @override
  Widget build(BuildContext context) {
    final keyboard = MediaQuery.viewInsetsOf(context).bottom;
    return AnimatedPadding(
      duration: const Duration(milliseconds: 120),
      curve: Curves.easeOut,
      padding: margin + EdgeInsets.only(bottom: keyboard),
      child: MediaQuery.removeViewInsets(
        context: context,
        removeBottom: true,
        child: child,
      ),
    );
  }
}

/// The dialog scaffold (`sh()` in the prototype): a title of 28, one line of
/// context, a body that scrolls when it must, and one footer row of actions,
/// right-aligned. A dialog that only shows something has a close × instead
/// of a footer ([showClose]).
class PosDialog extends StatelessWidget {
  const new({
    required this.title,
    super.key,
    this.body,
    this.subtitle,
    this.actions = const [],
    this.footerHint,
    this.width = PosDialogWidth.regular,
    this.showClose = false,
  });

  final String title;
  final String? subtitle;

  /// Null for a question that [title] and [subtitle] say in full: the footer
  /// follows them at once.
  final Widget? body;

  /// The footer's buttons, in reading order: the commit button last.
  final List<Widget> actions;

  /// A fact on the footer's left (e.g. "Sent to MyInvois once a manager
  /// approves"), never a hint that repeats the dialog; or a button that
  /// sits apart from [actions] (an order detail's Reprint). The footer
  /// shows with either.
  final Widget? footerHint;
  final PosDialogWidth width;
  final bool showClose;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;

    final header = Padding(
      padding: EdgeInsets.fromLTRB(
        tokens.space.x6,
        tokens.space.x6,
        tokens.space.x6,
        tokens.space.x2,
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Semantics(
                  header: true,
                  child: Text(
                    title,
                    // `.sheet .sh-h h2`: on 1.25.
                    style: tokens.text.lg.copyWith(
                      color: c.ink,
                      height: 1.25,
                      leadingDistribution: TextLeadingDistribution.even,
                    ),
                  ),
                ),
                if (subtitle != null) ...[
                  SizedBox(height: tokens.space.x1),
                  Text(
                    subtitle!,
                    // `.sheet .sh-h p`: 16 semibold on the page's 1.45.
                    style: tokens.text.sm.copyWith(
                      color: c.inkSubtle,
                      fontWeight: FontWeight.w600,
                      height: 1.45,
                      leadingDistribution: TextLeadingDistribution.even,
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (showClose) ...[
            SizedBox(width: tokens.space.x4),
            const DialogCloseButton(),
          ],
        ],
      ),
    );

    // A keycap's lip hangs into the footer's bottom padding, as CSS's
    // shadow does: the other buttons and the hint centre on its face.
    final lip = actions.any((a) => a is PosButton && a.keycap)
        ? PosButton.keycapTravel
        : 0.0;
    Widget onFace(Widget child) => lip == 0
        ? child
        : Padding(
            padding: EdgeInsets.only(bottom: lip),
            child: child,
          );
    final footer = actions.isEmpty && footerHint == null
        ? null
        : DecoratedBox(
            decoration: BoxDecoration(
              border: Border(top: BorderSide(color: c.lineDialog)),
            ),
            child: Padding(
              padding: EdgeInsets.fromLTRB(
                tokens.space.x6,
                tokens.space.x4,
                tokens.space.x6,
                tokens.space.x6 - lip,
              ),
              child: Row(
                children: [
                  Expanded(
                    child: onFace(
                      DefaultTextStyle.merge(
                        style: tokens.text.sm.copyWith(color: c.inkSubtle),
                        child: footerHint ?? const SizedBox.shrink(),
                      ),
                    ),
                  ),
                  for (final (i, action) in actions.indexed) ...[
                    if (i > 0) SizedBox(width: tokens.space.x2),
                    if (action is PosButton && action.keycap)
                      action
                    else
                      onFace(action),
                  ],
                ],
              ),
            ),
          );

    return KeyboardLift(
      margin: EdgeInsets.all(tokens.space.x6),
      child: Center(
        child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: width.width),
          child: DecoratedBox(
            decoration: BoxDecoration(
              color: c.surface,
              borderRadius: BorderRadius.circular(tokens.radii.dialog),
              boxShadow: tokens.shadows.modal,
            ),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(tokens.radii.dialog),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  header,
                  if (body case final body?)
                    Flexible(
                      child: SingleChildScrollView(
                        padding: EdgeInsets.fromLTRB(
                          tokens.space.x6,
                          tokens.space.x2,
                          tokens.space.x6,
                          footer == null ? tokens.space.x6 : tokens.space.x4,
                        ),
                        child: DefaultTextStyle.merge(
                          style: tokens.text.sm.copyWith(color: c.inkMuted),
                          child: body,
                        ),
                      ),
                    ),
                  ?footer,
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// A dialog's close ×: 40px round, at the top right.
class DialogCloseButton extends StatelessWidget {
  const new({super.key, this.background, this.onPressed});

  /// The circle's fill; the tonal surface when null (`.k-btn.ic-sm`).
  final Color? background;

  /// Closes the dialog; null does as Android's back would.
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Semantics(
      button: true,
      label: context.l10n.dialogClose,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onPressed ?? () => Navigator.of(context).maybePop(),
        child: Container(
          width: tokens.sizes.buttonSm,
          height: tokens.sizes.buttonSm,
          decoration: BoxDecoration(
            color: background ?? tokens.colors.surfaceTonal,
            shape: BoxShape.circle,
          ),
          child: Icon(
            LucideIcons.x,
            size: tokens.sizes.icon,
            color: tokens.colors.inkMuted,
          ),
        ),
      ),
    );
  }
}

/// Shows a full-height sheet (the item options sheet: 1040 wide, as tall as
/// 736 or the screen less 24). It lifts above the keyboard as a dialog does,
/// and shrinks to the space left.
Future<T?> showPosSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool dismissible = true,
}) => showPosDialog<T>(
  context: context,
  dismissible: dismissible,
  builder: (context) => PosSheet(child: builder(context)),
);

class PosSheet extends StatelessWidget {
  const new({required this.child, super.key});

  static const maxWidth = 1040.0;
  static const maxHeight = 736.0;

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return KeyboardLift(
      margin: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: LayoutBuilder(
        builder: (context, constraints) => Center(
          child: SizedBox(
            width: math.min(maxWidth, constraints.maxWidth),
            height: math.min(maxHeight, constraints.maxHeight),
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
      ),
    );
  }
}
