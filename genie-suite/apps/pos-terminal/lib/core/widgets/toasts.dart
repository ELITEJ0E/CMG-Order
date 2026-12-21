import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'toasts.g.dart';

/// The dot before a toast's text: amber by default, emerald for done, rose
/// for a failure.
enum ToastTone { neutral, success, failure }

/// A button on a toast, such as Undo.
@immutable
class ToastAction {
  const new({required this.label, required this.onPressed});

  /// The usual action: take back what was just done.
  factory undo(BuildContext context, VoidCallback onUndo) =>
      ToastAction(label: context.l10n.toastUndo, onPressed: onUndo);

  final String label;
  final VoidCallback onPressed;
}

/// Where a toast sits when not at the screen's bottom centre: centred on
/// `centerX`, its bottom `bottom` above the screen's (Checkout's toasts sit
/// over its console, above the commit button). In the toast host's
/// coordinates, which are the screen's.
typedef ToastPlacement = ({double centerX, double bottom});

@immutable
class ToastMessage {
  const new({
    required this.id,
    required this.text,
    required this.tone,
    required this.duration,
    this.action,
    this.placement,
    this.training = false,
    this.aboutModeSwitch = false,
  });

  /// Tells one toast from the next with the same text.
  final int id;
  final String text;
  final ToastTone tone;
  final Duration duration;
  final ToastAction? action;

  /// Null: the bottom centre.
  final ToastPlacement? placement;

  /// Whether the counter was in training when it was shown.
  final bool training;

  /// "Training mode on / off": it comes with the switch, perhaps just before
  /// the stored mode follows, so the switch does not clear it.
  final bool aboutModeSwitch;

  /// Whether it tells of the other mode than the one the counter is in now
  /// ([training]): a practice ticket's "added / Undo" over the real one.
  bool staleIn({required bool training}) =>
      !aboutModeSwitch && this.training != training;
}

/// The one toast on screen, if any. A new toast replaces the current one.
///
/// It goes after [ToastMessage.duration]: 2.6s, or 5s with an action, as the
/// prototype's `toast()`.
@Riverpod(keepAlive: true)
class Toasts extends _$Toasts {
  static const _motion = PosMotion();

  Timer? _timer;
  int _nextId = 0;

  @override
  ToastMessage? build() {
    ref.onDispose(() => _timer?.cancel());
    // A toast of the mode being left is dropped, with its timer.
    // [ToastHost] has stopped drawing it already: this runs a step after the
    // screens have switched.
    ref.listen(trainingModeProvider, (_, training) {
      if (state?.staleIn(training: training) ?? false) dismiss();
    });
    return null;
  }

  void show(
    String text, {
    ToastTone tone = ToastTone.neutral,
    ToastAction? action,
    Duration? duration,
    ToastPlacement? placement,
    bool aboutModeSwitch = false,
  }) {
    final message = ToastMessage(
      id: _nextId++,
      text: text,
      tone: tone,
      action: action,
      placement: placement,
      training: ref.read(trainingModeProvider),
      aboutModeSwitch: aboutModeSwitch,
      duration:
          duration ??
          (action == null ? _motion.toast : _motion.toastWithAction),
    );
    _timer?.cancel();
    _timer = Timer(message.duration, () {
      if (state?.id == message.id) state = null;
    });
    state = message;
  }

  void dismiss() {
    _timer?.cancel();
    state = null;
  }

  /// Runs the current toast's action and closes it.
  void runAction() {
    final action = state?.action;
    dismiss();
    action?.onPressed();
  }
}

/// Draws the current toast over [child]: a dark pill, bottom centre.
class ToastHost extends ConsumerWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // Read with the mode, so that no frame has the new mode's screen under
    // the old one's toast.
    final training = ref.watch(trainingModeProvider);
    final current = ref.watch(toastsProvider);
    final message = (current?.staleIn(training: training) ?? true)
        ? null
        : current;
    final tokens = PosTokens.of(context);
    final placement = message?.placement;
    final keyboard = MediaQuery.viewInsetsOf(context).bottom;
    return Stack(
      children: [
        child,
        Positioned(
          left: placement == null
              ? tokens.space.x6
              : placement.centerX - PosToast.maxWidth / 2,
          right: placement == null ? tokens.space.x6 : null,
          width: placement == null ? null : PosToast.maxWidth,
          // With the keyboard up the toast goes to the top, by the same gap:
          // under the keyboard it is unseen, and just above it it covers the
          // footer of the dialog the keyboard lifted (its actions, the
          // search field). The top holds a title or a bar, nothing the
          // user taps next; no keyboard, nothing moves.
          top: keyboard > 0
              ? MediaQuery.paddingOf(context).top + tokens.space.x6
              : null,
          bottom: keyboard > 0 ? null : placement?.bottom ?? tokens.space.x6,
          child: Center(
            child: AnimatedSwitcher(
              // A new one for each mode: the switch cuts to it, with no
              // outgoing toast to fade.
              key: ValueKey(training),
              duration: tokens.motion.enter,
              switchInCurve: tokens.motion.enterCurve,
              transitionBuilder: (child, animation) => FadeTransition(
                opacity: animation,
                child: SlideTransition(
                  position: Tween(
                    begin: const Offset(0, 0.25),
                    end: Offset.zero,
                  ).animate(animation),
                  child: child,
                ),
              ),
              child: message == null
                  ? const SizedBox.shrink()
                  // Nothing to press on it: a tap goes to what it covers (the
                  // keypad's 0 at Checkout).
                  : IgnorePointer(
                      key: ValueKey(message.id),
                      ignoring: message.action == null,
                      child: PosToast(
                        message: message,
                        onAction: ref.read(toastsProvider.notifier).runAction,
                      ),
                    ),
            ),
          ),
        ),
      ],
    );
  }
}

/// One toast, as drawn (`.toast` in the prototype's v4 CSS).
class PosToast extends StatelessWidget {
  const new({required this.message, required this.onAction, super.key});

  /// The widest a toast grows (`.toast { max-width: 520px }`).
  static const maxWidth = 520.0;

  final ToastMessage message;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final action = message.action;
    final dot = switch (message.tone) {
      ToastTone.neutral => c.attentionDot,
      ToastTone.success => c.positiveDot,
      ToastTone.failure => c.dangerDot,
    };

    return Semantics(
      liveRegion: true,
      container: true,
      child: ConstrainedBox(
        constraints: BoxConstraints(
          maxWidth: maxWidth,
          minHeight: tokens.sizes.buttonMd,
        ),
        child: DecoratedBox(
          decoration: BoxDecoration(
            color: c.navy,
            borderRadius: BorderRadius.circular(999),
            boxShadow: tokens.shadows.toast,
          ),
          // `#app.v4 .toast`: padded 12 24 with or without an action, so a
          // toast with Undo is 64 tall.
          child: Padding(
            padding: EdgeInsets.symmetric(
              horizontal: tokens.space.x6,
              vertical: tokens.space.x3,
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 8,
                  height: 8,
                  decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
                ),
                SizedBox(width: tokens.space.x3),
                Flexible(
                  child: Text(
                    message.text,
                    style: tokens.text.sm.bold.copyWith(color: c.surface),
                  ),
                ),
                if (action != null) ...[
                  // The gap and `.toast .btn`'s 6px margin.
                  SizedBox(width: tokens.space.x3 + 6),
                  PosButton(
                    label: action.label,
                    onPressed: onAction,
                    size: PosButtonSize.sm,
                    pill: true,
                    colors: PosButtonColors(
                      background: c.surface,
                      foreground: c.ink,
                      pressed: c.surfaceTonal,
                    ),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
