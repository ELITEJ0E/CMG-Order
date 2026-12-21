import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';

/// The Cash tab's stage: the cash display, the quick chips and the keypad,
/// 12 apart (the commit is the console's).
class CashStage extends StatelessWidget {
  const new({
    required this.due,
    required this.cashRounding,
    required this.entry,
    required this.onKey,
    required this.onBackspace,
    required this.onChip,
    super.key,
    this.part,
  });

  final CashDue due;
  final bool cashRounding;
  final CashEntry entry;

  /// The part of a split bill being paid ("Guest 1").
  final String? part;
  final ValueChanged<String> onKey;
  final VoidCallback onBackspace;
  final ValueChanged<Money> onChip;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final gap = tokens.space.x3;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        CashDisplay(
          due: due,
          cashRounding: cashRounding,
          entry: entry,
          part: part,
        ),
        SizedBox(height: gap),
        _Chips(due: due.due, received: entry.received, onChip: onChip),
        SizedBox(height: gap),
        Expanded(
          child: CashKeypad(onKey: onKey, onBackspace: onBackspace),
        ),
      ],
    );
  }
}

/// The cash display (`.k-co-lcd`): the due on the left, the change (or
/// what is short) on the right, then Received and the rounding under a
/// faint rule. Slate, radius 14, padded 16.
class CashDisplay extends StatelessWidget {
  const new({
    required this.due,
    required this.cashRounding,
    required this.entry,
    super.key,
    this.part,
  });

  final CashDue due;
  final bool cashRounding;
  final CashEntry entry;
  final String? part;

  static const _label = Color(0xFF9AA5BE);
  static const _idle = Color(0xFFB8C2DA);
  static const _short = Color(0xFFFB7185);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final received = entry.received;
    final short = received != null && received < due.due;
    final change = received == null ? Money.zero : due.change(received);
    final changeColor = short
        ? _short
        : change > Money.zero
        ? c.onNavyPositive
        : _idle;
    final label = tokens.text.xs.bold.body.copyWith(color: _label);
    final value = tokens.text.xl
        .copyWith(fontWeight: FontWeight.w900)
        .lineHeight(1.1);
    final rounding = due.rounding == Money.zero
        ? l10n.checkoutNoRounding
        : l10n.checkoutRounding(formatSigned(due.rounding));

    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: c.navy,
        borderRadius: BorderRadius.circular(14),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(switch (part) {
                      // A part's label stays while its card is up: the
                      // next part already stands behind it.
                      final part? when cashRounding => l10n.splitCashDueRounded(
                        part,
                      ),
                      final part? => l10n.splitCashDue(part),
                      null when CheckoutScope.paidOf(context) =>
                        l10n.checkoutBalance,
                      null when cashRounding => l10n.checkoutCashDueRounded,
                      null => l10n.checkoutCashDue,
                    }, style: label),
                    Text(
                      formatRinggit(due.due),
                      maxLines: 1,
                      style: value.tabular.copyWith(color: c.surface),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(
                    short ? l10n.checkoutShortBy : l10n.checkoutChange,
                    style: label,
                  ),
                  Text(
                    formatRinggit(short ? due.shortBy(received) : change),
                    maxLines: 1,
                    style: value.tabular.copyWith(color: changeColor),
                  ),
                ],
              ),
            ],
          ),
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.only(top: 8),
            decoration: const BoxDecoration(
              border: Border(top: BorderSide(color: Color(0x1FFFFFFF))),
            ),
            child: Row(
              children: [
                Text(
                  l10n.checkoutReceived,
                  style: tokens.text.sm.body.copyWith(color: _idle),
                ),
                const SizedBox(width: 12),
                Text(
                  formatRinggit(received ?? Money.zero),
                  style: tokens.text.md.heavy.body.tabular.copyWith(
                    color: c.surface,
                  ),
                ),
                const Spacer(),
                Text(
                  rounding,
                  style: tokens.text.xs.body.copyWith(color: _idle),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// The quick chips (`.k-co-qrow`): Exact and up to three amounts, four
/// equal columns 8 apart; the one equal to the cash received is picked.
class _Chips extends StatelessWidget {
  const new({required this.due, required this.received, required this.onChip});

  final Money due;
  final Money? received;
  final ValueChanged<Money> onChip;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final chips = smartCashChips(due);
    return Row(
      children: [
        for (var index = 0; index < 4; index++) ...[
          if (index > 0) const SizedBox(width: 8),
          Expanded(
            child: index >= chips.length
                ? const SizedBox.shrink()
                : Builder(
                    builder: (context) {
                      final chip = chips[index];
                      final picked = received == chip.amount;
                      final label = chip.exact
                          ? l10n.checkoutExact
                          : formatWholeRinggit(chip.amount);
                      return PosButton(
                        label: label,
                        size: PosButtonSize.sm,
                        variant: PosButtonVariant.tonal,
                        padding: 8,
                        expand: true,
                        colors: picked
                            ? PosButtonColors(
                                background: c.accentSoft,
                                foreground: c.accentInk,
                                pressed: c.accentSoft,
                                border: c.accent,
                              )
                            : null,
                        onPressed: () => onChip(chip.amount),
                        child: Text(
                          label,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: picked
                              ? tokens.text.sm.heavy.copyWith(
                                  color: c.accentInk,
                                )
                              : null,
                        ),
                      );
                    },
                  ),
          ),
        ],
      ],
    );
  }
}

/// The cash keypad (`.k-co-kp`): 1–9, 00, 0 and delete in a 3×4 grid on a
/// grey tray (padded 8, keys 8 apart, rows at least 48). Keys are white
/// with a 3px lip drawn into the gap under them; delete is grey.
class CashKeypad extends StatelessWidget {
  const new({required this.onKey, required this.onBackspace, super.key});

  final ValueChanged<String> onKey;
  final VoidCallback onBackspace;

  static const _rows = [
    ['1', '2', '3'],
    ['4', '5', '6'],
    ['7', '8', '9'],
    ['00', '0', '⌫'],
  ];

  @override
  Widget build(BuildContext context) {
    final l10n = context.l10n;
    return Container(
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(
        color: const Color(0xFFDFE4EF),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0xFFCBD3E2)),
      ),
      child: Column(
        children: [
          for (final (r, row) in _rows.indexed) ...[
            if (r > 0) const SizedBox(height: 8),
            Expanded(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (k, key) in row.indexed) ...[
                    if (k > 0) const SizedBox(width: 8),
                    Expanded(
                      child: key == '⌫'
                          ? _Key(
                              label: l10n.checkoutDeleteDigit,
                              function: true,
                              onTap: onBackspace,
                              child: const Icon(LucideIcons.delete, size: 24),
                            )
                          : _Key(
                              label: key,
                              onTap: () => onKey(key),
                              child: Text(key),
                            ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _Key extends StatefulWidget {
  const new({
    required this.label,
    required this.onTap,
    required this.child,
    this.function = false,
  });

  final String label;
  final VoidCallback onTap;
  final Widget child;
  final bool function;

  @override
  State<_Key> createState() => _KeyState();
}

class _KeyState extends State<_Key> {
  static const _lip = 3.0;
  bool _down = false;

  void _press(bool down) {
    if (_down != down) setState(() => _down = down);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final fn = widget.function;
    final face = fn
        ? (_down ? const Color(0xFFBCC5D8) : const Color(0xFFCFD6E5))
        : (_down ? const Color(0xFFEEF2F9) : tokens.colors.surface);
    return Semantics(
      button: true,
      label: widget.label,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (_) => _press(true),
        onTapUp: (_) => _press(false),
        onTapCancel: () => _press(false),
        onTap: widget.onTap,
        child: AnimatedContainer(
          duration: Duration(milliseconds: _down ? 40 : 140),
          transform: Matrix4.translationValues(0, _down ? _lip : 0, 0),
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: face,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(
              color: fn ? const Color(0xFFB8C2D6) : const Color(0xFFC8D0E0),
            ),
            boxShadow: [
              BoxShadow(
                color: const Color(0xFFB6C0D4),
                offset: Offset(0, _down ? 0 : _lip),
              ),
            ],
          ),
          child: DefaultTextStyle.merge(
            // The page's line height 1.45, spread evenly, centres the
            // digit as `place-items: center` does.
            style: (fn ? tokens.text.md : tokens.text.lg).heavy.body.copyWith(
              color: fn ? CheckoutColors.ink2 : tokens.colors.ink,
            ),
            child: IconTheme.merge(
              data: const IconThemeData(color: CheckoutColors.ink2),
              child: widget.child,
            ),
          ),
        ),
      ),
    );
  }
}
