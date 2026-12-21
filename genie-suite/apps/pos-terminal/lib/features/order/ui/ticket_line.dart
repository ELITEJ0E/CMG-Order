import 'dart:async';
import 'dart:math';

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_colors.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_stepper.dart';

/// How faded a line's control is while off, as the stepper's buttons and
/// `PosButton` are.
const _offOpacity = .45;

/// [option] as the ticket and Checkout's bill show it: "2× Truffle Mayo
/// (+5.80)", a count over 1, and a priced option's charge across [line], or
/// across [units] of it.
String soldOptionText(OrderLine line, SoldOption option, {int? units}) {
  final charge = option.charge * (units ?? line.quantity);
  final price = charge == Money.zero ? '' : ' (+${formatAmount(charge)})';
  return '${optionNameText(option)}$price';
}

/// [option] without its charge, as the kitchen's Queue shows it: "2× Truffle
/// Mayo".
String optionNameText(SoldOption option) {
  final count = option.quantity > 1 ? '${option.quantity}× ' : '';
  return '$count${option.name}';
}

/// A line on the ticket (option D, c02): the name and the line total, the
/// options as sold ("2× Truffle Mayo (+5.80)"), the note in amber with a
/// pencil, then the stepper and the trash. Tapping the name, the options or
/// the note opens the line in the item options sheet. At a table the line has
/// a Takeaway toggle beside its stepper (b30). A [locked] line changes in no
/// way: its controls are drawn off, its text as ever.
class TicketLine extends StatelessWidget {
  const new({
    required this.line,
    required this.onEdit,
    required this.onQuantity,
    required this.onRemove,
    super.key,
    this.onTakeaway,
    this.locked = false,
    this.rule = true,
    this.flash,
    this.onFlashed,
  });

  final OrderLine line;
  final VoidCallback onEdit;
  final ValueChanged<int> onQuantity;
  final VoidCallback onRemove;

  /// Turns the line to takeaway, or back to dine-in, with the toggle beside
  /// the stepper: a table's (b30). Null draws no toggle.
  final ValueChanged<bool>? onTakeaway;

  /// The order holds a payment, so its items are fixed.
  final bool locked;

  /// The hairline under the line.
  final bool rule;

  /// A new value tints the line for a moment and scrolls it into view
  /// (an add or an edit just touched it).
  final int? flash;

  /// Called once the [flash] has started.
  final VoidCallback? onFlashed;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return _FlashTint(
      flash: flash,
      onFlashed: onFlashed,
      // `.k-trow`: padded 12 16 inside its 1px bottom rule (a Container
      // adds the border's width to the padding).
      child: Container(
        decoration: rule
            ? BoxDecoration(
                border: Border(bottom: BorderSide(color: c.lineSoft)),
              )
            : null,
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Semantics(
              button: true,
              enabled: !locked,
              label: l10n.itemEdit(line.name),
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: locked ? null : onEdit,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Text(
                            line.name,
                            style: tokens.text.sm.bold.body.copyWith(
                              color: c.ink,
                            ),
                          ),
                        ),
                        SizedBox(width: tokens.space.x2),
                        Text(
                          formatAmount(line.unitPrice * line.quantity),
                          style: tokens.text.sm.bold.tabular.body.copyWith(
                            color: c.ink,
                          ),
                        ),
                      ],
                    ),
                    _LineDetails(line: line),
                  ],
                ),
              ),
            ),
            SizedBox(height: tokens.space.x2),
            Row(
              children: [
                PosStepper(
                  value: line.quantity,
                  label: line.name,
                  min: locked ? line.quantity : 1,
                  canIncrease: !locked,
                  onChanged: onQuantity,
                ),
                if (onTakeaway case final onTakeaway?) ...[
                  SizedBox(width: tokens.space.x2),
                  _TakeawayToggle(
                    on: line.takeaway,
                    onChanged: locked ? null : onTakeaway,
                  ),
                ],
                const Spacer(),
                TrashButton(
                  label: l10n.itemRemove(line.name),
                  onTap: locked ? null : onRemove,
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// Under a line's name: its options as sold, and its note in amber with a
/// pencil. Nothing for a line with neither.
class _LineDetails extends StatelessWidget {
  const new({required this.line});

  final OrderLine line;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (line.options.isNotEmpty) const SizedBox(height: 4),
        for (final (index, option) in line.options.indexed)
          Padding(
            padding: EdgeInsets.only(top: index == 0 ? 0 : 2),
            child: Text(
              soldOptionText(line, option),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              // `.k-mod`: 14 semibold on 18, the muted ink. The name, price
              // and note keep the page's 1.45 line.
              style: tokens.text.xs.copyWith(
                color: c.inkSubtle,
                fontWeight: FontWeight.w600,
                height: 18 / 14,
              ),
            ),
          ),
        if (line.note.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 4),
            child: Row(
              children: [
                Icon(LucideIcons.pencil, size: 13, color: c.attentionInk),
                const SizedBox(width: 4),
                Expanded(
                  child: Text(
                    line.note,
                    style: tokens.text.xs.bold.body.copyWith(
                      color: c.attentionInk,
                    ),
                  ),
                ),
              ],
            ),
          ),
      ],
    );
  }
}

/// "Takeaway" beside an unsent line's stepper at a table (`.k08-tk`): off,
/// white with a bag; on, indigo with a check. Faded with no [onChanged].
class _TakeawayToggle extends StatelessWidget {
  const new({required this.on, required this.onChanged});

  final bool on;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      enabled: onChanged != null,
      toggled: on,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onChanged == null ? null : () => onChanged!(!on),
        child: Opacity(
          opacity: onChanged == null ? _offOpacity : 1,
          child: Container(
            height: 40,
            padding: const EdgeInsets.symmetric(horizontal: 12),
            decoration: BoxDecoration(
              color: on ? c.accentSoft : c.surface,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(
                color: on ? c.accent : const Color(0xFFD5DCEB),
                width: 1.5,
              ),
            ),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  on ? LucideIcons.check : LucideIcons.shoppingBag,
                  size: 16,
                  color: on ? c.accent : c.inkMuted,
                ),
                const SizedBox(width: 8),
                Text(
                  context.l10n.orderTakeaway,
                  style: on
                      ? tokens.text.sm.heavy.copyWith(color: c.accentInk)
                      : tokens.text.sm.bold.copyWith(color: c.inkMuted),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// A line already sent to the kitchen, on a table's ticket (b02,
/// `.k-trow.sent`): "2×", the name with its options and note, a Takeaway tag
/// when it is to go, Preparing or Served, and the line total. A tap opens
/// it ([onTap]).
class SentTicketLine extends StatelessWidget {
  const new({
    required this.line,
    required this.served,
    required this.rule,
    required this.onTap,
    super.key,
  });

  final OrderLine line;
  final bool served;

  /// The hairline under the line; none on its section's last.
  final bool rule;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final body = tokens.text.sm.bold.body;
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          decoration: rule
              ? BoxDecoration(
                  border: Border(bottom: BorderSide(color: c.lineSoft)),
                )
              : null,
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                width: 28,
                child: Text(
                  l10n.tableTicketQuantity(line.quantity),
                  maxLines: 1,
                  softWrap: false,
                  overflow: TextOverflow.visible,
                  style: body.tabular.copyWith(color: PosColors.slate500),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      line.name,
                      style: body.copyWith(color: PosColors.slate600),
                    ),
                    _LineDetails(line: line),
                    if (line.takeaway)
                      const Padding(
                        padding: EdgeInsets.only(top: 4),
                        child: TakeawayTag(),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: 12),
              Text(
                served
                    ? l10n.tableTicketLineServed
                    : l10n.tableTicketLinePreparing,
                style: tokens.text.xs.bold.body.copyWith(
                  color: served ? c.positive : c.attention,
                ),
              ),
              // The row's 12 and the tag's own 8.
              const SizedBox(width: 12 + 8),
              // `.k-tprice`: 68 at least, so the tags line up.
              ConstrainedBox(
                constraints: const BoxConstraints(minWidth: 68),
                child: Text(
                  formatAmount(line.unitPrice * line.quantity),
                  textAlign: TextAlign.right,
                  style: body.tabular.copyWith(color: PosColors.slate600),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// "Takeaway" on a table's line to go (`.k80-tkt`), on the ticket and, with
/// a 16 icon, on Checkout's bill (`.k60-ln .k80-tkt svg`).
class TakeawayTag extends StatelessWidget {
  const new({super.key, this.iconSize = 14});

  final double iconSize;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Container(
      height: 24,
      padding: const EdgeInsets.symmetric(horizontal: 8),
      decoration: BoxDecoration(
        color: const Color(0xFFEEF1F6),
        borderRadius: BorderRadius.circular(6),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(LucideIcons.shoppingBag, size: iconSize, color: c.inkMuted),
          const SizedBox(width: 4),
          Text(
            context.l10n.orderTakeaway,
            style: tokens.text.xs.bold.copyWith(color: c.inkMuted),
          ),
        ],
      ),
    );
  }
}

/// The crimson trash: 40 on a ticket line (c02), 56 beside the item
/// sheet's Update (`t5_item_edit`). Faded with no [onTap].
class TrashButton extends StatelessWidget {
  const new({
    required this.label,
    required this.onTap,
    super.key,
    this.size = 40,
  });

  final String label;
  final VoidCallback? onTap;
  final double size;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final large = size > 40;
    return Semantics(
      button: true,
      enabled: onTap != null,
      label: label,
      child: GestureDetector(
        onTap: onTap,
        child: Opacity(
          opacity: onTap == null ? _offOpacity : 1,
          child: Container(
            width: size,
            height: size,
            decoration: BoxDecoration(
              color: PosColors.trashWash,
              borderRadius: BorderRadius.circular(
                large ? tokens.radii.card : tokens.radii.small,
              ),
              border: Border.all(
                color: PosColors.trashLine,
                width: large ? 1.5 : 1,
              ),
            ),
            child: Icon(
              LucideIcons.trash2,
              size: large ? 28 : tokens.sizes.icon,
              color: tokens.colors.dangerInk,
            ),
          ),
        ),
      ),
    );
  }
}

/// The prototype's `k52flash`: the line in a 16% indigo wash, held for the
/// first quarter of 1.2s, then easing out to nothing. It also brings the
/// line into view in the ticket's list.
class _FlashTint extends StatefulWidget {
  const new({
    required this.flash,
    required this.onFlashed,
    required this.child,
  });

  final int? flash;
  final VoidCallback? onFlashed;
  final Widget child;

  @override
  State<_FlashTint> createState() => _FlashTintState();
}

class _FlashTintState extends State<_FlashTint>
    with SingleTickerProviderStateMixin {
  late final _controller = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 1200),
    value: 1,
  );

  late final _fade = CurvedAnimation(
    parent: _controller,
    curve: const Interval(0.25, 1, curve: Curves.easeOut),
  );

  @override
  void initState() {
    super.initState();
    if (widget.flash != null) _start();
  }

  @override
  void didUpdateWidget(_FlashTint old) {
    super.didUpdateWidget(old);
    if (widget.flash != null && widget.flash != old.flash) _start();
  }

  void _start() {
    _controller.forward(from: 0);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      widget.onFlashed?.call();
      _reveal();
    });
  }

  /// Scrolls the list just far enough to show the line's foot, when it is
  /// below the list's. Measured here, not `Scrollable.ensureVisible`: inside
  /// a section (`SliverMainAxisGroup`) that counts the pinned band twice and
  /// stops its height short.
  void _reveal() {
    final list = Scrollable.maybeOf(context);
    final view = list?.context.findRenderObject();
    final line = context.findRenderObject();
    if (list == null || view is! RenderBox || line is! RenderBox) return;
    final foot = line.localToGlobal(
      Offset(0, line.size.height),
      ancestor: view,
    );
    final hidden = foot.dy - view.size.height;
    if (hidden <= 0) return;
    final position = list.position;
    unawaited(
      position.animateTo(
        min(position.pixels + hidden, position.maxScrollExtent),
        duration: const Duration(milliseconds: 200),
        curve: Curves.easeOut,
      ),
    );
  }

  @override
  void dispose() {
    _fade.dispose();
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final accent = PosTokens.of(context).colors.accent;
    final wash = Color.alphaBlend(
      accent.withValues(alpha: 0.16),
      const Color(0xFFFFFFFF),
    );
    return AnimatedBuilder(
      animation: _fade,
      builder: (context, child) => ColoredBox(
        color: wash.withValues(alpha: 1 - _fade.value),
        child: child,
      ),
      child: widget.child,
    );
  }
}
