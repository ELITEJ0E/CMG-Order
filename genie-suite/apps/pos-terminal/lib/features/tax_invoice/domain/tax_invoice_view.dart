import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/features/pairing/domain/device_session.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'tax_invoice_view.g.dart';

/// Where an order's tax invoice stands, as the status sheet shows it (slice
/// T17 call 12).
enum TaxInvoiceStage {
  /// Asked for; not answered, or no record yet.
  waiting,

  /// Requested on an order not paid: numbered once it is.
  unpaid,

  /// Numbered; LHDN has not validated it yet.
  issued,

  /// As [issued], but not reaching LHDN (a problem): a manager checks it.
  stuck,

  valid,

  /// LHDN refused it: a manager corrects it in the Back Office.
  invalid,

  /// Never numbered: the sale is in another e-invoice already.
  declined,

  /// Never numbered: the order was cancelled or voided before.
  withdrawn,

  /// No invoice stands; the newest was cancelled at LHDN.
  cancelled,

  /// No invoice stands; a credit note stands against the newest.
  credited,

  /// The server refused the request (call 14): not sent.
  refused,
}

/// Why an invoice was not issued or not sent. The sheet's words say it.
enum TaxInvoiceReason {
  /// Declined `already_consolidated`: in the month's consolidated e-invoice.
  consolidated,

  /// Declined `general_public_invoice_issued`: in a general e-invoice.
  generalPublic,

  /// Declined `invoice_exists`, or refused `tax_invoice_exists`.
  exists,

  /// Withdrawn: the order was cancelled or voided.
  cancelled,

  /// Refused `tax_invoices_not_offered`.
  notOffered,

  /// Refused `order_closed`: nothing is left to invoice.
  nothingLeft,

  /// Refused `training_mode`.
  training,

  /// A code this app does not know: the general words.
  general;

  /// The reason of a declined invoice's `problem.code`.
  static TaxInvoiceReason ofDeclined(String? code) => switch (code) {
    'already_consolidated' => consolidated,
    'general_public_invoice_issued' => generalPublic,
    'invoice_exists' => exists,
    _ => general,
  };

  /// The reason of a refused request's code.
  static TaxInvoiceReason ofRefused(String code) => switch (code) {
    _ when code == RejectionCode.taxInvoicesNotOffered.value => notOffered,
    _ when code == RejectionCode.taxInvoiceExists.value => exists,
    _ when code == RejectionCode.orderClosed.value => nothingLeft,
    _ when code == RejectionCode.trainingMode.value => training,
    _ => general,
  };
}

/// A request of this order the server refused: its code and invoice ID
/// (`OutboxStore.watchRefusedTaxInvoice`). Never the buyer.
typedef RefusedTaxInvoice = ({String code, String taxInvoiceId});

/// An order's tax invoice for the status sheet (call 12): the [stage], the
/// [invoice] it is about (null while none has a record), the order's other
/// invoices and notes, newest first ([older]), and why it was not issued or
/// not sent ([reason]).
@immutable
final class TaxInvoiceView {
  new({
    required this.stage,
    required this.invoice,
    required List<TaxInvoiceDocument> older,
    this.reason,
    this.offline = false,
    this.askAgain = false,
  }) : older = List.unmodifiable(older);

  final TaxInvoiceStage stage;
  final TaxInvoiceDocument? invoice;
  final List<TaxInvoiceDocument> older;
  final TaxInvoiceReason? reason;

  /// [TaxInvoiceStage.waiting] on a request not sent yet, the tablet
  /// offline: "Waiting for the connection".
  final bool offline;

  /// [TaxInvoiceStage.refused] where the form may be opened again, empty
  /// (call 14): the order can still be invoiced here.
  final bool askAgain;

  /// Whether an invoice was asked for and taken: the button's tick (call 16).
  bool get asked => stage != TaxInvoiceStage.refused;

  /// LHDN's error codes of an [TaxInvoiceStage.invalid] invoice, each once.
  List<String> get errorCodes => [
    ...{
      for (final error in invoice?.problem?.errors ?? const <TaxInvoiceError>[])
        ?error.code,
    },
  ];

  @override
  String toString() => 'TaxInvoiceView(${stage.name}, ${invoice?.id})';
}

/// What a tax invoice button does for an order (call 1).
enum TaxInvoiceEntry {
  /// No button.
  hidden,

  /// Opens the form.
  form,

  /// Opens the status sheet.
  status,

  /// A practice order: Checkout says "End training first.", the Paid card
  /// draws it disabled, Order history hides it.
  practice,
}

/// The order statuses a tax invoice may be asked for on (the reducer's).
const Set<OrderStatus> invoiceableStatuses = {
  OrderStatus.open,
  OrderStatus.held,
  OrderStatus.completed,
  OrderStatus.partiallyRefunded,
};

/// The one rule for the button (call 1), for [order] whose tax invoice
/// stands as [view] (null: none asked for, nor refused), at an outlet that
/// issues them or not ([offered]).
TaxInvoiceEntry taxInvoiceEntryOf(
  OrderDocument order, {
  required TaxInvoiceView? view,
  required bool offered,
}) {
  if (order.trainingSessionId != null) return TaxInvoiceEntry.practice;
  if (view != null) return TaxInvoiceEntry.status;
  if (offered && invoiceableStatuses.contains(order.status)) {
    return TaxInvoiceEntry.form;
  }
  return TaxInvoiceEntry.hidden;
}

/// Above this bill total a sale nobody asked an invoice for gets a
/// General Public e-invoice of its own after its day closes (B14c): RM
/// 10,000.
const Money taxInvoiceSuggestedAbove = Money.sen(1000000);

/// Whether the Paid card says to offer a full tax invoice (call 17): the
/// bill is above [taxInvoiceSuggestedAbove] (not at it), and the button
/// would open the form ([entry]).
bool taxInvoiceSuggested(OrderDocument order, TaxInvoiceEntry entry) =>
    entry == TaxInvoiceEntry.form &&
    order.bill.total.sen > taxInvoiceSuggestedAbove.sen;

/// What [taxInvoiceViewOf] reads, of one order.
@immutable
final class TaxInvoiceInputs {
  new({
    required this.order,
    required List<TaxInvoiceDocument> records,
    required this.refused,
    required this.pending,
    required this.online,
    required this.offered,
  }) : records = List.unmodifiable(records);

  /// The order as the book has it; null while it is not held here.
  final OrderDocument? order;

  /// The order's invoices and notes, oldest received first.
  final List<TaxInvoiceDocument> records;

  /// The newest request of it the server refused.
  final RefusedTaxInvoice? refused;

  /// Whether a request of it waits in the outbox.
  final bool pending;
  final bool online;

  /// Whether the outlet issues tax invoices (`devices.tax_invoices`).
  final bool offered;

  /// These inputs with the server's [served] invoices and notes of the
  /// order (Order history's detail: the store drops those of an order it no
  /// longer keeps) under the store's: for the same ID the store's wins. And
  /// [given], the order as the detail read it, when the book has none.
  TaxInvoiceInputs withServed(
    List<TaxInvoiceDocument> served, {
    required OrderDocument given,
  }) {
    final held = {for (final record in records) record.id};
    return TaxInvoiceInputs(
      order: order ?? given,
      records: [
        for (final record in served)
          if (!held.contains(record.id)) record,
        ...records,
      ],
      refused: refused,
      pending: pending,
      online: online,
      offered: offered,
    );
  }
}

/// The status sheet's view of an order's tax invoice (call 12), or null
/// when none was asked for (nor refused). Pure.
TaxInvoiceView? taxInvoiceViewOf(TaxInvoiceInputs inputs) {
  final order = inputs.order;
  if (order == null) return null;
  final records = inputs.records;
  final request = order.taxInvoice;

  if (request == null && records.isEmpty) {
    final refused = inputs.refused;
    if (refused == null || inputs.pending) return null;
    final reason = TaxInvoiceReason.ofRefused(refused.code);
    return TaxInvoiceView(
      stage: TaxInvoiceStage.refused,
      invoice: null,
      older: const [],
      reason: reason,
      // Not offered: no form while it stays so; once offered again, the
      // order may be asked for again.
      askAgain:
          taxInvoiceEntryOf(order, view: null, offered: inputs.offered) ==
          TaxInvoiceEntry.form,
    );
  }

  List<TaxInvoiceDocument> olderThan(TaxInvoiceDocument? shown) => [
    for (final record in records.reversed)
      if (record.id != shown?.id) record,
  ];

  const unsold = {OrderStatus.cancelled, OrderStatus.voided};
  final current = TaxInvoiceDocument.current(records);
  if (current == null) {
    final invoices = [
      for (final record in records)
        if (record.kind == TaxInvoiceKind.invoice) record,
    ];
    if (invoices.isNotEmpty) {
      // Every invoice is cancelled or credited: the newest says which.
      final newest = invoices.reduce((a, b) => _issuedAfter(a, b) ? a : b);
      return TaxInvoiceView(
        stage: newest.status == TaxInvoiceStatus.cancelled
            ? TaxInvoiceStage.cancelled
            : TaxInvoiceStage.credited,
        invoice: newest,
        older: olderThan(newest),
      );
    }
    // Asked for, no record yet (or only notes).
    if (unsold.contains(order.status)) {
      return TaxInvoiceView(
        stage: TaxInvoiceStage.withdrawn,
        invoice: null,
        older: olderThan(null),
        reason: TaxInvoiceReason.cancelled,
      );
    }
    // Unpaid wins over the connection, as in the toast (call 15).
    if (order.status == OrderStatus.open || order.status == OrderStatus.held) {
      return TaxInvoiceView(
        stage: TaxInvoiceStage.unpaid,
        invoice: null,
        older: olderThan(null),
      );
    }
    return TaxInvoiceView(
      stage: TaxInvoiceStage.waiting,
      invoice: null,
      older: olderThan(null),
      offline: inputs.pending && !inputs.online,
    );
  }

  final older = olderThan(current);
  TaxInvoiceView shown(TaxInvoiceStage stage, {TaxInvoiceReason? reason}) =>
      TaxInvoiceView(
        stage: stage,
        invoice: current,
        older: older,
        reason: reason,
        offline:
            stage == TaxInvoiceStage.waiting &&
            inputs.pending &&
            !inputs.online,
      );
  return switch (current.status) {
    TaxInvoiceStatus.requested when unsold.contains(order.status) => shown(
      TaxInvoiceStage.withdrawn,
      reason: TaxInvoiceReason.cancelled,
    ),
    TaxInvoiceStatus.requested
        when order.status == OrderStatus.open ||
            order.status == OrderStatus.held =>
      shown(TaxInvoiceStage.unpaid),
    TaxInvoiceStatus.requested => shown(TaxInvoiceStage.waiting),
    TaxInvoiceStatus.issued || TaxInvoiceStatus.submitted => shown(
      current.problem == null ? TaxInvoiceStage.issued : TaxInvoiceStage.stuck,
    ),
    TaxInvoiceStatus.valid => shown(TaxInvoiceStage.valid),
    TaxInvoiceStatus.invalid => shown(TaxInvoiceStage.invalid),
    TaxInvoiceStatus.declined => shown(
      TaxInvoiceStage.declined,
      reason: TaxInvoiceReason.ofDeclined(current.problem?.code),
    ),
    TaxInvoiceStatus.withdrawn => shown(
      TaxInvoiceStage.withdrawn,
      reason: TaxInvoiceReason.cancelled,
    ),
    // [TaxInvoiceDocument.current] never answers a cancelled one.
    TaxInvoiceStatus.cancelled => shown(TaxInvoiceStage.cancelled),
  };
}

/// Whether [a] was issued after [b]; one never issued counts as earlier,
/// and of two alike the later received ([b]) wins.
bool _issuedAfter(TaxInvoiceDocument a, TaxInvoiceDocument b) =>
    switch ((a.issuedAt, b.issuedAt)) {
      (final x?, final y?) => x.isAfter(y),
      (_?, null) => true,
      _ => false,
    };

/// Whether the outlet issues tax invoices (`GET /device`'s `tax_invoices`;
/// read again when the server refuses one for it).
@riverpod
bool taxInvoicesOn(Ref ref) =>
    ref.watch(deviceSessionProvider).value?.taxInvoices ?? false;

/// The newest request of order [orderId] the server refused, as it
/// changes.
@riverpod
Stream<RefusedTaxInvoice?> refusedTaxInvoice(Ref ref, String orderId) =>
    ref.watch(outboxStoreProvider).watchRefusedTaxInvoice(orderId).map((row) {
      final request = row == null ? null : OutboxStore.taxInvoiceRequestOf(row);
      if (row == null || request == null) return null;
      return (code: row.code ?? 'rejected', taxInvoiceId: request.taxInvoiceId);
    });

/// Whether a request of order [orderId] waits in the outbox.
@riverpod
bool taxInvoicePending(Ref ref, String orderId) => ref.watch(
  pendingCommandsProvider.select(
    (commands) => (commands.value ?? const <OutboxCommand>[]).any(
      (row) => OutboxStore.taxInvoiceRequestOf(row)?.orderId == orderId,
    ),
  ),
);

/// What the view of order [orderId]'s tax invoice reads, from this tablet:
/// the book's order, the store's records, the refused and waiting requests,
/// the connection and the outlet's flag. Null until the order and records
/// have loaded.
@riverpod
TaxInvoiceInputs? taxInvoiceInputs(Ref ref, String orderId) {
  final order = ref.watch(bookOrderProvider(orderId));
  final records = ref.watch(orderTaxInvoicesProvider(orderId));
  final refused = ref.watch(refusedTaxInvoiceProvider(orderId));
  if (!order.hasValue || !records.hasValue || !refused.hasValue) return null;
  return TaxInvoiceInputs(
    order: order.value,
    records: records.value!,
    refused: refused.value,
    pending: ref.watch(taxInvoicePendingProvider(orderId)),
    online: ref.watch(connectionMonitorProvider) is! ConnectionOffline,
    offered: ref.watch(taxInvoicesOnProvider),
  );
}

/// Order [orderId]'s tax invoice as this tablet has it (Checkout's and the
/// Paid card's tick and sheet); null when none was asked for, or while it
/// loads.
@riverpod
TaxInvoiceView? taxInvoiceView(Ref ref, String orderId) =>
    switch (ref.watch(taxInvoiceInputsProvider(orderId))) {
      final inputs? => taxInvoiceViewOf(inputs),
      null => null,
    };
