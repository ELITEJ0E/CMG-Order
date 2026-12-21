import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/order_screen.dart';

/// Takeaway: the Order screen on this till's takeaway ticket. Says when the
/// order on it is gone (another device or Back Office closed it); a table's
/// ticket just turns empty.
class TakeawayPage extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    ref.listen(ticketEventsProvider, (_, event) {
      if (event is OrderGone) {
        ref
            .read(toastsProvider.notifier)
            .show(context.l10n.orderGone(event.displayNumber));
      }
    });
    return const OrderScreen(source: TakeawayTicket());
  }
}
