import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/members/domain/known_members.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/tax_invoice_store.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'tax_invoice_news.g.dart';

/// What became of a tax invoice this tablet asked for since it started
/// (slice T17 call 15): the app shell says it in a toast. Never the buyer.
@immutable
sealed class TaxInvoiceNews {
  const new({required this.displayNumber});

  /// The order's number ("T1-0421"), for the failures' words.
  final String displayNumber;
}

/// Numbered: `Tax invoice INV-2026-00418 issued` (success).
final class TaxInvoiceIssuedNews extends TaxInvoiceNews {
  const new({required super.displayNumber, required this.invoiceNumber});

  final String invoiceNumber;
}

/// Declined: the sale is in another e-invoice (failure).
final class TaxInvoiceDeclinedNews extends TaxInvoiceNews {
  const new({required super.displayNumber, required this.reason});

  final TaxInvoiceReason reason;
}

/// LHDN found it invalid (failure).
final class TaxInvoiceInvalidNews extends TaxInvoiceNews {
  const new({required super.displayNumber});
}

/// The server refused the request (failure).
final class TaxInvoiceRefusedNews extends TaxInvoiceNews {
  const new({required super.displayNumber, required this.reason});

  final TaxInvoiceReason reason;
}

/// The tax invoices this tablet asked for since it started, until each has
/// its news (call 15). Kept in memory alone: after a restart only the
/// status sheet says what became of one. Emptied when the tablet is
/// unpaired.
///
/// Its state is the latest news, a new object each time, so a listener
/// hears every one; null at the start.
@Riverpod(keepAlive: true)
class TaxInvoiceNewsDesk extends _$TaxInvoiceNewsDesk {
  final Map<String, _Expected> _expected = {};

  @override
  TaxInvoiceNews? build() {
    ref
      ..listen(pairedDeviceIdProvider, (_, _) => _forgetAll())
      ..onDispose(_forgetAll);
    return null;
  }

  /// The invoice IDs still waiting for their news.
  @visibleForTesting
  Set<String> get expected => {..._expected.keys};

  /// Waits for the news of invoice [invoiceId], asked for on order
  /// [orderId] numbered [displayNumber].
  void expect({
    required String invoiceId,
    required String orderId,
    required String displayNumber,
  }) {
    if (_expected.containsKey(invoiceId)) return;
    final expected = _Expected();
    _expected[invoiceId] = expected;

    void tell(TaxInvoiceNews news) {
      if (!identical(_expected[invoiceId], expected)) return;
      _forget(invoiceId);
      state = news;
    }

    // The stores' own streams: both stores live as long as this desk.
    expected.subscriptions
      ..add(
        ref.read(taxInvoiceStoreProvider).watchForOrder(orderId).listen((
          records,
        ) {
          for (final record in records) {
            if (record.id != invoiceId) continue;
            if (_newsOf(record, displayNumber) case final news?) {
              tell(news);
            } else if (record.status == TaxInvoiceStatus.withdrawn) {
              _forget(invoiceId);
            }
          }
        }),
      )
      ..add(
        ref.read(outboxStoreProvider).watchRefusedTaxInvoice(orderId).listen((
          row,
        ) {
          if (row == null) return;
          if (OutboxStore.taxInvoiceRequestOf(row)?.taxInvoiceId != invoiceId) {
            return;
          }
          tell(
            TaxInvoiceRefusedNews(
              displayNumber: displayNumber,
              reason: TaxInvoiceReason.ofRefused(row.code ?? 'rejected'),
            ),
          );
        }),
      );
  }

  /// The news a record of the invoice brings; null while there is none
  /// (requested), or none to tell (withdrawn: its order was cancelled here,
  /// and the invoice is forgotten).
  static TaxInvoiceNews? _newsOf(
    TaxInvoiceDocument record,
    String displayNumber,
  ) => switch (record.status) {
    TaxInvoiceStatus.issued ||
    TaxInvoiceStatus.submitted ||
    TaxInvoiceStatus.valid when record.number != null => TaxInvoiceIssuedNews(
      displayNumber: displayNumber,
      invoiceNumber: record.number!,
    ),
    TaxInvoiceStatus.invalid => TaxInvoiceInvalidNews(
      displayNumber: displayNumber,
    ),
    TaxInvoiceStatus.declined => TaxInvoiceDeclinedNews(
      displayNumber: displayNumber,
      reason: TaxInvoiceReason.ofDeclined(record.problem?.code),
    ),
    _ => null,
  };

  void _forget(String invoiceId) {
    final expected = _expected.remove(invoiceId);
    if (expected == null) return;
    for (final subscription in expected.subscriptions) {
      unawaited(subscription.cancel());
    }
  }

  void _forgetAll() {
    [..._expected.keys].forEach(_forget);
  }
}

final class _Expected {
  final List<StreamSubscription<Object?>> subscriptions = [];
}
