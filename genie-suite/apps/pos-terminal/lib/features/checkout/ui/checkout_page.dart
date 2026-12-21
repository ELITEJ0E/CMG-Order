import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_bill.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_console.dart';
import 'package:pos_terminal/features/checkout/ui/discard_checks_dialog.dart';
import 'package:pos_terminal/features/checkout/ui/paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/part_details.dart';
import 'package:pos_terminal/features/checkout/ui/part_paid_card.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/training_mode.dart';
import 'package:pos_terminal/features/shell/ui/training_flows.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/tables/domain/floor.dart';
import 'package:pos_terminal/features/tables/ui/floor_toast.dart';
import 'package:pos_terminal/features/tables/ui/tables_words.dart';

/// Checkout (e01): the bill on the left, 408 wide, and the payment console
/// on the right, on the pool, with no navigation (`.k60-co`).
///
/// The page watches order [orderId] from the store. If it leaves the open
/// state while no payment of this page is on its way (another device
/// cancelled or paid it), the page goes back to the Order screen and says
/// so. A payment shows the Paid card with the order the payment returned;
/// its choice finishes, back on the Order screen with the next order. A
/// payment that leaves the order open paid a part of a split bill (T10): its
/// own card shows, and the page stays for the next part.
///
/// A table's order (e34) goes back to the table's ticket, and leaves or
/// finishes on the floor, the table free.
class CheckoutPage extends ConsumerStatefulWidget {
  const new({required this.orderId, super.key});

  final String orderId;

  /// The bill's width (`grid-template-columns: 408px 1fr`).
  static const billWidth = 408.0;

  @override
  ConsumerState<CheckoutPage> createState() => _CheckoutPageState();
}

class _CheckoutPageState extends ConsumerState<CheckoutPage> {
  final GlobalKey _console = GlobalKey();

  /// Whether the focus is in the console, so that the keyboard is its own.
  bool _typing = false;

  /// The order as it was when the payment was sent: the page keeps showing
  /// it under the Paid card (e15), and never leaves for it. Under a split
  /// part's card it is the order the payment returned (e23).
  OrderDocument? _paying;
  bool _left = false;

  /// The split this page drops itself (Back to full bill): no news.
  String? _leftSplit;

  CheckoutController get _checkout =>
      ref.read(checkoutControllerProvider(widget.orderId).notifier);

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final orderId = widget.orderId;
    ref
      ..listen(connectionMonitorProvider, (_, next) {
        if (next is ConnectionOffline) {
          ref
              .read(checkoutControllerProvider(orderId).notifier)
              .connectionLost();
        }
      })
      ..listen(bookOrderProvider(orderId), (previous, next) {
        if (!next.hasValue || _paying != null) return;
        final order = next.value;
        if (order == null || order.status != OrderStatus.open) {
          _leave(order ?? previous?.value);
          return;
        }
        _followSplit(previous?.value, order);
      });
    final order = _paying ?? ref.watch(bookOrderProvider(orderId)).value;
    final catalog = ref.watch(catalogProvider).value;

    return ColoredBox(
      color: tokens.colors.background,
      child: order == null || catalog == null
          ? const SizedBox.expand()
          : CheckoutScope(
              toast: _toast,
              pay: _pay,
              openSplit: _openSplit,
              continueToPay: _continueToPay,
              leaveSplit: _leaveSplit,
              complete: _complete,
              refund: _refund,
              paid: _paying != null,
              child: Padding(
                padding: EdgeInsets.all(tokens.space.x4),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    SizedBox(
                      width: CheckoutPage.billWidth,
                      child: CheckoutBill(order: order, catalog: catalog),
                    ),
                    SizedBox(width: tokens.space.x4),
                    // The console ends above the soft keyboard (a slip's
                    // fields): its stage scrolls and the commit button stays
                    // in view. The bill may sit under the keyboard. A dialog's
                    // keyboard leaves the page under it as it is.
                    Expanded(
                      child: Padding(
                        padding: EdgeInsets.only(
                          bottom: _typing
                              ? MediaQuery.viewInsetsOf(context).bottom
                              : 0,
                        ),
                        child: Focus(
                          canRequestFocus: false,
                          skipTraversal: true,
                          onFocusChange: (typing) =>
                              setState(() => _typing = typing),
                          child: KeyedSubtree(
                            key: _console,
                            child: CheckoutConsole(
                              order: order,
                              catalog: catalog,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
    );
  }

  /// [text] in a toast centred over the console, 104 above the screen's
  /// foot, so it sits over the keypad and above the commit (e20).
  void _toast(
    String text, {
    ToastTone tone = ToastTone.neutral,
    ToastAction? action,
  }) {
    final box = _console.currentContext?.findRenderObject() as RenderBox?;
    ToastPlacement? placement;
    if (box != null && box.hasSize && mounted) {
      final rect = box.localToGlobal(Offset.zero) & box.size;
      final screen = MediaQuery.sizeOf(context).height;
      // The console stops 16 above the screen's foot; e20 measures the
      // toast's foot 101 above it, 85 above the console's.
      placement = (centerX: rect.center.dx, bottom: screen - rect.bottom + 85);
    }
    ref
        .read(toastsProvider.notifier)
        .show(text, tone: tone, action: action, placement: placement);
  }

  /// Leaves for good, [order] (as last seen) no longer open: a table's to
  /// the floor, since its ticket would be empty.
  void _leave(OrderDocument? order) {
    if (_left || !mounted) return;
    _left = true;
    // A dialog open over Checkout goes first: going back would close it and
    // stay here.
    Navigator.of(
      context,
      rootNavigator: true,
    ).popUntil((route) => route is! PopupRoute);
    final atTable = order?.tableId != null;
    // An order of the other mode left with the mode (T16b call 3): nothing
    // went wrong with it, and the end of training says what happened.
    if (order != null && !_leftWithMode(order)) {
      ref
          .read(toastsProvider.notifier)
          .show(
            context.l10n.orderGone(order.displayNumber),
            placement: atTable ? floorToastPlacement(context) : null,
          );
    }
    if (atTable) {
      context.goNamed('tables');
    } else {
      _back(context, order);
    }
  }

  /// Follows the order from [before] to [now]. A change that dropped its
  /// split is said once, unless a set-up is open, which reckons again and
  /// stays. Another till's first payment ends that set-up: it must not come
  /// back when the payment is refunded. With another payer's turn, nothing
  /// typed for the last is kept.
  void _followSplit(OrderDocument? before, OrderDocument now) {
    final dropped = before?.split;
    final state = ref.read(checkoutControllerProvider(widget.orderId));
    if (dropped != null &&
        now.split == null &&
        dropped.id != _leftSplit &&
        state.setup == null) {
      _toast(context.l10n.splitRemoved);
    }
    if (state.setup != null) {
      if (before != null && !before.holdsPayment && now.holdsPayment) {
        _checkout.dropSetup();
      } else {
        _checkout.pruneSetup(now);
      }
    }
    final payer = before == null ? null : CheckoutStage.of(before, state).payer;
    final next = CheckoutStage.of(now, state).payer;
    if (payer != null && next != null && payer != next) {
      _checkout.payerChanged();
    }
  }

  OrderDocument? get _order =>
      ref.read(bookOrderProvider(widget.orderId)).value;

  bool _leftWithMode(OrderDocument order) => leftWithMode(ref, order);

  /// Split bill. A bill that can't give 2 guests a sen each stays whole.
  void _openSplit() {
    final total = _order?.bill.total;
    if (total == null) return;
    if (total.sen < SplitSetup.minGuests) {
      _toast(
        context.l10n.splitTooSmall(formatRinggit(total), SplitSetup.minGuests),
      );
      return;
    }
    _checkout.openSplit();
  }

  /// A refusal's toast, by the mode of now.
  String _refused(AppLocalizations l10n, String code) =>
      ticketRefused(l10n, code, training: ref.read(trainingModeProvider));

  /// A refused refund's toast: another till paid it back first, or as any
  /// other refusal.
  String _refundRefused(AppLocalizations l10n, String code) =>
      code == RejectionCode.refundExceedsPaid.value ||
          code == RejectionCode.paymentNotFound.value
      ? l10n.splitRefundGone
      : _refused(l10n, code);

  /// Runs an action of the console, with a toast when the order refused it
  /// ([refused] words its code) or has changed since it was shown; null then,
  /// and nothing was sent. No toast when it was practice and training ended
  /// under it: the end says so, and leaves Checkout.
  Future<T?> _run<T>(
    Future<T?> Function() action, {
    String Function(AppLocalizations l10n, String code)? refused,
  }) async {
    final l10n = context.l10n;
    refused ??= _refused;
    final book = ref.read(orderBookProvider)?.trainingSessionId;
    try {
      return await action();
    } on CommandRejected catch (refusal) {
      if (practiceEndedUnder(book, refusal)) return null;
      if (mounted) {
        _toast(refused(l10n, refusal.code), tone: ToastTone.failure);
      }
    } on PartChanged {
      if (mounted) _toast(l10n.splitPartChanged, tone: ToastTone.failure);
    }
    return null;
  }

  Future<void> _continueToPay() async {
    final order = _order;
    final catalog = ref.read(catalogProvider).value;
    if (order == null || catalog == null) return;
    final l10n = context.l10n;
    final mode = ref
        .read(checkoutControllerProvider(widget.orderId))
        .setup
        ?.mode;
    final parts = await _run(
      () => _checkout.continueToPay(order, catalog.charges),
    );
    if (parts != null && mode == SplitMode.item && mounted) {
      _toast(l10n.splitDone(parts), tone: ToastTone.success);
    }
  }

  /// Back to full bill; checks that hold something are asked about first.
  Future<void> _leaveSplit() async {
    final setup = ref.read(checkoutControllerProvider(widget.orderId)).setup;
    if (setup != null &&
        setup.mode == SplitMode.item &&
        setup.checks.filled.isNotEmpty) {
      final discard = await showDiscardChecksDialog(context);
      if (!discard || !mounted) return;
    }
    final order = _order;
    if (order == null) return;
    _leftSplit = order.split?.id;
    final left = await _run(() async {
      await _checkout.leaveSplit(order);
      return true;
    });
    // Refused, it is still the order's: its end would be news again.
    if (left == null) _leftSplit = null;
  }

  /// Sends the open tab's payment.
  Future<void> _pay(CashDue due) => _take(() => _checkout.commit(due));

  /// Completes an order already paid in full.
  Future<void> _complete() => _take(_checkout.complete);

  /// Pays [payment] of a part back, for a reason and with a manager's PIN.
  /// The page follows the order meanwhile: gone, it closes the approval and
  /// leaves.
  Future<void> _refund(Payment payment) async {
    final order = _order;
    if (order == null || _paying != null) return;
    final l10n = context.l10n;
    final refunded = await approvePartRefund(
      context,
      ref,
      order,
      payment,
      refund: (reason, approval) async => mounted
          ? await _run(
              () =>
                  _checkout.refund(payment, reason: reason, approval: approval),
              refused: _refundRefused,
            )
          : null,
      refused: (code) => _refundRefused(l10n, code),
      onNoReasons: () => _toast(l10n.drawerNoReasons),
    );
    if (refunded == null || !mounted) return;
    _toast(
      l10n.splitRefundDone(formatRinggit(PaymentDraft.leftOf(refunded))),
      tone: ToastTone.success,
    );
  }

  /// Runs [send], the page frozen on the order as it was. Still open after
  /// it, a part was paid: the page stays for the next one. Completed, it
  /// shows the Paid card, and its choice finishes back on the Order screen,
  /// or on the floor for a table's order.
  Future<void> _take(Future<OrderDocument?> Function() send) async {
    final order = _order;
    if (order == null || _paying != null) return;
    setState(() => _paying = order);
    final l10n = context.l10n;
    final paid = await _run(send);
    if (!mounted) return;
    if (paid == null) {
      _resume();
      return;
    }
    // Training ended while a practice payment was on its way: its card
    // would show on the real till (check-T16a finding 2). The end leaves
    // Checkout.
    if (_leftWithMode(paid)) {
      _left = true;
      return;
    }
    if (paid.status == OrderStatus.open) {
      await _partPaid(paid);
      return;
    }
    final said = await showPaidCard(context, ref, paid);
    if (!mounted) return;
    _left = true;
    // Closed by the end of training: the end leaves Checkout.
    if (_leftWithMode(paid)) return;
    final toasts = ref.read(toastsProvider.notifier);
    if (paid.tableId case final tableId?) {
      final table = l10n.tableTitle(ref.read(floorViewProvider), tableId);
      final placement = floorToastPlacement(context);
      context.goNamed('tables');
      toasts.show(
        l10n.paidFinishedTable(said, table),
        tone: ToastTone.success,
        placement: placement,
      );
      return;
    }
    final next = ref
        .read(ticketControllerProvider(const TakeawayTicket()))
        .displayNumber;
    _back(context, paid);
    toasts.show(l10n.paidFinished(said, next), tone: ToastTone.success);
  }

  /// The card of the part [paid]'s last payment paid, over the next part;
  /// then the page goes on with that one.
  Future<void> _partPaid(OrderDocument paid) async {
    setState(() => _paying = paid);
    final l10n = context.l10n;
    final payment = paid.payments.last;
    final view = SplitView.of(paid);
    final next = switch (view) {
      null => null,
      SplitView(split: OrderSplit(mode: SplitMode.amount)) =>
        view.parts.length + 1,
      _ => view.next()?.number,
    };
    await showPartPaidCard(
      context,
      ref,
      paid,
      payment: payment,
      name: l10n.paymentName(paid, payment),
      next: next == null ? null : l10n.partName(view!.split.mode, next),
    );
    if (!mounted || _leftWithMode(paid)) return;
    _checkout.nextPart();
    _resume();
  }

  /// The payment did not go, or a part's card closed: the page follows the
  /// store again, and leaves if the order is no longer open.
  void _resume() {
    if (!mounted) return;
    final sent = _paying;
    setState(() => _paying = null);
    final order = _order;
    if (order == null || order.status != OrderStatus.open) {
      _leave(order ?? sent);
    } else {
      // What changed while it was frozen.
      _followSplit(sent, order);
    }
  }
}

/// Back to the ticket [order] is on: the Order screen, or its table's.
void _back(BuildContext context, OrderDocument? order) {
  final router = GoRouter.of(context);
  if (router.canPop()) {
    router.pop();
  } else if (order?.tableId case final tableId?) {
    router.goNamed('table', pathParameters: {'tableId': tableId});
  } else {
    router.goNamed('takeaway');
  }
}

/// What Checkout's parts share: its toasts (over the console), the payment
/// and the split's steps.
class CheckoutScope extends InheritedWidget {
  const new({
    required this.toast,
    required this.pay,
    required this.openSplit,
    required this.continueToPay,
    required this.leaveSplit,
    required this.complete,
    required this.refund,
    required super.child,
    this.paid = false,
    super.key,
  });

  final void Function(String text, {ToastTone tone, ToastAction? action}) toast;
  final Future<void> Function(CashDue due) pay;
  final VoidCallback openSplit;
  final VoidCallback continueToPay;
  final VoidCallback leaveSplit;
  final VoidCallback complete;
  final Future<void> Function(Payment payment) refund;

  /// The payment went: the page is frozen under the Paid card, and the
  /// cash display says Balance (the prototype's `paid` stage).
  final bool paid;

  static CheckoutScope of(BuildContext context) =>
      context.getInheritedWidgetOfExactType<CheckoutScope>()!;

  /// Whether the order is paid, rebuilding [context] when it changes.
  static bool paidOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<CheckoutScope>()?.paid ??
      false;

  /// Leaves Checkout for [order]'s ticket.
  static void back(BuildContext context, OrderDocument order) =>
      _back(context, order);

  @override
  bool updateShouldNotify(CheckoutScope oldWidget) => paid != oldWidget.paid;
}
