import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';

/// "Pick a table" (b29, `p80-pick`): the free tables by area, for a takeaway
/// ticket turned dine-in. [items] on the ticket go to the one picked.
/// Answers its ID; null when cancelled.
Future<String?> showPickTableDialog(
  BuildContext context, {
  required int items,
}) => showPosDialog<String>(
  context: context,
  builder: (_) => PickTableDialog(items: items),
);

class PickTableDialog extends ConsumerWidget {
  const new({required this.items, super.key});

  final int items;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final free = [
      for (final area in ref.watch(floorViewProvider)?.areas ?? <FloorArea>[])
        if ([
              for (final table in area.tables)
                if (table.isFree) table,
            ]
            case final tables when tables.isNotEmpty)
          (area: area, tables: tables),
    ];
    return PosDialog(
      title: l10n.tablesPickTitle,
      subtitle: items > 0 ? l10n.tablesPickItems(items) : l10n.tablesPickFree,
      body: free.isEmpty
          ? const _NoneFree()
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, (:area, :tables)) in free.indexed) ...[
                  if (index > 0) const SizedBox(height: 32),
                  _Area(name: area.name, tables: tables),
                ],
              ],
            ),
      actions: [
        PosButton(
          label: l10n.actionCancel,
          variant: PosButtonVariant.tonal,
          padding: 24,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}

/// An area's name over its free tables, four across.
class _Area extends StatelessWidget {
  const new({required this.name, required this.tables});

  final String name;
  final List<FloorTableView> tables;

  static const _across = 4;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          header: true,
          child: Text(
            name,
            style: tokens.text.xs.bold.body.copyWith(
              color: tokens.colors.inkSubtle,
            ),
          ),
        ),
        for (var i = 0; i < tables.length; i += _across)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Row(
              children: [
                for (var j = i; j < i + _across; j++) ...[
                  if (j > i) const SizedBox(width: 8),
                  Expanded(
                    child: j < tables.length
                        ? _TableButton(table: tables[j])
                        : const SizedBox.shrink(),
                  ),
                ],
              ],
            ),
          ),
      ],
    );
  }
}

/// A free table (`.k80-tb`): its name and seats; a tap picks it.
class _TableButton extends StatelessWidget {
  const new({required this.table});

  final FloorTableView table;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    return Semantics(
      button: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => Navigator.of(context).pop(table.id),
        child: Container(
          height: 56,
          decoration: BoxDecoration(
            color: c.surface,
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: const Color(0xFFE2E6F0)),
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(
                table.name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tokens.text.md.heavy.body.copyWith(color: c.ink),
              ),
              Text(
                context.l10n.tablesSeats(table.seats),
                style: tokens.text.xs.body.copyWith(
                  color: c.inkSubtle,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Every table seated: what to do instead.
class _NoneFree extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    return Padding(
      padding: EdgeInsets.symmetric(vertical: tokens.space.x6),
      child: Column(
        children: [
          Text(
            l10n.tablesPickNoneTitle,
            textAlign: TextAlign.center,
            style: tokens.text.md.heavy.body.copyWith(color: c.ink),
          ),
          SizedBox(height: tokens.space.x2),
          Text(
            l10n.tablesPickNoneBody,
            textAlign: TextAlign.center,
            style: tokens.text.sm.body.copyWith(
              color: c.inkSubtle,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}
