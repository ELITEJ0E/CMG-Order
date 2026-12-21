import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/lock/domain/business_day.dart';
import 'package:pos_terminal/features/orders/data/order_history_repository.dart';
import 'package:pos_terminal/features/orders/data/practice_history.dart';
import 'package:pos_terminal/features/shell/data/connection_monitor.dart';
import 'package:pos_terminal/features/shell/domain/connection_status.dart';
import 'package:pos_terminal/features/shell/domain/pending_sync.dart';
import 'package:pos_terminal/features/sync/data/outbox_store.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';
import 'package:pos_terminal/features/sync/domain/sync_engine.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'order_history.g.dart';

/// The Period pill: the business day staff are looking at, or its last
/// hour (call 3); in training, the practice orders of the last 30 days in
/// Today's place (T16b call 11).
enum HistoryPeriod {
  today,
  lastHour,
  last30Days;

  /// The pill's default: Today, or in [practice] history Last 30 days.
  static HistoryPeriod first({required bool practice}) =>
      practice ? last30Days : today;

  /// The periods the pill offers, its default first.
  static List<HistoryPeriod> offered({required bool practice}) => [
    first(practice: practice),
    lastHour,
  ];
}

/// The Channel pill. Every order the POS backend holds is the till's, so
/// POS filters nothing away; T15 adds the online channels.
enum HistoryChannel { all, pos }

/// The Status pill (call 3).
enum HistoryStatusFilter {
  all([
    OrderStatus.completed,
    OrderStatus.partiallyRefunded,
    OrderStatus.refunded,
    OrderStatus.voided,
    OrderStatus.cancelled,
  ]),
  paid([OrderStatus.completed]),
  voided([OrderStatus.voided]),
  cancelled([OrderStatus.cancelled]),
  refunded([OrderStatus.partiallyRefunded, OrderStatus.refunded]);

  new(this.statuses);

  /// The order statuses it asks the server for (B8's mapping). Open, held
  /// and merged orders are not history: "Orders show here as they are
  /// paid".
  final List<OrderStatus> statuses;
}

/// The Time column's sort.
enum HistorySort { newest, oldest }

/// What the history shows: the search, the three pills and the sort.
@immutable
final class HistoryFilters {
  const new({
    this.query = '',
    this.period = HistoryPeriod.today,
    this.channel = HistoryChannel.all,
    this.status = HistoryStatusFilter.all,
    this.sort = HistorySort.newest,
  });

  /// The search as typed; [HistoryQuery] trims it.
  final String query;
  final HistoryPeriod period;
  final HistoryChannel channel;
  final HistoryStatusFilter status;
  final HistorySort sort;

  /// Whether a filter is on (Clear filters shows): a search, or a pill not
  /// at its default. The sort is not a filter. Last hour is the period's
  /// only one, whichever mode's default the other is.
  bool get active =>
      query.trim().isNotEmpty ||
      period == HistoryPeriod.lastHour ||
      channel != HistoryChannel.all ||
      status != HistoryStatusFilter.all;

  /// Every filter off, the period at [period] (the mode's default), the sort
  /// kept.
  HistoryFilters cleared({HistoryPeriod period = HistoryPeriod.today}) =>
      HistoryFilters(period: period, sort: sort);

  HistoryFilters copyWith({
    String? query,
    HistoryPeriod? period,
    HistoryChannel? channel,
    HistoryStatusFilter? status,
    HistorySort? sort,
  }) => HistoryFilters(
    query: query ?? this.query,
    period: period ?? this.period,
    channel: channel ?? this.channel,
    status: status ?? this.status,
    sort: sort ?? this.sort,
  );

  /// The same filters but for the sort: the same rows, in another order.
  bool sameRows(HistoryFilters other) =>
      other.query.trim() == query.trim() &&
      other.period == period &&
      other.channel == channel &&
      other.status == status;

  @override
  bool operator ==(Object other) =>
      other is HistoryFilters && sameRows(other) && other.sort == sort;

  @override
  int get hashCode => Object.hash(query.trim(), period, channel, status, sort);

  @override
  String toString() =>
      'HistoryFilters("$query", ${period.name}, ${channel.name}, '
      '${status.name}, ${sort.name})';
}

/// The business day the history lists (call 3): the open day, or with the
/// day closed the last closed day (staff are still looking at it), else the
/// next.
String historyBusinessDate(BusinessDayState day) =>
    businessDateOf(switch (day) {
      BusinessDayOpen(:final date) || PreviousDayOpen(:final date) => date,
      BusinessDayClosed(:final closed, :final next) => closed ?? next,
    });

/// `GET orders`' filters for [HistoryFilters] on a business day (call 3).
/// Last hour and the sort are the device's: the API has neither.
@immutable
final class HistoryQuery {
  const new({required this.businessDate, required this.statuses, this.search});

  factory of(HistoryFilters filters, String businessDate) {
    final search = filters.query.trim();
    return HistoryQuery(
      businessDate: businessDate,
      statuses: filters.status.statuses,
      search: search.isEmpty ? null : search,
    );
  }

  final String businessDate;
  final List<OrderStatus> statuses;

  /// `q`: the display number or an item's name contains it; null for none.
  final String? search;

  /// `status`, a comma list.
  String get status => [for (final status in statuses) status.value].join(',');

  @override
  bool operator ==(Object other) =>
      other is HistoryQuery &&
      other.businessDate == businessDate &&
      listEquals(other.statuses, statuses) &&
      other.search == search;

  @override
  int get hashCode =>
      Object.hash(businessDate, Object.hashAll(statuses), search);

  @override
  String toString() => 'HistoryQuery($businessDate, $status, $search)';
}

/// A row's Status tag (call 4).
enum HistoryStatus {
  paid,
  partRefunded,
  refunded,
  voided,
  cancelled,

  /// A practice order left open or held when its session ended (T16b
  /// call 4): the server lists none.
  notFinished;

  /// The tag of an order's [status]; null for a merged one, which is not
  /// history.
  static HistoryStatus? of(OrderStatus status) => switch (status) {
    OrderStatus.completed => paid,
    OrderStatus.partiallyRefunded => partRefunded,
    OrderStatus.refunded => refunded,
    OrderStatus.voided => voided,
    OrderStatus.cancelled => cancelled,
    OrderStatus.open || OrderStatus.held => notFinished,
    OrderStatus.merged => null,
  };

  /// Paid reads ok (green); Not finished plain; the others crimson.
  bool get isOk => this == paid;

  /// Not finished: the plain tag, neither ok nor crimson.
  bool get isPlain => this == notFinished;
}

/// An unvoided line of a history row, as the server lists it.
@immutable
final class HistoryItem {
  const new({required this.name, required this.quantity});

  final String name;
  final int quantity;

  @override
  bool operator ==(Object other) =>
      other is HistoryItem && other.name == name && other.quantity == quantity;

  @override
  int get hashCode => Object.hash(name, quantity);
}

/// One order of the history (`GET orders`' item, call 4).
@immutable
final class HistoryRow {
  new({
    required this.id,
    required this.displayNumber,
    required this.type,
    required this.status,
    required this.tableName,
    required this.openedAt,
    required this.closedAt,
    required this.total,
    required List<Tender> tenders,
    required List<HistoryItem> items,
  }) : tenders = List.unmodifiable(tenders),
       items = List.unmodifiable(items);

  final String id;

  /// The server's number with the counter: "T1-0418".
  final String displayNumber;
  final OrderType type;
  final OrderStatus status;

  /// The table's name for a dine-in order ("T7"); null for none.
  final String? tableName;

  /// When the order was opened (UTC): the Time column, in outlet time.
  final DateTime openedAt;
  final DateTime? closedAt;

  /// The bill's total, without cash rounding (the API has none).
  final Money total;

  /// The tenders paid with, distinct, in payment order.
  final List<Tender> tenders;
  final List<HistoryItem> items;

  /// The Time column: when it was opened.
  DateTime get time => openedAt;

  HistoryStatus? get tag => HistoryStatus.of(status);

  /// The Items column: each item through [item] ("2× Café Latte"), joined
  /// with ", ".
  String itemsLine(String Function(HistoryItem item) item) =>
      items.map(item).join(', ');

  /// The row as this device's [document] has it (call 4: a command for it
  /// is waiting to be sent): its status and total.
  HistoryRow withDocument(OrderDocument document) => HistoryRow(
    id: id,
    displayNumber: displayNumber,
    type: type,
    status: document.status,
    tableName: tableName,
    openedAt: openedAt,
    closedAt: document.closedAt ?? closedAt,
    total: document.bill.total,
    tenders: tenders,
    items: items,
  );

  @override
  String toString() => 'HistoryRow($displayNumber, ${status.value})';
}

/// The history as the screen shows it.
@immutable
final class HistoryView {
  new({
    this.filters = const HistoryFilters(),
    List<HistoryRow> rows = const [],
    this.loading = false,
    this.more = false,
    this.loadingMore = false,
    this.failure,
    this.practice = false,
  }) : rows = List.unmodifiable(rows);

  /// The filters [rows] are of (the search once its read started).
  final HistoryFilters filters;

  /// Whether the rows are the tablet's practice orders (in training, T16b
  /// call 11), not the server's.
  final bool practice;

  /// The rows in the sort's order, each as this device has it while a
  /// command for it waits (call 4).
  final List<HistoryRow> rows;

  /// The first page is loading: the spinner in the table's place.
  final bool loading;

  /// More rows follow: scrolling near the end loads the next page.
  final bool more;

  /// The next page is loading: the spinner row under the last.
  final bool loadingMore;

  /// Why the last read failed, in the table's place (decision 3); null when
  /// it did not.
  final HistoryFailure? failure;

  HistoryView copyWith({
    HistoryFilters? filters,
    List<HistoryRow>? rows,
    bool? loading,
    bool? more,
    bool? loadingMore,
    HistoryFailure? Function()? failure,
  }) => HistoryView(
    filters: filters ?? this.filters,
    rows: rows ?? this.rows,
    loading: loading ?? this.loading,
    more: more ?? this.more,
    loadingMore: loadingMore ?? this.loadingMore,
    failure: failure == null ? this.failure : failure(),
    practice: practice,
  );
}

/// The Orders hub's Order history (calls 1, 3 and 4): the server's orders of
/// the business day, read a page at a time, with the filters the screen
/// sets. Online only: offline or failed, [HistoryView.failure] says why.
///
/// The first page loads when it is first read, and again on [load] (Try
/// again, after a refund): each sends the outbox first, so a sale just paid
/// here lists. A filter change starts again from the first page; an answer
/// to an earlier filter is dropped (a generation counter). Last hour stops
/// paging at the first row opened over an hour ago. Oldest first loads every
/// remaining page and reverses; back to newest reverses again.
///
/// A row whose order this device changed (a command waiting to be sent, or
/// sent since the page was read) shows the store's document: a refund made
/// a moment ago reads Refunded before it syncs.
///
/// In training it lists the tablet's practice orders instead (T16b call
/// 11), offline too, all in one page: nothing is sent first and no command
/// waits for them. It follows the order book, so a change of mode starts
/// again with no row or filter of the other.
@riverpod
class OrderHistory extends _$OrderHistory {
  /// The page size, and oldest first's (one business day is bounded).
  static const pageSize = 50;
  static const allPageSize = 100;

  /// How long after the last keystroke a search reads ([search]).
  static const searchPause = Duration(milliseconds: 300);

  int _generation = 0;

  /// The server's rows as read, newest first, and the next page's cursor.
  List<HistoryRow> _read = const [];
  String? _cursor;

  /// Whether [_read] is ready to show (false while the first read runs).
  bool _ready = false;

  /// The orders shown that this device changed, and their documents.
  Set<String> _changedHere = const {};
  Map<String, OrderDocument> _documents = const {};
  StreamSubscription<List<OrderDocument>>? _watching;
  Timer? _searching;

  /// The book the rows are of; null until it has been read.
  OrderBook? _book;

  bool get _practice => _book is PracticeOrderBook;

  @override
  HistoryView build() {
    // Each build starts again: a rebuild is a change of book.
    _generation++;
    _read = const [];
    _cursor = null;
    _ready = false;
    _changedHere = const {};
    _documents = const {};
    final book = _book = ref.watch(orderBookProvider);
    ref.onDispose(() {
      _searching?.cancel();
      unawaited(_watching?.cancel());
      _watching = null;
    });
    ref.listen(pendingCommandsProvider, (_, next) {
      if (next case AsyncData(:final value)) {
        _watch({..._changedHere, ...OutboxStore.ordersOf(value)});
      }
    });
    ref.listen(
      businessDayProvider.select(historyBusinessDate),
      (_, _) => unawaited(load()),
    );
    // Back online while the history says it could not be read: read it
    // again.
    ref.listen(connectionMonitorProvider, (previous, next) {
      if (previous is ConnectionOffline &&
          next is! ConnectionOffline &&
          state.failure is HistoryOffline) {
        unawaited(refresh());
      }
    });
    final filters = HistoryFilters(
      period: HistoryPeriod.first(practice: _practice),
    );
    // No book yet: loading until it has been read (a rebuild then).
    if (book != null) unawaited(Future.microtask(load));
    return HistoryView(filters: filters, loading: true, practice: _practice);
  }

  /// Reads the first page again with the filters as they are, the rows on
  /// screen staying until it lands (the Orders tab shown again, back
  /// online): the page stays mounted, so sales made since the last read
  /// show only when asked for.
  Future<void> refresh() => _start(state.filters, sync: true, keepRows: true);

  /// Reads the first page again with the filters as they are (Try again,
  /// after a refund), having sent the outbox.
  Future<void> load() => _start(state.filters, sync: true);

  /// Shows [filters]. When only the sort changed the rows are reversed
  /// (oldest first having read every page first); anything else reads from
  /// the first page.
  Future<void> setFilters(HistoryFilters filters) async {
    _searching?.cancel();
    final current = state.filters;
    if (filters == current) return;
    if (!filters.sameRows(current) || !_ready || state.failure != null) {
      await _start(filters, sync: false);
      return;
    }

    final generation = ++_generation;
    if (filters.sort == HistorySort.oldest && _cursor != null) {
      state = state.copyWith(loadingMore: true);
      try {
        if (!await _readAll(generation, filters)) return;
      } on HistoryFailure catch (failure) {
        if (_current(generation)) {
          state = state.copyWith(loadingMore: false, failure: () => failure);
        }
        return;
      }
      await _pendingNow();
      if (!_current(generation)) return;
    }
    state = state.copyWith(filters: filters, loadingMore: false);
    _show();
  }

  /// The search as typed: read [searchPause] after the last keystroke.
  void search(String text) {
    _searching?.cancel();
    _searching = Timer(
      searchPause,
      () => unawaited(setFilters(state.filters.copyWith(query: text))),
    );
  }

  /// Every filter off, read again.
  Future<void> clearFilters() => setFilters(
    state.filters.cleared(period: HistoryPeriod.first(practice: _practice)),
  );

  /// Reads the next page, when there is one and none is loading.
  Future<void> loadMore() async {
    if (_cursor == null || !_ready || state.loadingMore) return;
    final generation = _generation;
    final filters = state.filters;
    state = state.copyWith(loadingMore: true);
    try {
      final page = await _page(filters, cursor: _cursor, limit: pageSize);
      if (!_current(generation)) return;
      _take(page, filters);
      await _pendingNow();
      if (!_current(generation)) return;
      state = state.copyWith(loadingMore: false, failure: () => null);
      _show();
    } on HistoryFailure catch (failure) {
      if (!_current(generation)) return;
      state = state.copyWith(loadingMore: false, failure: () => failure);
    }
  }

  Future<void> _start(
    HistoryFilters filters, {
    required bool sync,
    bool keepRows = false,
  }) async {
    _searching?.cancel();
    if (_book == null) return;
    final generation = ++_generation;
    _read = const [];
    _cursor = null;
    _ready = false;
    _unwatch();
    state = keepRows && state.filters == filters
        ? state.copyWith(loading: true, failure: () => null)
        : HistoryView(filters: filters, loading: true, practice: _practice);

    if (sync && !_practice) {
      await ref.read(syncEngineProvider.notifier).syncNow();
      if (!_current(generation)) return;
    }
    try {
      final page = await _page(filters, limit: pageSize);
      if (!_current(generation)) return;
      _take(page, filters);
      if (filters.sort == HistorySort.oldest &&
          !await _readAll(generation, filters)) {
        return;
      }
      await _pendingNow();
      if (!_current(generation)) return;
      _ready = true;
      state = state.copyWith(loading: false);
      _show();
    } on HistoryFailure catch (failure) {
      if (!_current(generation)) return;
      state = HistoryView(
        filters: filters,
        failure: failure,
        practice: _practice,
      );
    }
  }

  /// Whether a read started at [generation] is still the one shown.
  bool _current(int generation) => ref.mounted && generation == _generation;

  /// Reads every remaining page (oldest first); false when a later read
  /// took over meanwhile.
  Future<bool> _readAll(int generation, HistoryFilters filters) async {
    while (_cursor != null) {
      final page = await _page(filters, cursor: _cursor, limit: allPageSize);
      if (!_current(generation)) return false;
      _take(page, filters);
    }
    return true;
  }

  Future<HistoryPage> _page(
    HistoryFilters filters, {
    required int limit,
    String? cursor,
  }) => _practice
      ? ref
            .read(practiceHistoryProvider)
            .page(
              filters,
              now: ref.read(clockProvider)(),
              tableName: _tableName,
            )
      : ref
            .read(orderHistoryRepositoryProvider)
            .page(
              HistoryQuery.of(
                filters,
                historyBusinessDate(ref.read(businessDayProvider)),
              ),
              cursor: cursor,
              limit: limit,
            );

  /// A table's name from the menu's floor, as the server names it.
  String? _tableName(String tableId) =>
      ref.read(catalogProvider).value?.table(tableId)?.table.name;

  /// Adds [page]'s rows. Last hour keeps those opened within the hour and
  /// stops paging at the first one before it (the pages are newest first).
  void _take(HistoryPage page, HistoryFilters filters) {
    var rows = page.rows;
    var cursor = page.nextCursor;
    if (filters.period == HistoryPeriod.lastHour) {
      final since = ref
          .read(clockProvider)()
          .subtract(const Duration(hours: 1));
      final recent = rows.takeWhile((row) => !row.openedAt.isBefore(since));
      if (recent.length < rows.length) cursor = null;
      rows = recent.toList();
    }
    _read = [..._read, ...rows];
    _cursor = cursor;
  }

  /// Shows the pending commands' orders as this device has them; none for
  /// practice orders, which no command waits for.
  Future<void> _pendingNow() async {
    if (_practice) return;
    final pending = await ref.read(outboxStoreProvider).pendingRecords();
    if (!ref.mounted) return;
    _watch({
      ..._changedHere,
      for (final record in pending)
        if (record.type == RecordType.order) record.id,
    });
  }

  /// Watches the store's documents of those of [ids] among the rows read.
  void _watch(Set<String> ids) {
    if (_practice) return;
    final watched = ids.intersection({for (final row in _read) row.id});
    if (setEquals(watched, _changedHere)) return;
    _unwatch();
    _changedHere = watched;
    if (watched.isEmpty) return _show();
    _watching = ref.read(recordStoreProvider).watchOrders(watched).listen((
      documents,
    ) {
      if (!ref.mounted) return;
      _documents = {for (final document in documents) document.id: document};
      _show();
    });
  }

  void _unwatch() {
    unawaited(_watching?.cancel());
    _watching = null;
    _changedHere = const {};
    _documents = const {};
  }

  /// The rows read, each as this device has it where it changed it, in the
  /// sort's order. Nothing while the first read runs.
  void _show() {
    if (!_ready) return;
    final rows = [
      for (final row in _read)
        if (_documents[row.id] case final document?)
          row.withDocument(document)
        else
          row,
    ];
    state = state.copyWith(
      rows: state.filters.sort == HistorySort.oldest
          ? rows.reversed.toList()
          : rows,
      more: _cursor != null,
    );
  }
}

/// An order's detail (call 5): its document, and the server's JSON of it
/// when it came from the server (null when it is this device's), with the
/// server's tax invoices and notes of it (T17; empty when it is this
/// device's: the store has them).
@immutable
final class OrderDetail {
  const new({
    required this.document,
    this.serverJson,
    this.taxInvoices = const [],
  });

  final OrderDocument document;
  final Map<String, Object?>? serverJson;
  final List<TaxInvoiceDocument> taxInvoices;
}

/// The order [orderId] for its detail (call 5): the store's document while
/// a command for it waits to be sent (a refund made a moment ago), else the
/// server's (`GET orders/{id}`). Throws a [HistoryFailure].
///
/// In training, the practice order as the tablet has it, as it changes
/// (T16b): a refund shows at once.
@riverpod
Future<OrderDetail> orderDetail(Ref ref, String orderId) async {
  if (ref.watch(orderBookProvider) case PracticeOrderBook()) {
    return await switch (ref.watch(bookOrderProvider(orderId))) {
      AsyncData(value: final document?) => Future.syncValue(
        OrderDetail(document: document),
      ),
      AsyncData() => throw const HistoryNotFound(),
      AsyncError(:final error, :final stackTrace) => Error.throwWithStackTrace(
        error,
        stackTrace,
      ),
      // Read again when it lands: this future is dropped then.
      AsyncLoading() => Completer<OrderDetail>().future,
    };
  }
  final pendingHere = ref.watch(
    pendingCommandsProvider.select(
      (commands) =>
          OutboxStore.ordersOf(commands.value ?? const []).contains(orderId),
    ),
  );
  if (pendingHere) {
    final stored = await ref
        .read(recordStoreProvider)
        .read(RecordRef(RecordType.order, orderId));
    if (stored case final OrderDocument document) {
      return OrderDetail(document: document);
    }
  }
  final detail = await ref.read(orderHistoryRepositoryProvider).detail(orderId);
  return OrderDetail(
    document: detail.document,
    serverJson: detail.json,
    taxInvoices: detail.taxInvoices,
  );
}
