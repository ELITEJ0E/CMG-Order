import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/approval_card.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';
import 'package:pos_terminal/features/staff/ui/staff_avatar.dart';

export 'package:pos_terminal/core/widgets/approval_card.dart';

/// A step's number in white on a 28px navy circle (or [color]), or a check
/// on emerald once it is done.
class StepBadge extends StatelessWidget {
  const new({required this.number, super.key, this.done = false, this.color});

  final int number;
  final bool done;

  /// The circle's colour while not done; navy by default (the item sheet's
  /// optional groups are slate).
  final Color? color;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      width: 28,
      height: 28,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: done ? c.positiveFill : color ?? c.navy,
      ),
      child: done
          ? Icon(LucideIcons.check, size: 16, color: c.surface)
          : Text(
              '$number',
              style: tokens.text.xs.bold.copyWith(color: c.surface, height: 1),
            ),
    );
  }
}

/// A step's heading: its badge (when numbered), its label and an optional
/// pill after it. As tall as a badge, numbered or not.
class StepHeading extends StatelessWidget {
  const new({
    required this.label,
    super.key,
    this.number,
    this.done = false,
    this.pill,
  });

  final String label;
  final int? number;
  final bool done;
  final Widget? pill;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return SizedBox(
      height: 28,
      child: Row(
        children: [
          if (number != null) ...[
            StepBadge(number: number!, done: done),
            SizedBox(width: tokens.space.x2),
          ],
          Flexible(
            child: Text(
              label,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: tokens.text.md.bold.copyWith(color: tokens.colors.ink),
            ),
          ),
          if (pill != null) ...[SizedBox(width: tokens.space.x2), pill!],
        ],
      ),
    );
  }
}

/// A small status pill ("Required", "Selected").
class StepPill extends StatelessWidget {
  const new({
    required this.label,
    required this.background,
    required this.foreground,
    super.key,
  });

  final String label;
  final Color background;
  final Color foreground;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      // `.k-mod-pill`: padded 4 12, the text on the page's 1.45 (28 tall).
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        label,
        style: tokens.text.xs.bold.copyWith(
          color: foreground,
          height: 1.45,
          leadingDistribution: TextLeadingDistribution.even,
        ),
      ),
    );
  }
}

/// A person to pick on a PIN pad: avatar and short name, 48 tall.
class StaffChoice extends StatelessWidget {
  const new({
    required this.staff,
    required this.selected,
    required this.onTap,
    super.key,
  });

  final StaffMember staff;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      selected: selected,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: AnimatedContainer(
          duration: tokens.motion.release,
          height: 48,
          padding: const EdgeInsets.symmetric(horizontal: 8),
          decoration: BoxDecoration(
            color: selected ? c.accentSoft : c.surface,
            borderRadius: BorderRadius.circular(tokens.radii.card),
            border: Border.all(
              color: selected ? c.accent : ApprovalColors.choiceLine,
              width: 1.5,
            ),
          ),
          child: Row(
            children: [
              StaffAvatar(
                staff: staff,
                size: 32,
                color: selected ? c.accent : c.navy,
              ),
              SizedBox(width: tokens.space.x2),
              Expanded(
                child: Text(
                  staff.shortName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: tokens.text.xs.bold.copyWith(
                    color: selected ? c.accentInk : c.ink,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The message line above a PIN pad: a wrong PIN, a locked pad. Keeps its
/// height when empty, so the pad does not move.
class PinMessage extends StatelessWidget {
  const new({required this.text, super.key, this.height = 24});

  final String? text;

  /// 24 on the lock screen; 20 under the approval card's dots.
  final double height;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return SizedBox(
      height: height,
      child: Center(
        child: Text(
          text ?? '',
          textAlign: TextAlign.center,
          style: tokens.text.xs.bold.copyWith(color: tokens.colors.dangerInk),
        ),
      ),
    );
  }
}
