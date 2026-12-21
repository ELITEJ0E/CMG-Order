import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/cash_setup/domain/money_entry.dart';
import 'package:pos_terminal/features/checkout/domain/cash_entry.dart';
import 'package:pos_terminal/features/checkout/domain/check_draft.dart';
import 'package:pos_terminal/features/checkout/domain/checkout_stage.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/tender_options.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/sync/domain/ids.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'checkout_controller.g.dart';

/// The console's tabs, in order.
enum CheckoutTab {
  cash,
  card,
  duitNow,
  eWallet,
  offline;

  /// The tabs that need the connection: the card terminal, the DuitNow
  /// stand and the e-wallets check the payment online (NET60).
  bool get needsNetwork => this == card || this == duitNow || this == eWallet;
}

/// A slip's fields as typed: the card type or provider tile, and the
/// approval code, trace number and reference.
@immutable
class SlipForm {
  const new({
    this.provider,
    this.approvalCode = '',
    this.traceNumber = '',
    this.reference = '',
  });

  /// The picked card type or e-wallet tile.
  final TenderOption? provider;
  final String approvalCode;
  final String traceNumber;
  final String reference;

  SlipForm copyWith({
    Object? provider = _keep,
    String? approvalCode,
    String? traceNumber,
    String? reference,
  }) => SlipForm(
    provider: identical(provider, _keep)
        ? this.provider
        : provider as TenderOption?,
    approvalCode: approvalCode ?? this.approvalCode,
    traceNumber: traceNumber ?? this.traceNumber,
    reference: reference ?? this.reference,
  );

  @override
  bool operator ==(Object other) =>
      other is SlipForm &&
      other.provider == provider &&
      other.approvalCode == approvalCode &&
      other.traceNumber == traceNumber &&
      other.reference == reference;

  @override
  int get hashCode =>
      Object.hash(provider, approvalCode, traceNumber, reference);
}

const Object _keep = Object();

/// Why the commit cannot be sent yet: the toast a tap on it shows.
enum CommitBlock {
  /// "Enter the cash received first".
  enterCash,

  /// "Cash received must be at least {due}".
  cashShort,

  /// "Pick a reason".
  pickReason,

  /// "Enter the approval code".
  enterApprovalCode,

  /// "Enter the reference number".
  enterReference,
}

/// What the console has typed, picked and not yet sent. What a split has
/// recorded is the order's ([CheckoutStage.of] puts the two together).
@immutable
class CheckoutState {
  const new({
    this.tab = CheckoutTab.cash,
    this.cash = const CashEntry.empty(),
    this.slips = const {},
    this.offlineKind = OfflineKind.card,
    this.reasonId,
    this.reasonText,
    this.setup,
    this.amount,
    this.check,
    this.rest = false,
    this.paying = false,
  });

  final CheckoutTab tab;
  final CashEntry cash;

  /// Each record form's slip: by tab for Card, DuitNow QR and E-wallet; the
  /// Offline tab's by its kind ([offlineSlipOf]).
  final Map<Object, SlipForm> slips;
  final OfflineKind offlineKind;

  /// The offline reason picked: its ID (the list's choice) and text (the
  /// payload's).
  final String? reasonId;
  final String? reasonText;

  /// The split being set up; by amount, also the next payment's typing.
  final SplitSetup? setup;

  /// By amount: the payment being taken now, once typed and continued.
  final Money? amount;

  /// The part picked to pay now (its ID); null pays the first unpaid one.
  final String? check;

  /// What is left of the split is paid as one ("Pay rest as one").
  final bool rest;

  /// A payment or the split is on its way: the commit is off until it is
  /// answered.
  final bool paying;

  SlipForm slipOf(CheckoutTab tab) => slips[tab] ?? const SlipForm();

  SlipForm offlineSlipOf(OfflineKind kind) => slips[kind] ?? const SlipForm();

  /// The slip the open tab shows (Cash shows none).
  SlipForm get slip =>
      tab == CheckoutTab.offline ? offlineSlipOf(offlineKind) : slipOf(tab);

  /// Why the open tab's commit cannot be sent, given what is [due] in cash;
  /// null when it can. Card, DuitNow QR and E-wallet need their approval
  /// code or reference (decision 1); Offline needs a reason, its slip
  /// optional.
  CommitBlock? whyNot(CashDue due) {
    switch (tab) {
      case CheckoutTab.cash:
        final received = cash.received;
        if (received == null) return CommitBlock.enterCash;
        if (received < due.due) return CommitBlock.cashShort;
        return null;
      case CheckoutTab.card:
        return slip.approvalCode.trim().isEmpty
            ? CommitBlock.enterApprovalCode
            : null;
      case CheckoutTab.duitNow:
      case CheckoutTab.eWallet:
        return slip.reference.trim().isEmpty
            ? CommitBlock.enterReference
            : null;
      case CheckoutTab.offline:
        return reasonText == null ? CommitBlock.pickReason : null;
    }
  }

  /// The payment the open tab sends, or null while [whyNot] says why not.
  PaymentDraft? draft(CashDue due) {
    if (whyNot(due) != null) return null;
    final slip = this.slip;
    return switch (tab) {
      CheckoutTab.cash => CashDraft(received: cash.received!),
      CheckoutTab.card => RecordedDraft(
        tender: Tender.card,
        provider: slip.provider,
        approvalCode: slip.approvalCode,
        traceNumber: slip.traceNumber,
      ),
      CheckoutTab.duitNow => RecordedDraft(
        tender: Tender.duitNow,
        reference: slip.reference,
      ),
      CheckoutTab.eWallet => RecordedDraft(
        tender: Tender.eWallet,
        provider: slip.provider,
        reference: slip.reference,
      ),
      CheckoutTab.offline => OfflineDraft(
        kind: offlineKind,
        reason: reasonText!,
        provider: slip.provider,
        approvalCode: slip.approvalCode,
        traceNumber: slip.traceNumber,
        reference: slip.reference,
      ),
    };
  }

  CheckoutState copyWith({
    CheckoutTab? tab,
    CashEntry? cash,
    Map<Object, SlipForm>? slips,
    OfflineKind? offlineKind,
    Object? reasonId = _keep,
    Object? reasonText = _keep,
    Object? setup = _keep,
    Object? amount = _keep,
    Object? check = _keep,
    bool? rest,
    bool? paying,
  }) => CheckoutState(
    tab: tab ?? this.tab,
    cash: cash ?? this.cash,
    slips: slips ?? this.slips,
    offlineKind: offlineKind ?? this.offlineKind,
    reasonId: identical(reasonId, _keep) ? this.reasonId : reasonId as String?,
    reasonText: identical(reasonText, _keep)
        ? this.reasonText
        : reasonText as String?,
    setup: identical(setup, _keep) ? this.setup : setup as SplitSetup?,
    amount: identical(amount, _keep) ? this.amount : amount as Money?,
    check: identical(check, _keep) ? this.check : check as String?,
    rest: rest ?? this.rest,
    paying: paying ?? this.paying,
  );
}

/// Checkout's console for order [orderId]: the tab, the cash received, the
/// record forms, the offline form and a split being set up, which are not
/// commands yet. The payment and the split themselves are the ticket's
/// actions ([TicketController.pay], [TicketController.payPart],
/// [TicketController.setSplit]), on its queue.
@riverpod
class CheckoutController extends _$CheckoutController {
  @override
  CheckoutState build(String orderId) => const CheckoutState();

  /// Opens [tab]. Switching tabs clears the cash received.
  void selectTab(CheckoutTab tab) {
    if (tab == state.tab) return;
    state = state.copyWith(tab: tab, cash: const CashEntry.empty());
  }

  /// The connection dropped: a network tab gives way to Offline.
  void connectionLost() {
    if (state.tab.needsNetwork) selectTab(CheckoutTab.offline);
  }

  /// A keypad key: a digit, "00", or "⌫" ([backspace]).
  void key(String key) => state = state.copyWith(cash: state.cash.key(key));

  void backspace() => state = state.copyWith(cash: state.cash.backspace());

  /// A quick chip: the received amount.
  void chip(Money amount) =>
      state = state.copyWith(cash: state.cash.chip(amount));

  /// The Offline tab's Offline card / Offline e-wallet.
  void pickOfflineKind(OfflineKind kind) =>
      state = state.copyWith(offlineKind: kind);

  /// The offline reason (a second tap on the picked one keeps it).
  void pickReason(String id, String text) =>
      state = state.copyWith(reasonId: id, reasonText: text);

  /// A type or provider tile; a second tap on the picked one unpicks it.
  void pickProvider(TenderOption provider) => _editSlip(
    (slip) =>
        slip.copyWith(provider: slip.provider == provider ? null : provider),
  );

  void setApprovalCode(String value) =>
      _editSlip((slip) => slip.copyWith(approvalCode: value));

  void setTraceNumber(String value) =>
      _editSlip((slip) => slip.copyWith(traceNumber: value));

  void setReference(String value) =>
      _editSlip((slip) => slip.copyWith(reference: value));

  /// Split bill: a set-up opens, equally between 2.
  void openSplit() => state = state.copyWith(setup: const SplitSetup());

  /// Change split: the set-up as [order]'s stored split has it. It replaces
  /// the stored one at [continueToPay].
  void changeSplit(OrderDocument order) {
    final split = order.split;
    if (split == null) return openSplit();
    state = state.copyWith(
      setup: switch (split.mode) {
        SplitMode.equal => SplitSetup(guests: split.parts.length),
        SplitMode.item => SplitSetup(
          mode: SplitMode.item,
          checks: CheckDraft.fromSplit(order),
        ),
        SplitMode.amount => const SplitSetup(mode: SplitMode.amount),
      },
      amount: null,
      check: null,
      rest: false,
    );
  }

  /// Equally, by item or by amount; what the others had is kept. A stored
  /// split by amount with nothing paid shows its set-up with none open here:
  /// one opens.
  void pickMode(SplitMode mode) => state = state.copyWith(
    setup: (state.setup ?? const SplitSetup()).copyWith(mode: mode),
  );

  void setGuests(int guests) => _editSetup(
    (setup) => setup.copyWith(
      guests: guests.clamp(SplitSetup.minGuests, SplitSetup.maxGuests),
    ),
  );

  /// A keypad key of a payment by amount. A key that would go above what is
  /// [left] is not taken: the answer is the amount it would have made. Null
  /// for any other key, also one that changes nothing (0 on RM 0.00).
  Money? amountKey(String key, {required Money left}) {
    final typed = _typed;
    final next = typed.key(key);
    if (next == typed) return null;
    if (next.amount! > left) return next.amount;
    _setTyped(next);
    return null;
  }

  void amountBackspace() => _setTyped(_typed.backspace());

  /// A tick on [unit], not yet on a check; a second takes it off.
  void pickUnit(UnitId unit) => _editSetup(
    (setup) => setup.copyWith(
      picked: setup.picked.contains(unit)
          ? ({...setup.picked}..remove(unit))
          : {...setup.picked, unit},
    ),
  );

  /// The ticked units go on [check].
  void assignPicked(int check) => _editSetup(
    (setup) => setup.copyWith(
      checks: setup.checks.assign(setup.picked, check),
      picked: const {},
    ),
  );

  /// The ticked units are shared by [checks], 2 or more.
  void sharePicked(Set<int> checks) => _editSetup(
    (setup) => setup.copyWith(
      checks: setup.checks.share(setup.picked, checks),
      picked: const {},
    ),
  );

  void takeOff(UnitId unit, int check) =>
      _editChecks((checks) => checks.takeOff(unit, check));

  void addCheck() => _editChecks((checks) => checks.add());

  void removeCheck(int check) => _editChecks((checks) => checks.remove(check));

  /// [order] changed: units it no longer has leave the set-up's checks.
  void pruneSetup(OrderDocument order) => _editSetup((setup) {
    final checks = setup.checks.prune(order);
    // Every unit of the order is free on an empty draft.
    final units = const CheckDraft().free(order).toSet();
    return setup.copyWith(
      checks: checks,
      picked: setup.picked.intersection(units),
    );
  });

  /// By amount: the next payment is of [amount], as if typed
  /// ([continueToPay] takes it).
  void chooseAmount(Money amount) => _setTyped(MoneyEntry.of(amount));

  /// The cashier picked part [partId] to pay now: it starts fresh, on Cash.
  void pickCheck(String partId) {
    if (partId == state.check) return;
    state = _fresh().copyWith(tab: CheckoutTab.cash, check: partId);
  }

  /// "Pay rest as one", or back to the parts. What is due changes, so it
  /// starts fresh on the open tab.
  void payRest({required bool on}) => state = _fresh().copyWith(rest: on);

  /// Another part is being paid than what was typed was for (another till
  /// paid that one, or a part was paid back): it starts fresh on the open tab.
  /// An amount chosen at Continue stays: its split reaches the page after it.
  void payerChanged() =>
      state = _fresh().copyWith(setup: state.setup, amount: state.amount);

  /// The order holds money: the split is fixed, so a set-up still open is
  /// over, with what was typed in it. An amount chosen at Continue stays, as
  /// in [payerChanged].
  void dropSetup() => state = state.copyWith(setup: null);

  /// A part's paid card closed: the next part starts fresh, on Cash.
  void nextPart() => state = _fresh().copyWith(tab: CheckoutTab.cash);

  /// Continue to pay: sends the set-up as [order]'s split, unless the stored
  /// one has the same parts, and closes it. By amount the typed payment is
  /// the one taken now. Answers how many parts there are, 0 by amount; null
  /// when the set-up is not ready or something is already on its way. A
  /// refusal ([CommandRejected]) keeps the set-up.
  Future<int?> continueToPay(OrderDocument order, Charges charges) async {
    final setup = state.setup;
    if (setup == null || state.paying) return null;
    final amount = setup.typed.amount;
    final List<SplitPart> parts;
    switch (setup.mode) {
      case SplitMode.equal:
        parts = [
          for (final amount in SplitCalculator.equally(
            order.bill.total,
            setup.guests,
          ))
            SplitPart(id: newId(), amount: amount, lines: const [], bill: null),
        ];
      case SplitMode.item:
        if (setup.checks.whyNot(order, charges) != null) return null;
        parts = setup.checks.toParts(order, charges, newId);
      case SplitMode.amount:
        if (amount == null ||
            !amount.isPositive ||
            amount > PaymentDraft.leftOf(order)) {
          return null;
        }
        parts = const [];
    }

    return await _sending(() async {
      if (!_sameSplit(order.split, setup.mode, parts)) {
        await _onTicket((t) => t.setSplit(orderId, setup.mode, parts));
      }
      if (ref.mounted) {
        state = state.copyWith(
          setup: null,
          amount: setup.mode == SplitMode.amount ? amount : null,
          check: null,
          rest: false,
        );
      }
      return parts.length;
    });
  }

  /// Back to full bill: drops the set-up and, if one is stored, [order]'s
  /// split. Refused ([CommandRejected]), it stays as it was.
  Future<void> leaveSplit(OrderDocument order) => _sending(() async {
    if (order.split case final split?) {
      await _onTicket((t) => t.clearSplit(orderId, split.id));
    }
    if (ref.mounted) {
      state = state.copyWith(
        setup: null,
        amount: null,
        check: null,
        rest: false,
      );
    }
  });

  /// Sends the open tab's payment: of what is left of the order, or of the
  /// split's part the console shows. Answers the order: completed, or still
  /// open with a part paid, and then nothing typed is left for the next
  /// part. Refused ([CommandRejected], or [PartChanged] when the part is no
  /// longer what was shown) as the ticket's action refuses it. Null when the
  /// commit is blocked, nothing is being paid, or something is already on
  /// its way.
  Future<OrderDocument?> commit(CashDue due) async {
    final draft = state.draft(due);
    if (draft == null) return null;
    return await _sending(() async {
      // What the page shows, if one is open: the ticket reads the order
      // again and refuses a part that is no longer that.
      final order =
          ref.read(bookOrderProvider(orderId)).value ?? await _stored();
      final stage = order == null
          ? const WholeBill()
          : CheckoutStage.of(order, state);
      switch (stage) {
        case WholeBill():
          return await _onTicket((t) => t.pay(orderId, draft));
        case PayPart(:final target):
          final paid = await _onTicket(
            (t) => t.payPart(
              orderId,
              draft,
              splitId: order!.split!.id,
              partId: target.partId,
              amount: due.left,
            ),
          );
          if (ref.mounted && paid.status == OrderStatus.open) state = _fresh();
          return paid;
        case SetUp() || EnterAmount() || Settled():
          return null;
      }
    });
  }

  /// Pays [payment] back for [reason], approved by [approval]: its part is
  /// unpaid again. Refused as [RefundActions.refundPayment] refuses it. Null
  /// when something is already on its way.
  Future<OrderDocument?> refund(
    Payment payment, {
    required ReasonChoice reason,
    required Approval approval,
  }) => _sending(() async {
    final order = await ref
        .read(refundActionsProvider.notifier)
        .refundPayment(
          orderId: orderId,
          paymentId: payment.id,
          reason: reason,
          approval: approval,
        );
    // "The rest" was without this part: one guest at a time again.
    if (ref.mounted && state.rest) state = _fresh();
    return order;
  });

  /// Completes an order paid in full and still open ([Settled]). Null when
  /// something is already on its way.
  Future<OrderDocument?> complete() =>
      _sending(() => _onTicket((t) => t.completeOrder(orderId)));

  /// Runs [send] with the commit off; null, and nothing sent, while another
  /// send runs.
  Future<T?> _sending<T>(Future<T?> Function() send) async {
    if (state.paying) return null;
    state = state.copyWith(paying: true);
    try {
      return await send();
    } finally {
      if (ref.mounted) state = state.copyWith(paying: false);
    }
  }

  /// Runs [action] on the ticket the order is on: a table's bill is paid on
  /// its table's.
  Future<T> _onTicket<T>(
    Future<T> Function(TicketController ticket) action,
  ) async {
    final order = await _stored();
    final source = order == null
        ? const TakeawayTicket()
        : TicketSource.of(order);
    return await action(ref.read(ticketControllerProvider(source).notifier));
  }

  Future<OrderDocument?> _stored() async =>
      await ref.read(orderBookProvider)?.read(orderId);

  /// Whether [stored] is a split by [mode] into [parts], their IDs aside.
  static bool _sameSplit(
    OrderSplit? stored,
    SplitMode mode,
    List<SplitPart> parts,
  ) {
    if (stored == null || stored.mode != mode) return false;
    String figures(List<SplitPart> parts) =>
        jsonEncode([for (final part in parts) part.toJson()..remove('id')]);
    return figures(stored.parts) == figures(parts);
  }

  /// Nothing typed or picked: no part is paid with the last guest's approval
  /// code. The tab stays, and the offline tab's kind.
  CheckoutState _fresh() => state.copyWith(
    cash: const CashEntry.empty(),
    slips: const {},
    reasonId: null,
    reasonText: null,
    setup: null,
    amount: null,
    check: null,
    rest: false,
  );

  MoneyEntry get _typed => state.setup?.typed ?? const MoneyEntry.empty();

  /// By amount the set-up may be closed with a split stored: its keypad
  /// opens one for what is typed.
  void _setTyped(MoneyEntry typed) => state = state.copyWith(
    setup: (state.setup ?? const SplitSetup()).copyWith(
      mode: SplitMode.amount,
      typed: typed,
    ),
  );

  void _editChecks(CheckDraft Function(CheckDraft checks) edit) =>
      _editSetup((setup) => setup.copyWith(checks: edit(setup.checks)));

  void _editSetup(SplitSetup Function(SplitSetup setup) edit) {
    if (state.setup case final setup?) {
      state = state.copyWith(setup: edit(setup));
    }
  }

  void _editSlip(SlipForm Function(SlipForm slip) edit) {
    final key = state.tab == CheckoutTab.offline
        ? state.offlineKind
        : state.tab;
    state = state.copyWith(slips: {...state.slips, key: edit(state.slip)});
  }
}
