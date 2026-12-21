import 'package:pos_rules/pos_rules.dart';

/// A line of an order document, as stored.
Map<String, Object?> lineJson({
  required String id,
  required String categoryId,
  String name = 'Spicy Chicken Combo',
  int price = 2580,
  int quantity = 1,
  String status = 'unsent',
  String? discountId,
}) => {
  'id': id,
  'item_id': '0193a000-0000-7000-8000-000000300001',
  'item_code': 'COM-002',
  'category_id': categoryId,
  'name': name,
  'item_price': price,
  'unit_price': price,
  'quantity': quantity,
  'options': <Object?>[],
  'note': '',
  'takeaway': false,
  'status': status,
  'discount_id': discountId,
  'round_id': null,
  'void_reason': null,
};

/// A payment of an order document, as stored.
Map<String, Object?> paymentJson({
  required String id,
  required int amount,
  String tender = 'card',
  String? partId,
}) => {
  'id': id,
  'tender': tender,
  'amount': amount,
  'rounding': 0,
  'received': null,
  'offline': false,
  'reason': null,
  'provider': null,
  'provider_name': null,
  'approval_code': null,
  'trace_number': null,
  'reference': null,
  'staff_id': '0193a000-0000-7000-8000-000000000101',
  'taken_at': '2026-12-10T06:33:05.120Z',
  'business_date': '2026-12-10',
  'counter_id': '0193a000-0000-7000-8000-000000000011',
  'drawer_session_id': null,
  'part_id': partId,
  'receipt_token': null,
};

/// A refund of [amount] of payment [paymentId] with no lines, as stored.
Map<String, Object?> paymentRefundJson({
  required String id,
  required String paymentId,
  required int amount,
  String tender = 'card',
}) => {
  'id': id,
  'kind': 'payment',
  'lines': <Object?>[],
  'bill': null,
  'payments': [
    {
      'payment_id': paymentId,
      'tender': tender,
      'amount': amount,
      'rounding': 0,
    },
  ],
  'reason': 'Customer cancelled',
  'business_date': '2026-12-10',
  'staff_id': '0193a000-0000-7000-8000-000000000101',
  'approved_by': '0193a000-0000-7000-8000-000000000102',
  'refunded_at': '2026-12-10T06:34:05.120Z',
  'counter_id': '0193a000-0000-7000-8000-000000000011',
  'drawer_session_id': null,
  'command_id': '0193b000-0000-7000-8000-00000000e0f0',
};

/// The ID of a split's [number]th part, from 1 ([splitJson]).
String partIdOf(int number) => '0193b000-0000-7000-8000-00000000c00$number';

/// A split by [mode] with equal parts of [amounts], as stored.
Map<String, Object?> splitJson(List<int> amounts, {String mode = 'equal'}) => {
  'id': '0193b000-0000-7000-8000-00000000c000',
  'mode': mode,
  'parts': [
    for (final (index, amount) in amounts.indexed)
      {
        'id': partIdOf(index + 1),
        'amount': amount,
        'lines': <Object?>[],
        'bill': null,
      },
  ],
  'set_at': '2026-12-10T06:32:05.120Z',
  'set_by': '0193a000-0000-7000-8000-000000000101',
};

/// An open order document of [type] with [lines], [discounts], [payments],
/// [refunds], [split] and a bill of [total] (the bill's other figures as
/// given).
OrderDocument orderOf({
  List<Map<String, Object?>> lines = const [],
  List<Map<String, Object?>> discounts = const [],
  List<Map<String, Object?>> payments = const [],
  List<Map<String, Object?>> refunds = const [],
  Map<String, Object?>? split,
  String type = 'takeaway',
  String status = 'open',
  int total = 2735,
  int discount = 0,
}) {
  final bill = {
    'gross': total,
    'discount': discount,
    'net': total,
    'service_charge': 0,
    'tax': 0,
    'total': total,
  };
  return RecordDocument.fromJson(RecordType.order, {
    'id': '0193b000-0000-7000-8000-00000000a001',
    'outlet_id': '0193a000-0000-7000-8000-000000000001',
    'counter_id': '0193a000-0000-7000-8000-000000000011',
    'device_id': '0193a000-0000-7000-8000-000000000021',
    'type': type,
    'number': 421,
    'display_number': 'T1-0421',
    'business_date': '2026-12-10',
    'closed_business_date': null,
    'status': status,
    'note': '',
    'lines': lines,
    'discounts': discounts,
    'payments': payments,
    'bill': bill,
    'server_bill': bill,
    'flags': <Object?>[],
    'cancel_reason': null,
    'void_reason': null,
    'receipt_token': null,
    'receipts': <Object?>[],
    'refunds': refunds,
    'split': split,
    'member': null,
    'tax_invoice': null,
    'training_session_id': null,
    'table_id': null,
    'guests': null,
    'seated_at': null,
    'rounds': <Object?>[],
    'bill_printed_at': null,
    'bill_printed_by': null,
    'merged_into': null,
    'opened_by': '0193a000-0000-7000-8000-000000000101',
    'opened_at': '2026-12-10T06:31:05.120Z',
    'held_at': null,
    'closed_at': null,
    'closed_by': null,
    'changed_at': '2026-12-10T06:32:05.120Z',
    'revision': 2,
  }) as OrderDocument;
}
