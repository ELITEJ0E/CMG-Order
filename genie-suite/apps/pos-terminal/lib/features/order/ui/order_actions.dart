import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/core/time/clock_format.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/loaded_catalog.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/item_options_sheet.dart';
import 'package:pos_terminal/features/order/ui/line_flash.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// What the Order screen's controls do: each runs a ticket action and
/// says how it went in a toast.

/// The outlet's wall-clock time, as the menu's dayparts read it.
DateTime menuNow(WidgetRef ref) =>
    ref.read(wallClockProvider).value ?? ref.read(clockProvider)();

/// Why a ticket's command was refused, in a toast: for `training_mode`,
/// "End training first." while the till is in [training] (a real order),
/// else "Training has just ended. Try again."; for any other, "That change
/// wasn't made".
String ticketRefused(
  AppLocalizations l10n,
  String code, {
  required bool training,
}) => code == RejectionCode.trainingMode.value
    ? trainingRefused(l10n, training: training)
    : l10n.orderRefused(code);

/// Runs [action] on [source]'s ticket. A refusal is a failure toast ("That
/// change wasn't made"; "End training first." for a real order in training)
/// and answers null; the record is as it was. A practice action whose
/// session ended under it says nothing: the end of training does.
Future<T?> runTicketAction<T>(
  BuildContext context,
  Future<T> Function(TicketController ticket) action, {
  required TicketSource source,
}) => _TicketRunner.of(context, source).run(action);

/// What a ticket action and its toast need, taken from a live context
/// before any await: the control that started it (a removed line, a closed
/// sheet) may be gone by the time it answers, or when the cashier taps
/// Undo.
final class _TicketRunner {
  new _(this._l10n, this._container, this._source);

  factory of(BuildContext context, TicketSource source) => _TicketRunner._(
    context.l10n,
    ProviderScope.containerOf(context, listen: false),
    source,
  );

  final AppLocalizations _l10n;
  final ProviderContainer _container;
  final TicketSource _source;

  Future<T?> run<T>(Future<T> Function(TicketController ticket) action) async {
    final book = _book;
    try {
      return await action(
        _container.read(ticketControllerProvider(_source).notifier),
      );
    } on CommandRejected catch (refused) {
      if (practiceEndedUnder(book, refused)) return null;
      _container
          .read(toastsProvider.notifier)
          .show(
            ticketRefused(
              _l10n,
              refused.code,
              training: _container.read(trainingModeProvider),
            ),
            tone: ToastTone.failure,
          );
      return null;
    }
  }

  /// The training session of the book the ticket works on now; null for
  /// the outlet's.
  String? get _book => _container.read(orderBookProvider)?.trainingSessionId;

  /// [text] in a toast; with [undo], its Undo reverses that change. Once
  /// the mode has changed, the Undo does nothing: its order left with the
  /// mode (check-T16a finding 1).
  void toast(
    String Function(AppLocalizations l10n) text, {
    ToastTone tone = ToastTone.neutral,
    Undo? undo,
  }) {
    final book = _book;
    _container
        .read(toastsProvider.notifier)
        .show(
          text(_l10n),
          tone: tone,
          action: undo == null
              ? null
              : ToastAction(
                  label: _l10n.toastUndo,
                  onPressed: () {
                    if (_book != book) return;
                    unawaited(run((t) => t.undo(undo)));
                  },
                ),
        );
  }

  /// "Spicy Chicken Combo added (RM 26.80)", with Undo; the line it made
  /// or merged into flashes.
  void added(String name, Money price, UndoAdd undo) {
    flash(undo.lineId);
    toast(
      (l10n) => l10n.orderItemAdded(name, formatRinggit(price)),
      undo: undo,
    );
  }

  /// Tints [lineId] for a moment and scrolls it into view.
  void flash(String lineId) =>
      _container.read(lineFlashProvider.notifier).flash(lineId);

  Future<void> remove(String lineId) async {
    final undo = await run((ticket) => ticket.removeLine(lineId));
    if (undo != null) {
      toast((l10n) => l10n.orderItemRemoved(undo.line.name), undo: undo);
    }
  }
}

/// A tap on a menu tile: an item that can't be sold now says why; one with
/// no choice to make goes on the ticket at once (with Undo); any other
/// opens the item options sheet. Once a payment is held the items are fixed,
/// and it says so.
Future<void> tapMenuItem(
  BuildContext context,
  WidgetRef ref,
  Menu menu,
  api.CatalogItemResource item, {
  required TicketSource source,
}) async {
  if (_itemsFixed(context, ref, source)) return;
  final l10n = context.l10n;
  final toasts = ref.read(toastsProvider.notifier);
  final now = menuNow(ref);
  switch (menu.availability(item, now)) {
    case SoldOut():
      final other = menu.alternativeTo(item, now);
      toasts.show(
        other == null
            ? l10n.orderSoldOutAlone(item.name)
            : l10n.orderSoldOutTry(item.name, other.name),
      );
      return;
    case OutsideDaypart(:final name, :final starts, :final ends):
      toasts.show(
        l10n.orderServedDuring(
          item.name,
          name,
          formatHours(starts, ends, Localizations.localeOf(context)),
        ),
      );
      return;
    case Available():
  }

  final draft = ItemOptionsDraft.forNew(
    menu.catalog,
    item,
    atTable: source is TableTicket,
  );
  if (menu.quickAdds(item)) {
    final runner = _TicketRunner.of(context, source);
    final price = draft.unitPrice;
    final undo = await runner.run((ticket) => ticket.quickAdd(item));
    if (undo != null) runner.added(item.name, price, undo);
    return;
  }
  if (!context.mounted) return;
  await openItemSheet(context, draft, source: source);
}

/// Whether [source]'s order holds a payment, which fixes its items: then
/// says so in a toast.
bool _itemsFixed(BuildContext context, WidgetRef ref, TicketSource source) {
  if (!ref.read(ticketControllerProvider(source)).holdsPayment) return false;
  ref.read(toastsProvider.notifier).show(context.l10n.orderItemsFixed);
  return true;
}

/// Opens the item options sheet on [draft] and does what it closed with:
/// adds the line (with Undo), updates the edited line ("Item updated"), or
/// removes it (with Undo).
Future<void> openItemSheet(
  BuildContext context,
  ItemOptionsDraft draft, {
  required TicketSource source,
}) async {
  final runner = _TicketRunner.of(context, source);
  final result = await showItemOptionsSheet(context, draft);
  if (result == null) return;
  final made = result.draft;
  final lineId = made.lineId;
  if (lineId == null) {
    final undo = await runner.run((ticket) => ticket.addLine(made.item, made));
    if (undo != null) runner.added(made.item.name, made.lineTotal, undo);
  } else if (result.remove) {
    await runner.remove(lineId);
  } else {
    final done = await runner.run((ticket) async {
      await ticket.replaceLine(lineId, made);
      return true;
    });
    if (done ?? false) {
      runner
        ..flash(lineId)
        ..toast((l10n) => l10n.orderItemUpdated, tone: ToastTone.success);
    }
  }
}

/// Takes [lineId] off the ticket, with Undo.
Future<void> removeTicketLine(
  BuildContext context,
  String lineId, {
  required TicketSource source,
}) => _TicketRunner.of(context, source).remove(lineId);

/// Opens [line] in the item options sheet, to change it. A line whose
/// item has left the menu can't be edited (its stepper and trash still
/// work).
Future<void> editTicketLine(
  BuildContext context,
  WidgetRef ref,
  OrderLine line, {
  required TicketSource source,
}) async {
  if (_itemsFixed(context, ref, source)) return;
  final catalog = await ref.loadedCatalog();
  if (!context.mounted) return;
  final draft = catalog == null
      ? null
      : ItemOptionsDraft.forLine(catalog, line, atTable: source is TableTicket);
  if (draft == null) return;
  await openItemSheet(context, draft, source: source);
}

/// Sends the new items on [source]'s ticket to the kitchen (slice T9 call
/// 8), then shows the floor with "Sent to kitchen for Table T3" over it. A
/// refusal stays on the ticket.
Future<void> sendTableTicket(
  BuildContext context,
  WidgetRef ref,
  TableTicket source,
) async {
  // Read before the send: the ticket redraws, and the button that started
  // this goes, as soon as the round is recorded.
  final router = GoRouter.of(context);
  final toasts = ref.read(toastsProvider.notifier);
  final placement = floorToastPlacement(context);
  final l10n = context.l10n;
  final table = l10n.tableTitle(ref.read(floorViewProvider), source.tableId);
  final units = await runTicketAction(
    context,
    (ticket) => ticket.send(),
    source: source,
  );
  if (units == null || units == 0) return;
  router.goNamed('tables');
  toasts.show(
    l10n.tableTicketSent(table),
    tone: ToastTone.success,
    placement: placement,
  );
}

/// Prints the bill of [source]'s table (slice T9 call 12): the floor shows
/// it as Bill until the bill changes.
Future<void> printTableBill(
  BuildContext context,
  WidgetRef ref,
  TableTicket source,
) async {
  final toasts = ref.read(toastsProvider.notifier);
  final l10n = context.l10n;
  final table = l10n.tableTitle(ref.read(floorViewProvider), source.tableId);
  final done = await runTicketAction(context, (ticket) async {
    await ticket.printBill();
    return true;
  }, source: source);
  if (done ?? false) toasts.show(l10n.tableTicketBillPrinted(table));
}
