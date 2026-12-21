import 'dart:convert';

import 'package:drift/drift.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'tax_invoice_store.g.dart';

typedef Json = Map<String, Object?>;

/// The outlet's tax invoices, refund notes and credit notes (B14a, B14c),
/// as the change feed's `tax_invoice` records last said: requested, issued
/// or declined, then LHDN's answer, cancelled or credited. Keyed by record:
/// an order may have several invoices (the Back Office re-issues one as a
/// new record under the same `order_id`), and [watchCurrentForOrder] picks
/// the one to show.
///
/// The server's record alone: no command here changes one, so each is kept
/// as sent, with no fold, and replaced whole by the next change. It never
/// holds the buyer. What the screens read of an order's invoice comes from
/// here (its number, status and links); the order's own `tax_invoice` says
/// only that one was asked for, which is how a request made here shows
/// before the feed brings its record.
class TaxInvoiceStore {
  new(this._database);

  final AppDatabase _database;
  AppDatabase get _db => _database;

  /// Takes the feed's [json] for the invoice [id] as received [at]. A
  /// document read leniently: one this app cannot read is kept as sent, its
  /// columns as far as they can be read.
  Future<void> save(String id, Json json, DateTime at) => _db
      .into(_db.storedTaxInvoices)
      .insertOnConflictUpdate(
        StoredTaxInvoice(
          id: id,
          orderId: _string(json['order_id']),
          kind: _string(json['kind']),
          status: _string(json['status']),
          number: json['number'] is String ? json['number']! as String : null,
          document: jsonEncode(json),
          receivedAt: at,
        ),
      );

  /// Takes a feed snapshot's invoices: [invoices] replace every one stored.
  Future<void> replaceSnapshot(
    List<({String id, Json document})> invoices,
    DateTime at,
  ) => _db.transaction(() async {
    await _db.delete(_db.storedTaxInvoices).go();
    for (final invoice in invoices) {
      await save(invoice.id, invoice.document, at);
    }
  });

  /// The order's invoices and notes as the store has them, as they change,
  /// oldest received first. Those this app cannot read are left out.
  Stream<List<TaxInvoiceDocument>> watchForOrder(String orderId) =>
      (_db.select(_db.storedTaxInvoices)
            ..where((t) => t.orderId.equals(orderId))
            ..orderBy([
              (t) => OrderingTerm.asc(t.receivedAt),
              (t) => OrderingTerm.asc(t.id),
            ]))
          .watch()
          .map((rows) => [for (final row in rows) ?_tryRead(row.document)]);

  /// The order's invoice to show, as it changes: the newest neither
  /// cancelled nor credited ([TaxInvoiceDocument.current]); null when none
  /// is (none asked for, or each cancelled or credited).
  Stream<TaxInvoiceDocument?> watchCurrentForOrder(String orderId) =>
      watchForOrder(orderId).map(TaxInvoiceDocument.current);

  /// The invoice [id] as the store has it, or null (none, or one this app
  /// cannot read).
  Future<TaxInvoiceDocument?> read(String id) async {
    final row = await (_db.select(
      _db.storedTaxInvoices,
    )..where((t) => t.id.equals(id))).getSingleOrNull();
    return row == null ? null : _tryRead(row.document);
  }

  /// Deletes the invoices whose order this device no longer keeps (pruned,
  /// or never sent), received over [keep] before [now]:
  /// they go with their order. Answers how many went.
  Future<int> prune(DateTime now, {required Duration keep}) {
    final before = now.subtract(keep);
    return (_db.delete(_db.storedTaxInvoices)..where(
          (t) =>
              t.receivedAt.isSmallerThanValue(before) &
              t.orderId.isNotInQuery(
                _db.selectOnly(_db.storedOrders)
                  ..addColumns([_db.storedOrders.id]),
              ),
        ))
        .go();
  }

  static TaxInvoiceDocument? _tryRead(String document) {
    try {
      return TaxInvoiceDocument.fromJson(jsonDecode(document));
    } on FormatException {
      return null;
    }
  }

  static String _string(Object? value) => value is String ? value : '';
}

@Riverpod(keepAlive: true)
TaxInvoiceStore taxInvoiceStore(Ref ref) =>
    TaxInvoiceStore(ref.watch(appDatabaseProvider));

/// The order's tax invoices and notes, as the feed last sent them.
@riverpod
Stream<List<TaxInvoiceDocument>> orderTaxInvoices(Ref ref, String orderId) =>
    ref.watch(taxInvoiceStoreProvider).watchForOrder(orderId);

/// The order's invoice to show (T17): the newest neither cancelled nor
/// credited, or null.
@riverpod
Stream<TaxInvoiceDocument?> orderCurrentTaxInvoice(Ref ref, String orderId) =>
    ref.watch(taxInvoiceStoreProvider).watchCurrentForOrder(orderId);
