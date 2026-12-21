import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'orders_part.g.dart';

/// The Orders hub's parts, its segmented switch's buttons.
enum OrdersPart { incoming, queue, history }

/// The part of the Orders hub on screen (slice T15a call 11): the Queue
/// first, then the part last seen. Kept in memory only.
@Riverpod(keepAlive: true)
class ShownOrdersPart extends _$ShownOrdersPart {
  @override
  OrdersPart build() => OrdersPart.queue;

  // An action, as the app's other notifiers have.
  // ignore: use_setters_to_change_properties
  void show(OrdersPart part) => state = part;
}
