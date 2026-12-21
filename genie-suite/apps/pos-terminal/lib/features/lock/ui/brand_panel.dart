import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/shell/ui/mode_banner.dart';

/// The lock screen's left panel (`.k40-brand`): a dark gradient card, the
/// outlet's side of the screen. Pairing uses it too.
class BrandPanel extends StatelessWidget {
  const new({required this.child, super.key});

  static const width = 456.0;

  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    width: width,
    padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 24),
    decoration: BoxDecoration(
      gradient: const LinearGradient(
        // CSS 165deg: from the top, leaning left.
        begin: Alignment(-0.26, -1),
        end: Alignment(0.26, 1),
        colors: [Color(0xFF161E34), Color(0xFF0E1322)],
      ),
      borderRadius: BorderRadius.circular(20),
      border: Border.all(color: const Color(0x14FFFFFF)),
      boxShadow: const [
        BoxShadow(
          color: Color(0x6B0F172A),
          offset: Offset(0, 16),
          blurRadius: 36,
          spreadRadius: -14,
        ),
      ],
    ),
    child: DefaultTextStyle.merge(
      style: const TextStyle(color: Color(0xFFFFFFFF)),
      child: child,
    ),
  );
}

/// The lock screen's right card (`.k40-card`): white, 20 round.
class SignInCard extends StatelessWidget {
  const new({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 24),
    decoration: BoxDecoration(
      color: PosTokens.of(context).colors.surface,
      borderRadius: BorderRadius.circular(20),
      border: Border.all(color: const Color(0x1A0F172A)),
      boxShadow: const [
        BoxShadow(
          color: Color(0x1A0F172A),
          offset: Offset(0, 8),
          blurRadius: 24,
          spreadRadius: -12,
        ),
      ],
    ),
    child: child,
  );
}

/// The lock screen's two panels side by side on the pool background
/// (`.k-lk-split`): 456 | the rest, 16 apart and from the edges. The mode
/// banner runs across the top while offline (a06) or in training. There is
/// no Scaffold, so the layout makes room for the soft keyboard itself.
class LockLayout extends StatelessWidget {
  const new({required this.brand, required this.card, super.key});

  final Widget brand;
  final Widget card;

  @override
  Widget build(BuildContext context) => ColoredBox(
    color: PosTokens.of(context).colors.background,
    child: SafeArea(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const ModeBanner(),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  BrandPanel(child: brand),
                  const SizedBox(width: 16),
                  // The card ends above the soft keyboard (pairing's code
                  // field); its content scrolls the field into view. The
                  // brand panel may sit under the keyboard.
                  Expanded(
                    child: Padding(
                      padding: EdgeInsets.only(
                        bottom: MediaQuery.viewInsetsOf(context).bottom,
                      ),
                      child: SignInCard(child: card),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    ),
  );
}

/// A pill on the dark panel: the business day's state.
class DayPill extends StatelessWidget {
  const new({
    required this.label,
    required this.background,
    required this.foreground,
    required this.dot,
    super.key,
  });

  final String label;
  final Color background;
  final Color foreground;
  final Color dot;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 8,
            height: 8,
            decoration: BoxDecoration(color: dot, shape: BoxShape.circle),
          ),
          const SizedBox(width: 8),
          Text(label, style: tokens.text.xs.bold.copyWith(color: foreground)),
        ],
      ),
    );
  }
}
