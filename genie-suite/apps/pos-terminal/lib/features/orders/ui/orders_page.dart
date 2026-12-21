import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/features/orders/domain/order_history.dart';
import 'package:pos_terminal/features/orders/domain/orders_part.dart';
import 'package:pos_terminal/features/orders/ui/history_filter_bar.dart';
import 'package:pos_terminal/features/orders/ui/history_table.dart';
import 'package:pos_terminal/features/orders/ui/order_detail_dialog.dart';
import 'package:pos_terminal/features/orders/ui/orders_hub.dart';
import 'package:pos_terminal/features/orders/ui/queue_board.dart';

/// Orders: the Orders hub on the part last seen ([shownOrdersPartProvider]).
/// The Queue is the kitchen's cards, from this tablet's store (f03, slice
/// T15a). Order history is the server's orders of the business day with
/// their filters (f04, f11, f12), each row's detail and its refund (f13,
/// f05; slice T8). Incoming is T15c's.
///
/// The shell keeps the page mounted while another tab shows, and the history
/// stays read while the Queue shows, so it is read again when it comes back
/// on screen (chosen, or its tab's [TickerMode] on again), its filters and
/// rows staying until the new ones land.
class OrdersPage extends ConsumerStatefulWidget {
  const new({super.key});

  @override
  ConsumerState<OrdersPage> createState() => _OrdersPageState();
}

class _OrdersPageState extends ConsumerState<OrdersPage> {
  /// Keeps the history from the first time it shows (its provider reads it
  /// then, and would drop it when no one listens).
  ProviderSubscription<HistoryView>? _history;

  /// Whether the history was on screen when last looked at.
  bool _historyShown = false;

  bool get _onHistory =>
      ref.read(shownOrdersPartProvider) == OrdersPart.history;

  @override
  void initState() {
    super.initState();
    ref.listenManual(shownOrdersPartProvider, (_, _) => _look());
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _look();
  }

  void _look() {
    final shown = TickerMode.valuesOf(context).enabled && _onHistory;
    if (shown && !_historyShown) {
      if (_history == null) {
        _history = ref.listenManual(orderHistoryProvider, (_, _) {});
      } else {
        // Not while the tree builds: a provider may not change then.
        unawaited(
          Future.microtask(() {
            if (!mounted) return;
            unawaited(ref.read(orderHistoryProvider.notifier).refresh());
          }),
        );
      }
    }
    _historyShown = shown;
  }

  @override
  Widget build(BuildContext context) {
    final part = ref.watch(shownOrdersPartProvider);
    return OrdersHub(
      part: part,
      body: switch (part) {
        OrdersPart.history => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const HistoryFilterBar(),
            SizedBox(height: PosTokens.of(context).space.x4),
            Expanded(
              child: HistoryTable(
                onReprint: (row) => reprintOrder(context, ref, row),
                onDetails: (row) => openOrderDetail(context, ref, row),
              ),
            ),
          ],
        ),
        OrdersPart.queue || OrdersPart.incoming => const QueueBoard(),
      },
    );
  }
}
