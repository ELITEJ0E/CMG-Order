import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/checkout/ui/checkout_page.dart';
import 'package:pos_terminal/features/sync/data/record_store.dart';

import '../features/checkout/support/orders.dart';
import 'floor_fixtures.dart';
import 'floor_screen.dart';

/// T3's order as the prototype splits it (e22–e26): its two rounds, a Spicy
/// Chicken Combo with 2× Truffle Mayo and a note, and a Classic Beef Burger
/// with cheese. RM 191.34, 4 guests; with [split] and [payments] on it.
Json t3SplitJson(
  Catalog catalog, {
  Json? split,
  List<Json> payments = const [],
}) {
  final order = t3OrderJson(
    catalog,
    number: 421,
    note: 'Nut allergy, use clean prep tongs',
    unsent: [
      tableLine(
        t3LineId(11),
        'COM-002',
        options: {'Regular Fries': 1, 'Iced Lemon Tea': 1, 'Truffle Mayo': 2},
        note: 'Sauce on the side, extra napkins',
      ),
      tableLine(t3LineId(12), 'BUR-001', options: {'Add Cheese Slice': 1}),
    ],
  );
  expect((order['bill']! as Json)['total'], t3SplitTotal);
  return {...order, 'split': split, 'payments': payments};
}

/// [t3SplitJson]'s bill.
const t3SplitTotal = 19134;

/// A stored equal split of [amounts], as [splitJson].
Json equalSplit(List<int> amounts) => splitJson(amounts);

/// The [number]th payment of a split order, a card's: [amount] of the
/// split's part [part], or of none (by amount). Not yet known to the server
/// to have been refunded.
Json partPayment(int number, int amount, {int? part}) => {
  ...paymentJson(
    id: '0193b000-0000-7000-8000-00000000d00$number',
    amount: amount,
    partId: part == null ? null : partIdOf(part),
  ),
  'receipt_token': '$number' * 32,
};

/// [partPayment] in cash: [amount] with its [rounding], out of [received].
Json partCash(
  int number,
  int amount, {
  required int rounding,
  required int received,
  int? part,
}) => {
  ...partPayment(number, amount, part: part),
  'tender': 'cash',
  'rounding': rounding,
  'received': received,
};

/// A refund of all of [partPayment] [number], made on another till.
Json partRefund(int number, int amount) => paymentRefundJson(
  id: '0193b000-0000-7000-8000-00000000e00$number',
  paymentId: '0193b000-0000-7000-8000-00000000d00$number',
  amount: amount,
);

/// T3 in Checkout, its order [order].
Future<ProviderContainer> pumpTableCheckout(
  WidgetTester tester,
  Json order, {
  required Catalog catalog,
  AppLanguage language = AppLanguage.en,
  bool photos = false,
}) async {
  final container = await pumpTable(
    tester,
    'T3',
    catalog: catalog,
    orders: [order],
    photos: photos,
    language: language,
  );
  await tester.tap(
    find.textContaining(switch (language) {
      AppLanguage.en => RegExp('^Pay (bill|RM)'),
      AppLanguage.ms => RegExp('^Bayar'),
      AppLanguage.zh => RegExp('^付|^结'),
    }),
  );
  await tester.pumpAndSettle();
  expect(find.byType(CheckoutPage), findsOne);
  return container;
}
