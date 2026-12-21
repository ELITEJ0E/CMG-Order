import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'orders_badge.g.dart';

/// The count on the Orders tab: new incoming online orders (the prototype's
/// `NAV02`). Zero until the orders hub exists (T15), which feeds it.
@Riverpod(keepAlive: true)
int ordersBadgeCount(Ref ref) => 0;
