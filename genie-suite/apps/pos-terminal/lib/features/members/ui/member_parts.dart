import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// What the member screens share (`.k-mb-av`, `.k-mb-tier`).
abstract final class MemberColors {
  static const avatar = Color(0xFFE5EAF3);
  static const tier = Color(0xFFEEF1F6);
}

/// A member's initials in a 40 circle; a person icon with none.
class MemberAvatar extends StatelessWidget {
  const new({required this.initials, super.key});

  final String? initials;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return ExcludeSemantics(
      child: Container(
        width: 40,
        height: 40,
        alignment: Alignment.center,
        decoration: const BoxDecoration(
          color: MemberColors.avatar,
          shape: BoxShape.circle,
        ),
        child: switch (initials) {
          null => Icon(LucideIcons.user, size: 20, color: c.ink),
          final initials => Text(
            initials,
            style: tokens.text.xs.bold.copyWith(color: c.ink),
          ),
        },
      ),
    );
  }
}

/// The tier's pill ("Gold"), cut short when it has no room.
class TierTag extends StatelessWidget {
  const new({required this.tier, super.key});

  final String tier;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
      decoration: BoxDecoration(
        color: MemberColors.tier,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        tier,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: tokens.text.xs.bold.copyWith(color: tokens.colors.inkMuted),
      ),
    );
  }
}

/// A line of text with a member's [name] in it, as [text] writes it. It takes
/// a second line when it must; what still doesn't fit is taken off the name,
/// never off the words around it (the tier).
class NameInText extends StatelessWidget {
  const new({
    required this.name,
    required this.text,
    required this.style,
    super.key,
  });

  final String name;
  final String Function(String name) text;
  final TextStyle style;

  static const _lines = 2;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      final painter = TextPainter(
        textDirection: Directionality.of(context),
        textScaler: MediaQuery.textScalerOf(context),
        locale: Localizations.maybeLocaleOf(context),
        maxLines: _lines,
      );
      final drawn = DefaultTextStyle.of(context).style.merge(style);
      bool fits(String name) {
        painter
          ..text = TextSpan(text: text(name), style: drawn)
          ..layout(maxWidth: constraints.maxWidth);
        return !painter.didExceedMaxLines;
      }

      final letters = name.characters;
      String cut(int length) => '${letters.take(length).string.trimRight()}…';

      var shown = name;
      if (!fits(name)) {
        // The longest cut that fits; one letter if none does.
        var low = 1;
        var high = letters.length;
        while (high - low > 1) {
          final middle = (low + high) ~/ 2;
          if (fits(cut(middle))) {
            low = middle;
          } else {
            high = middle;
          }
        }
        shown = cut(low);
      }
      painter.dispose();
      return Text(text(shown), semanticsLabel: text(name), style: style);
    },
  );
}

/// [name], then [tag], in the width there is: the name is cut short first,
/// down to [minName], then the tag.
class NameAndTag extends StatelessWidget {
  const new({
    required this.name,
    required this.tag,
    super.key,
    this.gap = 8,
    this.minName = 56,
    this.height,
  });

  final Widget name;
  final Widget? tag;
  final double gap;
  final double minName;

  /// The line's height; null for the taller of the two.
  final double? height;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, constraints) {
      final most = constraints.maxWidth - gap - minName;
      final line = Row(
        children: [
          Flexible(child: name),
          if (tag case final tag? when most > 0) ...[
            SizedBox(width: gap),
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: most),
              child: tag,
            ),
          ],
        ],
      );
      return height == null ? line : SizedBox(height: height, child: line);
    },
  );
}
