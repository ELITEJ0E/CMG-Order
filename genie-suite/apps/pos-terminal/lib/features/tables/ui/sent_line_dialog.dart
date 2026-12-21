import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/time/outlet_clock.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/pos_dialog.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/order/ui/serving_option.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';
import 'package:pos_terminal/features/order/ui/void_flows.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';

/// Opens the line [lineId], already sent to the kitchen, of [source]'s
/// table (b31). Void item closes it before the manager's approval opens
/// (one overlay at a time).
Future<void> showSentLineDialog(
  BuildContext context,
  WidgetRef ref, {
  required TableTicket source,
  required String lineId,
}) async {
  final toVoid = await showPosDialog<OrderLine>(
    context: context,
    builder: (_) => SentLineDialog(source: source, lineId: lineId),
  );
  if (toVoid == null || !context.mounted) return;
  await voidSentLine(context, ref, toVoid, source: source);
}

/// A sent line (b31, 440 wide): when it went and whether it is served, its
/// serving option, and Void item. It pops with the line to void, or null.
///
/// It follows the ticket: a change made elsewhere shows, and a line that
/// left the ticket closes it. Once the order holds a payment the serving
/// option and Void item are off.
class SentLineDialog extends ConsumerStatefulWidget {
  const new({required this.source, required this.lineId, super.key});

  final TableTicket source;
  final String lineId;

  @override
  ConsumerState<SentLineDialog> createState() => _SentLineDialogState();
}

class _SentLineDialogState extends ConsumerState<SentLineDialog> {
  /// The line as last seen on the ticket: the dialog still shows it while
  /// it closes after the line left.
  ({SentRound round, OrderLine line})? _seen;

  /// A change of serving option on its way: another tap waits for it.
  bool _changing = false;

  ({SentRound round, OrderLine line})? _find(Ticket ticket) {
    for (final round in ticket.sentRounds) {
      for (final line in round.lines) {
        if (line.id == widget.lineId) return (round: round, line: line);
      }
    }
    return null;
  }

  Future<void> _setTakeaway(OrderLine line, {required bool takeaway}) async {
    if (_changing || takeaway == line.takeaway) return;
    final l10n = context.l10n;
    final toasts = ref.read(toastsProvider.notifier);
    _changing = true;
    final done = await runTicketAction(context, (ticket) async {
      await ticket.setTakeaway([line.id], takeaway: takeaway);
      return true;
    }, source: widget.source);
    _changing = false;
    if (!(done ?? false)) return;
    toasts.show(
      takeaway
          ? l10n.sentLineToTakeaway(
              l10n.sentLineTitle(line.quantity, line.name),
            )
          : l10n.sentLineToDineIn(line.name),
      tone: ToastTone.success,
    );
  }

  @override
  Widget build(BuildContext context) {
    final provider = ticketControllerProvider(widget.source);
    ref.listen(provider, (_, ticket) {
      if (_find(ticket) == null &&
          (ModalRoute.of(context)?.isCurrent ?? false)) {
        Navigator.of(context).pop();
      }
    });
    final ticket = ref.watch(provider);
    final seen = _seen = _find(ticket) ?? _seen;
    if (seen == null) return const SizedBox.shrink();
    final (:round, :line) = seen;

    final l10n = context.l10n;
    final zone = ref.watch(
      deviceSessionProvider.select((device) => device.value?.outletTimezone),
    );
    final time = formatClockTime(
      outletClock(round.round.sentAt, zone),
      Localizations.localeOf(context),
    );
    final status = round.isServed(line)
        ? l10n.sentLineServed(time)
        : l10n.sentLinePreparing(time);
    final locked = ticket.holdsPayment;

    return PosDialog(
      width: PosDialogWidth.narrow,
      title: l10n.sentLineTitle(line.quantity, line.name),
      subtitle: line.options.isEmpty
          ? status
          : l10n.sentLineWithOptions(
              status,
              [for (final option in line.options) soldOptionText(line, option)]
                  .join(', '),
            ),
      body: ServingOption(
        takeaway: line.takeaway,
        onChanged: locked
            ? null
            : (takeaway) => _setTakeaway(line, takeaway: takeaway),
      ),
      // Apart from Done, on the left. A Row, not an Align: a button fills
      // the width an Align offers.
      footerHint: Row(
        children: [
          PosButton(
            label: l10n.sentLineVoid,
            variant: PosButtonVariant.danger,
            // `.k-btn.lg`: 24 at each end.

            padding: 24,
            onPressed: locked ? null : () => Navigator.of(context).pop(line),
          ),
        ],
      ),
      actions: [
        PosButton(
          label: l10n.sentLineDone,
          variant: PosButtonVariant.primary,
          padding: 24,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}
