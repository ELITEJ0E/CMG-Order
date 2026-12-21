import 'package:drift/drift.dart';
import 'package:pos_terminal/core/database/app_database.dart';

/// The number for this counter's next order on [businessDate]: one more
/// than the larger of the server's last (`devices.last_order_number`, when
/// the device's business date is that date) and the counter's highest number
/// on the date in the local store, which holds the orders made offline that
/// the server does not know yet. Throws a [StateError] while not paired.
Future<int> nextOrderNumber(AppDatabase db, String businessDate) async {
  final device = await db.select(db.devices).getSingleOrNull();
  if (device == null) throw StateError('The tablet is not paired.');
  final server = device.businessDate == businessDate
      ? device.lastOrderNumber
      : 0;
  final highest = db.storedOrders.number.max();
  final local =
      await (db.selectOnly(db.storedOrders)
            ..addColumns([highest])
            ..where(
              db.storedOrders.counterId.equals(device.counterId) &
                  db.storedOrders.businessDate.equals(businessDate),
            ))
          .map((row) => row.read(highest))
          .getSingle() ??
      0;
  return (server > local ? server : local) + 1;
}
