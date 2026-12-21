import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_colors.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/pos_stepper.dart';
import 'package:pos_terminal/core/widgets/pos_text_field.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/ui/menu_tile.dart';
import 'package:pos_terminal/features/order/ui/serving_option.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/staff/ui/approval_parts.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// What the item options sheet closed with: the line as made (`draft`),
/// or the edited line's removal (`remove`).
typedef ItemSheetResult = ({ItemOptionsDraft draft, bool remove});

/// Opens the item options sheet (c03–c06) on [draft]: a new line's
/// defaults, or a line on the ticket to edit.
Future<ItemSheetResult?> showItemOptionsSheet(
  BuildContext context,
  ItemOptionsDraft draft,
) => showPosSheet<ItemSheetResult>(
  context: context,
  builder: (_) => ItemOptionsSheet(initial: draft),
);

/// The sheet: the item's groups on the left (scrolling), and on the right
/// the item, its note, the options picked, what is still missing, the
/// quantity and the commit, which never scrolls away.
class ItemOptionsSheet extends StatefulWidget {
  const new({required this.initial, super.key});

  final ItemOptionsDraft initial;

  @override
  State<ItemOptionsSheet> createState() => _ItemOptionsSheetState();
}

class _ItemOptionsSheetState extends State<ItemOptionsSheet> {
  late ItemOptionsDraft _draft = widget.initial;
  late final _note = TextEditingController(text: widget.initial.note);

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  void _update(ItemOptionsDraft draft) => setState(() => _draft = draft);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // `.k50-left`: padded 24, the groups 24 apart, each after the
        // first under a hairline and 16 more.
        Expanded(
          child: ColoredBox(
            color: const Color(0xFFF6F8FC),
            child: _draft.groups.isEmpty
                ? Center(
                    child: Text(
                      context.l10n.itemNoOptions,
                      style: tokens.text.sm.copyWith(
                        color: c.inkSubtle,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  )
                : ScrollFade(
                    child: ListView(
                      padding: const EdgeInsets.all(24),
                      children: [
                        for (final (i, group) in _draft.groups.indexed) ...[
                          if (i > 0)
                            Container(
                              height: 1,
                              margin: const EdgeInsets.only(
                                top: 24,
                                bottom: 16,
                              ),
                              color: _groupLine,
                            ),
                          _WholePixelHeight(
                            child: _GroupSection(
                              number: i + 1,
                              group: group,
                              draft: _draft,
                              onChanged: _update,
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
          ),
        ),
        Container(
          width: 340,
          decoration: const BoxDecoration(
            border: Border(left: BorderSide(color: _groupLine, width: 1.5)),
          ),
          child: _RightPane(draft: _draft, note: _note, onChanged: _update),
        ),
      ],
    );
  }
}

/// `--k-line`: the groups' hairline and the right pane's edge.
const _groupLine = Color(0xFFDCE2EE);

/// The right pane's hairlines.
const _paneLine = Color(0xFFEAEEF5);

/// The browser snaps each section to whole pixels, so a section's half
/// pixel (a tile's 60.5) carries down to the next one as a whole one.
class _WholePixelHeight extends SingleChildRenderObjectWidget {
  const _WholePixelHeight({required super.child});

  @override
  RenderObject createRenderObject(BuildContext context) =>
      _RenderWholePixelHeight();
}

class _RenderWholePixelHeight extends RenderProxyBox {
  @override
  void performLayout() {
    super.performLayout();
    size = constraints.constrain(Size(size.width, size.height.ceilToDouble()));
  }
}

class _GroupSection extends StatelessWidget {
  const new({
    required this.number,
    required this.group,
    required this.draft,
    required this.onChanged,
  });

  final int number;
  final OptionGroup group;
  final ItemOptionsDraft draft;
  final ValueChanged<ItemOptionsDraft> onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final progress = draft.progress(group);
    final pill = progress.complete
        ? StepPill(
            label: l10n.itemComplete(progress.picked),
            background: c.positiveSoft,
            foreground: c.positive,
          )
        : progress.isRequired
        ? StepPill(
            label: l10n.itemRequiredCount(progress.picked, progress.minimum),
            background: const Color(0xFFFEF3C7),
            foreground: c.attentionInk,
          )
        : StepPill(
            label: l10n.itemOptionalCount(progress.picked, progress.max),
            background: const Color(0xFFE8EDF5),
            foreground: c.inkMuted,
          );

    final options = group.resource.options;
    final rows = <Widget>[];
    for (var i = 0; i < options.length; i += 2) {
      rows.add(
        Padding(
          padding: EdgeInsets.only(
            bottom: i + 2 < options.length ? tokens.space.x3 : 0,
          ),
          child: IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _option(options[i])),
                SizedBox(width: tokens.space.x3),
                Expanded(
                  child: i + 1 < options.length
                      ? _option(options[i + 1])
                      : const SizedBox.shrink(),
                ),
              ],
            ),
          ),
        ),
      );
    }

    // `.k50-g`: the heading (28 tall, 8 under it), then 12 to the bar
    // and 12 to the options.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 28),
          child: Row(
            children: [
              StepBadge(
                number: number,
                done: progress.complete,
                color: progress.isRequired ? null : PosColors.slate500,
              ),
              SizedBox(width: tokens.space.x2),
              Expanded(
                child: Semantics(
                  header: true,
                  child: Text(
                    group.resource.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: tokens.text.md.heavy.copyWith(color: c.ink),
                  ),
                ),
              ),
              SizedBox(width: tokens.space.x2),
              pill,
            ],
          ),
        ),
        const SizedBox(height: 20),
        if (progress.minimum > 1) ...[
          _ProgressBar(
            value: progress.picked / progress.minimum,
            done: progress.complete,
          ),
          SizedBox(height: tokens.space.x3),
        ],
        ...rows,
      ],
    );
  }

  Widget _option(api.CatalogModifierOptionResource option) => _OptionTile(
    key: ValueKey('option-${group.id}-${option.id}'),
    option: option,
    count: draft.count(group.id, option.id),
    stepper: option.takesQuantity && group.max > 1,
    canAdd: draft.canAdd(group.id, option.id),
    onTap: () => onChanged(draft.tap(group.id, option.id)),
    onStep: (delta) => onChanged(draft.step(group.id, option.id, delta)),
  );
}

class _ProgressBar extends StatelessWidget {
  const new({required this.value, required this.done});

  final double value;
  final bool done;

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    // `.k50-prog`: 4 tall, amber until complete.
    return ClipRRect(
      borderRadius: BorderRadius.circular(2),
      child: Container(
        height: 4,
        color: _groupLine,
        alignment: Alignment.centerLeft,
        child: FractionallySizedBox(
          widthFactor: value.clamp(0, 1),
          child: Container(color: done ? c.positiveFill : c.attentionInk),
        ),
      ),
    );
  }
}

/// An option tile: its name and "+RM x" (times its count once picked). A
/// picked tile is indigo with a check; a picked `takes_quantity` option
/// has a stepper instead. A tile the group has no room for is faded.
class _OptionTile extends StatelessWidget {
  const new({
    required this.option,
    required this.count,
    required this.stepper,
    required this.canAdd,
    required this.onTap,
    required this.onStep,
    super.key,
  });

  final api.CatalogModifierOptionResource option;
  final int count;
  final bool stepper;
  final bool canAdd;
  final VoidCallback onTap;
  final ValueChanged<int> onStep;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final picked = count > 0;
    final enabled = picked || canAdd;
    final price = Money.sen(option.price) * (count > 1 ? count : 1);
    return Semantics(
      button: true,
      selected: picked,
      enabled: enabled,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: enabled ? onTap : null,
        // `.k50-t`: at least 56 tall, a 1.5 border; picked, indigo with a
        // 1px ring outside the border. A tile the group has no room for is
        // at half opacity.
        child: Opacity(
          opacity: enabled ? 1 : 0.5,
          child: Container(
            constraints: const BoxConstraints(minHeight: 56),
            padding: EdgeInsets.fromLTRB(16, 8, picked ? 8 : 16, 8),
            decoration: BoxDecoration(
              color: picked ? PosColors.indigoSoft : c.surface,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: picked ? c.accent : const Color(0xFFD5DCEB),
                width: 1.5,
              ),
              boxShadow: picked
                  ? [BoxShadow(color: c.accent, spreadRadius: 1)]
                  : null,
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        option.name,
                        style: tokens.text.sm.bold.copyWith(
                          color: picked ? c.accentInk : c.ink,
                          height: 1.25,
                        ),
                      ),
                      if (option.price > 0) ...[
                        const SizedBox(height: 4),
                        SizedBox(
                          height: tokens.text.xs.fontSize! * 1.25,
                          child: Text(
                            '+${formatRinggit(price)}',
                            style: tokens.text.xs.copyWith(
                              color: c.inkSubtle,
                              fontWeight: FontWeight.w600,
                              height: 1.25,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                if (picked && stepper) ...[
                  SizedBox(width: tokens.space.x2),
                  PosStepper(
                    value: count,
                    min: 0,
                    label: option.name,
                    canIncrease: canAdd,
                    large: true,
                    onChanged: (value) => onStep(value - count),
                  ),
                ] else if (picked) ...[
                  SizedBox(width: tokens.space.x2),
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: c.accent,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Icon(LucideIcons.check, size: 18, color: c.surface),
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

class _RightPane extends StatelessWidget {
  const new({required this.draft, required this.note, required this.onChanged});

  final ItemOptionsDraft draft;
  final TextEditingController note;
  final ValueChanged<ItemOptionsDraft> onChanged;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final item = draft.item;
    final description = item.description?.trim().isNotEmpty ?? false
        ? item.description!
        : (item.comboContents ?? const []).join(', ');
    final english = Localizations.localeOf(context).languageCode == 'en';
    final divider = Container(height: 1, color: _paneLine);
    // `.k50-lab`: 14 bold, the secondary ink. Where the k50 rules set no
    // line height, the page's 1.45 (`body`) holds.
    // The k50 rules' line boxes split their leading evenly, as CSS does.
    final label = tokens.text.xs.bold.copyWith(
      color: c.inkMuted,
      height: 1.45,
      leadingDistribution: TextLeadingDistribution.even,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // `.k50-rh`: padded 20 16 16 20.
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 20, 16, 16),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ItemPhoto(item: item, size: 64),
              SizedBox(width: tokens.space.x3),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      item.name,
                      style: tokens.text.md.heavy.copyWith(
                        color: c.ink,
                        height: 1.25,
                      ),
                    ),
                    if (description.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(
                        description,
                        maxLines: 3,
                        overflow: TextOverflow.ellipsis,
                        style: tokens.text.xs.copyWith(
                          color: c.inkSubtle,
                          fontWeight: FontWeight.w600,
                          height: 1.3,
                        ),
                      ),
                    ],
                    const SizedBox(height: 4),
                    Text(
                      formatRinggit(Money.sen(item.price)),
                      style: tokens.text.sm.bold.tabular.copyWith(
                        color: c.ink,
                        height: 1.45,
                        leadingDistribution: TextLeadingDistribution.even,
                      ),
                    ),
                  ],
                ),
              ),
              SizedBox(width: tokens.space.x3),
              const DialogCloseButton(),
            ],
          ),
        ),
        divider,
        if (draft.atTable) ...[
          // `.k50-rn.k08-sv`: padded 16 20.
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            child: ServingOption(
              takeaway: draft.takeaway,
              onChanged: (takeaway) =>
                  onChanged(draft.withTakeaway(takeaway: takeaway)),
            ),
          ),
          divider,
        ],
        // `.k50-rn`: padded 16 20, the label 8 above a 48 field.
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(l10n.itemNote, style: label),
              SizedBox(height: tokens.space.x2),
              PosTextField(
                controller: note,
                hint: l10n.itemNotePlaceholder,
                semanticLabel: l10n.itemNote,
                maxLength: ItemOptionsDraft.maxNote,
                large: true,
                onChanged: (text) => onChanged(draft.withNote(text)),
              ),
            ],
          ),
        ),
        divider,
        // `.k50-rl`: padded 16 20, the rows 8 apart.
        Expanded(
          child: ListView(
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            children: [
              Text(l10n.itemSelected, style: label),
              for (final option in draft.soldOptions())
                _SelectedRow(option: option),
              for (final short in draft.short)
                _Warning(
                  text: english
                      ? chooseMoreEnglish(
                          short.group.resource.name,
                          minimum: short.minimum,
                          picked: short.picked,
                        )
                      : l10n.itemChooseMore(
                          short.group.resource.name,
                          short.shortBy,
                        ),
                ),
            ],
          ),
        ),
        // `.k50-rf`: a 1.5 rule, padded 16 20 20, the rows 12 apart. The
        // keycap's lip takes 4 of the bottom 20.
        Container(height: 1.5, color: _paneLine),
        Padding(
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      l10n.itemQuantity,
                      style: tokens.text.sm.bold.copyWith(color: c.ink),
                    ),
                  ),
                  PosStepper(
                    value: draft.quantity,
                    label: item.name,
                    large: true,
                    onChanged: (value) => onChanged(draft.withQuantity(value)),
                  ),
                ],
              ),
              SizedBox(height: tokens.space.x3),
              Row(
                children: [
                  // `.k08-addrow` (b32): the trash, then the commit.
                  if (draft.isEdit) ...[
                    TrashButton(
                      label: l10n.itemRemove(item.name),
                      size: 56,
                      onTap: () =>
                          Navigator.of(context)
                              .pop((draft: draft, remove: true)),
                    ),
                    SizedBox(width: tokens.space.x2),
                  ],
                  Expanded(
                    child: PosButton(
                      label: draft.isEdit
                          ? l10n.itemUpdate(formatRinggit(draft.lineTotal))
                          : l10n.itemAdd(formatRinggit(draft.lineTotal)),
                      size: PosButtonSize.lg,
                      variant: PosButtonVariant.primary,
                      keycap: true,
                      expand: true,
                      // Beside the trash the label needs the room: at 24
                      // its price is cut off.
                      padding: draft.isEdit ? 16 : null,
                      onPressed: draft.canCommit
                          ? () =>
                                Navigator.of(context)
                                    .pop((draft: draft, remove: false))
                          : null,
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _SelectedRow extends StatelessWidget {
  const new({required this.option});

  final SoldOption option;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final count = option.quantity > 1 ? '${option.quantity}× ' : '';
    // `.k50-sr`: 16 semibold, 8 above it.
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Row(
        children: [
          Icon(LucideIcons.check, size: 16, color: c.positive),
          SizedBox(width: tokens.space.x2),
          Expanded(
            child: Text(
              '$count${option.name}',
              style: tokens.text.sm.copyWith(
                color: c.ink,
                fontWeight: FontWeight.w600,
                height: 1.45,
                leadingDistribution: TextLeadingDistribution.even,
              ),
            ),
          ),
          Text(
            option.charge == Money.zero
                ? context.l10n.itemIncluded
                : '+${formatRinggit(option.charge)}',
            style: tokens.text.xs.copyWith(
              color: c.inkSubtle,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _Warning extends StatelessWidget {
  const new({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Padding(
      padding: const EdgeInsets.only(top: 8),
      child: Row(
        children: [
          Icon(LucideIcons.triangleAlert, size: 16, color: c.attentionInk),
          SizedBox(width: tokens.space.x2),
          Expanded(
            child: Text(
              text,
              style: tokens.text.sm.bold.copyWith(
                color: c.attentionInk,
                height: 1.45,
                leadingDistribution: TextLeadingDistribution.even,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
