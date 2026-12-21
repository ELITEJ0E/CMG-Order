import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/format/money_format.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_controller.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/split_view.dart';
import 'package:pos_terminal/features/checkout/ui/amount_setup.dart';
import 'package:pos_terminal/features/checkout/ui/cash_stage.dart';
import 'package:pos_terminal/features/checkout/ui/check_board.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_parts.dart';
import 'package:pos_terminal/features/checkout/ui/equal_setup.dart';
import 'package:pos_terminal/features/checkout/ui/part_details.dart';
import 'package:pos_terminal/features/checkout/ui/part_strip.dart';
import 'package:pos_terminal/features/checkout/ui/record_stage.dart';
import 'package:pos_terminal/features/checkout/ui/split_header.dart';
import 'package:pos_terminal/features/checkout/ui/split_words.dart';
import 'package:pos_terminal/features/checkout/ui/tender_tabs.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';

/// The payment console (`.k60-con`), 16 in and 12 apart: what
/// [CheckoutStage] says. The whole bill's or a part's payment, a split being
/// set up, the next amount, or the order paid in full and still open.
class CheckoutConsole extends ConsumerWidget {
  const new({required this.order, required this.catalog, super.key});

  final OrderDocument order;
  final Catalog catalog;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final state = ref.watch(checkoutControllerProvider(order.id));
    final stage = CheckoutStage.of(order, state);
    final view = SplitView.of(order);
    final gap = SizedBox(height: tokens.space.x3);

    Future<void> details(BuildContext chip, SplitPartView part) async {
      if (state.paying) return;
      final scope = CheckoutScope.of(context);
      final box = context.findRenderObject()! as RenderBox;
      final payment = await showPartDetails(
        chip,
        order,
        part,
        within: box.localToGlobal(Offset.zero) & box.size,
      );
      // Not waited for: the details are closed.
      if (payment != null) unawaited(scope.refund(payment));
    }

    return CheckoutPanel(
      shadow: CheckoutPanel.consoleShadow,
      child: Padding(
        // The commit's 4px lip is laid out under it, out of the 16.
        padding: EdgeInsets.fromLTRB(
          tokens.space.x4,
          tokens.space.x4,
          tokens.space.x4,
          tokens.space.x3,
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            switch (stage) {
              WholeBill() => const SizedBox.shrink(),
              SetUp(:final setup) => _Header(order: order, setup: setup),
              PayPart(:final target) => PartStrip(
                view: view!,
                target: target,
                onPick: _controller(ref).pickCheck,
                onPaid: details,
                trailing: _stripAction(context, ref, state, view, target),
              ),
              EnterAmount() || Settled() =>
                view == null
                    ? const SizedBox.shrink()
                    : PartStrip(view: view, onPaid: details),
            },
            if (stage is! WholeBill && (stage is SetUp || view != null)) gap,
            Expanded(
              child: switch (stage) {
                WholeBill() => _Payment(
                  order: order,
                  catalog: catalog,
                  state: state,
                  amount: PaymentDraft.leftOf(order),
                ),
                PayPart(:final target) => _Payment(
                  order: order,
                  catalog: catalog,
                  state: state,
                  amount: target.amount,
                  target: target,
                ),
                SetUp(:final setup) => switch (setup.mode) {
                  SplitMode.equal => _equally(context, ref, state, setup),
                  SplitMode.item => _checks(context, ref, state, setup),
                  SplitMode.amount => _amount(
                    context,
                    ref,
                    state,
                    number: 1,
                    left: PaymentDraft.leftOf(order),
                  ),
                },
                EnterAmount(:final number, :final left) => _amount(
                  context,
                  ref,
                  state,
                  number: number,
                  left: left,
                ),
                Settled() => _Settled(paying: state.paying),
              },
            ),
          ],
        ),
      ),
    );
  }

  CheckoutController _controller(WidgetRef ref) =>
      ref.read(checkoutControllerProvider(order.id).notifier);

  /// What stands beside the parts: Change split until the first payment
  /// (e25), then for an equal split Pay rest as one, or the way back from it.
  Widget? _stripAction(
    BuildContext context,
    WidgetRef ref,
    CheckoutState state,
    SplitView view,
    PayTarget target,
  ) {
    final l10n = context.l10n;
    final controller = _controller(ref);
    final action = switch (view) {
      _ when !order.holdsPayment => (
        l10n.splitChange,
        () => controller.changeSplit(order),
      ),
      _ when target.number == null => (
        l10n.splitBackToGuests,
        () => controller.payRest(on: false),
      ),
      SplitView(canPayRest: true) => (
        l10n.splitPayRest,
        () => controller.payRest(on: true),
      ),
      _ => null,
    };
    if (action == null) return null;
    final (label, act) = action;
    return PosButton(
      label: label,
      size: PosButtonSize.sm,
      variant: PosButtonVariant.tonal,
      height: PartStrip.height,
      padding: 16,
      onPressed: () {
        if (!state.paying) act();
      },
    );
  }

  Widget _equally(
    BuildContext context,
    WidgetRef ref,
    CheckoutState state,
    SplitSetup setup,
  ) {
    final scope = CheckoutScope.of(context);
    return EqualSetup(
      total: order.bill.total,
      guests: setup.guests,
      onGuests: _controller(ref).setGuests,
      onContinue: state.paying ? null : scope.continueToPay,
      onTooSmall: () => scope.toast(
        context.l10n.splitTooSmall(
          formatRinggit(order.bill.total),
          setup.guests,
        ),
      ),
    );
  }

  Widget _checks(
    BuildContext context,
    WidgetRef ref,
    CheckoutState state,
    SplitSetup setup,
  ) {
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    final controller = _controller(ref);
    return CheckBoard(
      order: order,
      charges: catalog.charges,
      setup: setup,
      onMove: controller.assignPicked,
      onTakeOff: controller.takeOff,
      onAdd: controller.addCheck,
      onRemove: controller.removeCheck,
      onContinue: state.paying ? null : scope.continueToPay,
      onBlocked: (block) => scope.toast(switch (block) {
        UnitsFree(:final count) => l10n.splitItemsLeft(count),
        OneCheck() => l10n.splitTwoChecks,
        TooManyLines(:final check) => l10n.splitCheckFull(
          check + 1,
          CheckDraft.maxLines,
        ),
        TooFinelyShared(:final name) => l10n.splitTooFine(name),
        NothingToPay(:final check) => l10n.splitNothingToPay(check + 1),
      }),
    );
  }

  Widget _amount(
    BuildContext context,
    WidgetRef ref,
    CheckoutState state, {
    required int number,
    required Money left,
  }) {
    final scope = CheckoutScope.of(context);
    final controller = _controller(ref);
    return AmountSetup(
      number: number,
      left: left,
      typed: state.setup?.typed.amount,
      onKey: (key) => controller.amountKey(key, left: left),
      onBackspace: controller.amountBackspace,
      onPayRemaining: () {
        controller.chooseAmount(left);
        scope.continueToPay();
      },
      onContinue: state.paying ? null : scope.continueToPay,
    );
  }
}

/// The ways to split and Back to full bill, over a set-up.
class _Header extends ConsumerWidget {
  const new({required this.order, required this.setup});

  final OrderDocument order;
  final SplitSetup setup;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    final units = order.lines
        .where((line) => line.status != LineStatus.voided)
        .fold(0, (sum, line) => sum + line.quantity);
    final oneItem = units <= 1;
    return SplitHeader(
      mode: setup.mode,
      oneItem: oneItem,
      onMode: (mode) {
        if (mode == SplitMode.item && oneItem) {
          scope.toast(l10n.splitOneItem);
          return;
        }
        ref.read(checkoutControllerProvider(order.id).notifier).pickMode(mode);
      },
      onFullBill: scope.leaveSplit,
    );
  }
}

/// Taking [amount]: the tender tabs, the open tab's stage and its commit.
/// With a [target] it is that part of the split bill's.
class _Payment extends ConsumerWidget {
  const new({
    required this.order,
    required this.catalog,
    required this.state,
    required this.amount,
    this.target,
  });

  final OrderDocument order;
  final Catalog catalog;
  final CheckoutState state;
  final Money amount;
  final PayTarget? target;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tokens = PosTokens.of(context);
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    final controller = ref.read(checkoutControllerProvider(order.id).notifier);
    final offline = ref.watch(connectionMonitorProvider) is ConnectionOffline;
    final due = CashDue.of(amount, cashRounding: catalog.settings.cashRounding);
    final block = state.whyNot(due);
    final part = switch (target) {
      (:final mode, number: final number?, count: _, partId: _, amount: _) =>
        l10n.partName(mode, number),
      null => null,
      _ => l10n.splitTheRest,
    };

    void blocked() => scope.toast(switch (block) {
      CommitBlock.enterCash => l10n.checkoutEnterCash,
      CommitBlock.cashShort => l10n.checkoutCashShort(formatRinggit(due.due)),
      CommitBlock.pickReason => l10n.checkoutPickReason,
      CommitBlock.enterApprovalCode => l10n.checkoutEnterApprovalCode,
      CommitBlock.enterReference => l10n.checkoutEnterReference,
      null => '',
    });

    final figure = formatRinggit(amount);
    final commitLabel = switch (state.tab) {
      CheckoutTab.cash => l10n.checkoutConfirmCash,
      CheckoutTab.card => l10n.checkoutRecordCard(figure),
      CheckoutTab.duitNow => l10n.checkoutRecordDuitNow(figure),
      CheckoutTab.eWallet => l10n.checkoutRecordEWallet(figure),
      CheckoutTab.offline => l10n.checkoutRecordOffline(figure),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TenderTabs(
          selected: state.tab,
          offline: offline,
          onSelect: (tab) {
            if (offline && tab.needsNetwork) {
              scope.toast(switch (tab) {
                CheckoutTab.card => l10n.checkoutCardNeedsNetwork,
                CheckoutTab.duitNow => l10n.checkoutDuitNowNeedsNetwork,
                _ => l10n.checkoutEWalletNeedsNetwork,
              });
              return;
            }
            controller.selectTab(tab);
          },
        ),
        SizedBox(height: tokens.space.x3),
        Expanded(
          child: state.tab == CheckoutTab.cash
              ? CashStage(
                  due: due,
                  cashRounding: catalog.settings.cashRounding,
                  entry: state.cash,
                  part: part,
                  onKey: controller.key,
                  onBackspace: controller.backspace,
                  onChip: controller.chip,
                )
              : RecordStage(
                  // Each part's fields are its own: no approval code is
                  // carried to the next guest.
                  key: ValueKey((
                    state.tab,
                    state.offlineKind,
                    target?.partId,
                    target?.number,
                  )),
                  orderId: order.id,
                  catalog: catalog,
                  state: state,
                  part: part,
                ),
        ),
        SizedBox(height: tokens.space.x3),
        CommitButton(
          label: commitLabel,
          onPressed: block == null && !state.paying
              ? () => scope.pay(due)
              : null,
          onBlocked: block == null ? () {} : blocked,
        ),
      ],
    );
  }
}

/// Nothing is left to pay and the order is still open: complete it.
class _Settled extends StatelessWidget {
  const new({required this.paying});

  final bool paying;

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final c = tokens.colors;
    final l10n = context.l10n;
    final scope = CheckoutScope.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(
                l10n.splitSettled,
                textAlign: TextAlign.center,
                style: tokens.text.md.heavy.body.copyWith(color: c.ink),
              ),
              const SizedBox(height: 4),
              Text(
                l10n.splitSettledHint,
                textAlign: TextAlign.center,
                style: tokens.text.sm.body.copyWith(color: c.inkMuted),
              ),
            ],
          ),
        ),
        SizedBox(height: tokens.space.x3),
        CommitButton(
          label: l10n.splitComplete,
          onPressed: paying ? null : scope.complete,
          onBlocked: () {},
        ),
      ],
    );
  }
}
