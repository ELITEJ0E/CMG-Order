import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';

/// One option of a [PosChoice].
@immutable
class PosChoiceOption<T> {
  const new(this.value, this.label);

  final T value;
  final String label;
}

/// A row of small buttons of which one is on (the language switch in
/// Counter & modes, `g14`).
class PosChoice<T> extends StatelessWidget {
  const new({
    required this.options,
    required this.selected,
    required this.onSelected,
    super.key,
  });

  final List<PosChoiceOption<T>> options;
  final T selected;
  final ValueChanged<T> onSelected;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (final (i, option) in options.indexed) ...[
          if (i > 0) SizedBox(width: tokens.space.x2),
          Semantics(
            button: true,
            selected: option.value == selected,
            inMutuallyExclusiveGroup: true,
            child: GestureDetector(
              behavior: HitTestBehavior.opaque,
              onTap: () => onSelected(option.value),
              child: Container(
                height: tokens.sizes.buttonSm,
                padding: EdgeInsets.symmetric(horizontal: tokens.space.x3),
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: option.value == selected
                      ? c.accentSoft
                      : c.surfaceTonal,
                  borderRadius: BorderRadius.circular(tokens.radii.small),
                  border: Border.all(
                    color: option.value == selected
                        ? c.accent
                        : const Color(0x00000000),
                    width: 1.5,
                  ),
                ),
                child: Text(
                  option.label,
                  style: tokens.text.sm.heavy.copyWith(
                    color: option.value == selected ? c.accentInk : c.ink,
                  ),
                ),
              ),
            ),
          ),
        ],
      ],
    );
  }
}
