import 'dart:math' as math;

import 'package:flutter/widgets.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_switch.dart';
import 'package:pos_terminal/core/widgets/scroll_fade.dart';
import 'package:pos_terminal/features/availability/domain/item_availability.dart';
import 'package:pos_terminal/features/availability/domain/sale_channel.dart';
import 'package:pos_terminal/features/availability/ui/availability_words.dart';
import 'package:pos_terminal/features/order/ui/menu_tile.dart';

/// The availability dialog's table (f14): its heads stay while the rows
/// scroll. A row is an item with a switch for each channel, and a button for
/// all of them. [offline], switches and buttons are at half strength and
/// take no taps; an item being saved only takes none.
class AvailabilityTable extends StatelessWidget {
  const new({
    required this.rows,
    required this.channels,
    required this.offline,
    required this.onSwitch,
    required this.onSetAll,
    super.key,
  });

  final List<AvailabilityRow> rows;
  final List<SaleChannel> channels;
  final bool offline;
  final void Function(
    AvailabilityRow row,
    SaleChannel channel, {
    required bool on,
  })
  onSwitch;
  final void Function(AvailabilityRow row, {required bool on}) onSetAll;

  @override
  Widget build(BuildContext context) {
    final columns = _Columns.of(context, channels);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Heads(channels: channels, columns: columns),
        Expanded(
          child: ScrollFade(
            shadow: true,
            extent: 24,
            child: ListView.builder(
              padding: EdgeInsets.zero,
              itemCount: rows.length,
              itemBuilder: (context, i) => _Row(
                key: ValueKey('availability-${rows[i].item.id}'),
                row: rows[i],
                columns: columns,
                last: i == rows.length - 1,
                offline: offline,
                onSwitch: (channel, {required on}) =>
                    onSwitch(rows[i], channel, on: on),
                onSetAll: ({required on}) => onSetAll(rows[i], on: on),
              ),
            ),
          ),
        ),
      ],
    );
  }
}

TextStyle _headStyle(PosTokens tokens) =>
    tokens.text.xs.bold.body.copyWith(color: tokens.colors.inkSubtle);

/// The columns' widths: f14's, or wider where the language's head or button
/// needs it. The item's name takes the rest.
@immutable
class _Columns {
  const new({required this.channels, required this.action});

  factory of(BuildContext context, List<SaleChannel> channels) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final scaler = MediaQuery.textScalerOf(context);
    double width(String text, TextStyle style) {
      final painter = TextPainter(
        text: TextSpan(text: text, style: style),
        textDirection: TextDirection.ltr,
        textScaler: scaler,
        maxLines: 1,
      )..layout();
      final width = painter.width.ceilToDouble();
      painter.dispose();
      return width;
    }

    final button = math.max(
      width(l10n.availabilityMarkSoldOut, tokens.text.sm.bold),
      width(l10n.availabilityMarkAvailable, tokens.text.sm.bold),
    );
    return _Columns(
      channels: {
        for (final channel in channels)
          channel: math.max(
            switch (channel) {
              SaleChannel.pos || SaleChannel.kiosk => 78,
              SaleChannel.miniProgram => 119,
              SaleChannel.mobileApp => 106,
            },
            width(l10n.saleChannel(channel), _headStyle(tokens)) +
                // Both paddings and the 1 px line the head draws beside it.
                2 * side +
                1,
          ),
      },
      // The button's own padding and border, and the cell's.
      action: math.max(173, button + 2 * 14 + 4 + 2 * side),
    );
  }

  /// A cell's padding at each side.
  static const side = 12.0;
  static const category = 144.0;

  final Map<SaleChannel, double> channels;
  final double action;
}

class _Heads extends StatelessWidget {
  const new({required this.channels, required this.columns});

  final List<SaleChannel> channels;
  final _Columns columns;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final line = tokens.colors.line;
    Widget head(String text, {bool centred = false}) => Row(
      children: [
        Expanded(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: _Columns.side),
            child: Text(
              text,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              textAlign: centred ? TextAlign.center : TextAlign.start,
              style: _headStyle(tokens),
            ),
          ),
        ),
        SizedBox(width: 1, height: 20, child: ColoredBox(color: line)),
      ],
    );

    return Container(
      height: 44,
      decoration: BoxDecoration(
        border: Border(bottom: BorderSide(color: line, width: 1.5)),
      ),
      child: Row(
        children: [
          Expanded(child: head(l10n.availabilityItem)),
          SizedBox(
            width: _Columns.category,
            child: head(l10n.availabilityCategory),
          ),
          for (final channel in channels)
            SizedBox(
              width: columns.channels[channel],
              child: head(l10n.saleChannel(channel), centred: true),
            ),
          SizedBox(width: columns.action),
        ],
      ),
    );
  }
}

class _Row extends StatelessWidget {
  const new({
    required this.row,
    required this.columns,
    required this.last,
    required this.offline,
    required this.onSwitch,
    required this.onSetAll,
    super.key,
  });

  final AvailabilityRow row;
  final _Columns columns;
  final bool last;
  final bool offline;
  final void Function(SaleChannel channel, {required bool on}) onSwitch;
  final void Function({required bool on}) onSetAll;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final item = row.item;
    final takesTaps = !offline && !row.saving;
    final everywhere = row.onEverywhere;

    return Container(
      constraints: const BoxConstraints(minHeight: 57),
      decoration: last
          ? null
          : BoxDecoration(
              border: Border(bottom: BorderSide(color: c.lineSoft)),
            ),
      child: Row(
        children: [
          Expanded(
            child: Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: _Columns.side,
                vertical: 8,
              ),
              child: Row(
                spacing: 12,
                children: [
                  ItemPhoto(
                    item: item,
                    size: 44,
                    height: 32,
                    radius: 6,
                    placeholder: const _NoPhoto(),
                  ),
                  Expanded(
                    // In full, however long: it is how to tell two apart.
                    child: Text(
                      item.name,
                      style: tokens.text.sm.bold.body.copyWith(color: c.ink),
                    ),
                  ),
                ],
              ),
            ),
          ),
          SizedBox(
            width: _Columns.category,
            child: Padding(
              padding: const EdgeInsets.symmetric(
                horizontal: _Columns.side,
                vertical: 8,
              ),
              child: Text(
                row.categoryName,
                style: tokens.text.sm.body.copyWith(
                  color: c.inkSubtle,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ),
          for (final MapEntry(key: channel, value: on) in row.channels.entries)
            SizedBox(
              width: columns.channels[channel],
              child: Center(
                child: _ChannelSwitch(
                  on: on,
                  label: l10n.availabilitySwitch(
                    item.name,
                    l10n.saleChannel(channel),
                  ),
                  dimmed: offline,
                  onChanged: takesTaps
                      ? (on) => onSwitch(channel, on: on)
                      : null,
                ),
              ),
            ),
          SizedBox(
            width: columns.action,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: _Columns.side),
              child: Align(
                alignment: Alignment.centerRight,
                // A button fills its width; this one is as wide as its label.
                child: IntrinsicWidth(
                  child: PosButton(
                    label: everywhere
                        ? l10n.availabilityMarkSoldOut
                        : l10n.availabilityMarkAvailable,
                    size: PosButtonSize.sm,
                    disabledOpacity: offline ? .5 : 1,
                    onPressed: takesTaps
                        ? () => onSetAll(on: !everywhere)
                        : null,
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// A [PosSwitch] with the prototype's 64×40 tap area.
class _ChannelSwitch extends StatelessWidget {
  const new({
    required this.on,
    required this.label,
    required this.dimmed,
    required this.onChanged,
  });

  final bool on;
  final String label;
  final bool dimmed;
  final ValueChanged<bool>? onChanged;

  @override
  Widget build(BuildContext context) {
    final onChanged = this.onChanged;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      // The switch says it all to a screen reader.
      excludeFromSemantics: true,
      onTap: onChanged == null ? null : () => onChanged(!on),
      child: SizedBox(
        width: 64,
        height: 40,
        child: Center(
          child: Opacity(
            opacity: dimmed ? .5 : 1,
            child: PosSwitch(value: on, label: label, onChanged: onChanged),
          ),
        ),
      ),
    );
  }
}

class _NoPhoto extends StatelessWidget {
  const new();

  @override
  Widget build(BuildContext context) {
    final c = PosTokens.of(context).colors;
    return Container(
      width: 44,
      height: 32,
      decoration: BoxDecoration(
        color: c.surfaceTonal,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Icon(LucideIcons.soup, size: 18, color: c.inkSubtle),
    );
  }
}
