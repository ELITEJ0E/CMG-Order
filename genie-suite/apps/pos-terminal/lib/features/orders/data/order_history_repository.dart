import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/network/api_client.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';
import 'package:terminal_api/terminal_api.dart' as api;

part 'order_history_repository.g.dart';

/// Why reading the history or an order failed.
sealed class HistoryFailure implements Exception {
  const new();
}

/// No answer: the history is the server's (call 1), so it needs a
/// connection.
final class HistoryOffline extends HistoryFailure {
  const new();
}

/// 404: the order is not the outlet's, or there is none.
final class HistoryNotFound extends HistoryFailure {
  const new();
}

/// Any other failure: [failure] says what.
final class HistoryFailed extends HistoryFailure {
  const new(this.failure);

  final ApiFailure failure;
}

/// One page of the history: its rows, newest first, and the cursor of the
/// next page; null on the last.
final class HistoryPage {
  new({required List<HistoryRow> rows, required this.nextCursor})
    : rows = List.unmodifiable(rows);

  final List<HistoryRow> rows;
  final String? nextCursor;
}

/// One order as the server has it (`GET orders/{id}`): its document as
/// JSON (for `RecordStore.applyServer` before a refund of an order this
/// tablet does not hold, call 10) and read.
final class HistoryDetail {
  const new({
    required this.json,
    required this.document,
    this.taxInvoices = const [],
  });

  final Map<String, Object?> json;
  final OrderDocument document;

  /// The order's tax invoices and notes as the server has them (T17), the
  /// store's dropping those of an order it no longer keeps; one this app
  /// cannot read is left out.
  final List<TaxInvoiceDocument> taxInvoices;
}

/// The outlet's order history on the server (B8): `GET orders` and
/// `GET orders/{id}`. Every call throws a [HistoryFailure].
class OrderHistoryRepository {
  new(this._api);

  final api.TerminalApi _api;

  /// The orders [query] asks for, [limit] to a page, from [cursor] (the
  /// page before's `next_cursor`) or the first page.
  Future<HistoryPage> page(
    HistoryQuery query, {
    String? cursor,
    int limit = 50,
  }) => _failing(() async {
    final response = await apiCall(
      () => _api.order.terminalOrdersIndex(
        businessDate: query.businessDate,
        status: query.status,
        q: query.search,
        limit: limit,
        cursor: cursor,
      ),
    );
    final body = response.data!;
    return _read<HistoryPage>(
      () => HistoryPage(
        rows: [
          for (final item in body.orders)
            HistoryRow(
              id: item.id,
              displayNumber: item.displayNumber,
              type: _value(OrderType.values, item.type),
              status: _value(OrderStatus.values, item.status),
              tableName: item.tableName,
              openedAt: _time(item.openedAt),
              closedAt: item.closedAt == null ? null : _time(item.closedAt!),
              total: Money.sen(item.total),
              tenders: [
                for (final tender in item.tenders)
                  _value(Tender.values, tender),
              ],
              items: [
                for (final line in item.items)
                  HistoryItem(name: line.name, quantity: line.quantity),
              ],
            ),
        ],
        nextCursor: body.nextCursor,
      ),
    );
  });

  /// The order [id] as the server has it now.
  Future<HistoryDetail> detail(String id) => _failing(() async {
    final response = await apiCall(
      () => _api.order.terminalOrdersShow(order: id),
    );
    final data = response.data!;
    final json = data.order;
    return _read<HistoryDetail>(
      () => HistoryDetail(
        json: json,
        document:
            RecordDocument.fromJson(RecordType.order, json) as OrderDocument,
        taxInvoices: [
          for (final invoice in data.taxInvoices)
            ?_taxInvoiceOf(invoice.toJson()),
        ],
      ),
    );
  });

  static Future<T> _failing<T>(Future<T> Function() call) async {
    try {
      return await call();
    } on ApiUnreachable {
      throw const HistoryOffline();
    } on ApiProblem catch (problem) {
      throw problem.status == 404
          ? const HistoryNotFound()
          : HistoryFailed(problem);
    } on ApiFailure catch (failure) {
      throw HistoryFailed(failure);
    }
  }

  static T _value<T extends ValueEnum>(List<T> values, String wire) =>
      values.tryByValue(wire) ?? (throw FormatException('unknown', wire));

  /// A tax invoice of a detail; null for one this app cannot read (a kind
  /// or status it does not know).
  static TaxInvoiceDocument? _taxInvoiceOf(Map<String, Object?> json) {
    try {
      return TaxInvoiceDocument.fromJson(json);
    } on FormatException {
      return null;
    }
  }

  static DateTime _time(String value) =>
      Time.tryParse(value) ?? (throw FormatException('not a time', value));

  /// [read], a body this app cannot read being an [ApiBadResponse].
  static T _read<T>(T Function() read) {
    try {
      return read();
    } on FormatException {
      throw const ApiBadResponse(status: null);
    }
  }
}

@Riverpod(keepAlive: true)
OrderHistoryRepository orderHistoryRepository(Ref ref) =>
    OrderHistoryRepository(ref.watch(terminalApiProvider));
