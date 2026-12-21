import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// A page's white card on the canvas, 16px in from the frame, with its title
/// (`.k-hub-main`).
class PageFrame extends StatelessWidget {
  const new({required this.title, super.key, this.subtitle, this.child});

  final String title;
  final String? subtitle;
  final Widget? child;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: EdgeInsets.all(tokens.space.x4),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.surface,
          borderRadius: BorderRadius.circular(tokens.radii.dialog),
          border: Border.all(color: const Color(0x1F0F172A)),
        ),
        child: Padding(
          padding: EdgeInsets.symmetric(
            horizontal: 28,
            vertical: tokens.space.x6,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Semantics(
                header: true,
                child: Text(
                  title,
                  style: tokens.text.lg.copyWith(color: c.ink),
                ),
              ),
              if (subtitle != null) ...[
                SizedBox(height: tokens.space.x1),
                Text(
                  subtitle!,
                  style: tokens.text.sm.copyWith(color: c.inkSubtle),
                ),
              ],
              if (child != null) ...[
                SizedBox(height: tokens.space.x5),
                Expanded(child: child!),
              ] else
                const Spacer(),
            ],
          ),
        ),
      ),
    );
  }
}
