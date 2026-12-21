import 'package:pos_terminal/core/database/app_database.dart';

/// The dev outlet's staff (`pos:demo`), with their PINs hashed at bcrypt
/// cost 4 so a check takes a millisecond.
final StaffMember aisyah = _staff(
  'stf-aisyah',
  'HH-0142',
  'Aisyah Rahman',
  'Aisyah R.',
  'cashier',
  r'$2b$04$j8UvvOns2xZcFE/RZsc43O9L/8x0rg/n8yVDdZZSZsGF3ez8bZYjW',
  0,
);
final StaffMember faizal = _staff(
  'stf-faizal',
  'HH-0098',
  'Faizal Rahman',
  'Faizal R.',
  'outlet_manager',
  r'$2b$04$c5Dp0vlsYUV8JICP1pUqyeuN3DXmrK/Qs2RI9mQLJnT5ePKCmaAzi',
  1,
  manager: true,
);
final StaffMember hafiz = _staff(
  'stf-hafiz',
  'HH-0120',
  'Hafiz Abdullah',
  'Hafiz A.',
  'cashier',
  r'$2b$04$HM1flRv.AXTVAXaesant7.cF.USCKusIPl0iNOOwDZv/jbGnHnxte',
  2,
);
final StaffMember ken = _staff(
  'stf-ken',
  'HH-0155',
  'Ken Tan',
  'Ken T.',
  'kitchen_crew',
  r'$2b$04$ae9UINzseNZzsh8WzmarR.FJRdWht/rc6GWAxOg94I..RG8MwpxY6',
  3,
);
final StaffMember meiLing = _staff(
  'stf-meiling',
  'HH-0103',
  'Mei Ling Wong',
  'Mei Ling W.',
  'assistant_manager',
  r'$2b$04$APZuUqoFX2yDObmV6OmrOe0tawDnsu3klbyT5VWSr1sOVxbsxR46W',
  4,
  manager: true,
);
final StaffMember priya = _staff(
  'stf-priya',
  'HH-0161',
  'Priya Selvam',
  'Priya S.',
  'cashier',
  r'$2b$04$O8DsqQqrrdWxbhzAFjjrUOPpRmBtE/BpfPOeAEfIFD6vlK14adLKW',
  5,
);

/// The PINs of the staff above.
const aisyahPin = '142142';
const faizalPin = '098098';
const meiLingPin = '103103';
const priyaPin = '161161';

/// The outlet's staff, in the backend's order (by name).
final List<StaffMember> testStaff = [
  aisyah,
  faizal,
  hafiz,
  ken,
  meiLing,
  priya,
];

/// Every permission, as a manager holds them.
const managerPermissions = [
  'void_sent_line',
  'void_unpaid_order',
  'refund',
  'change_part_paid_order',
  'open_drawer',
  'cash_pickup',
  'add_float',
  'close_drawer',
  'apply_manager_discount',
  'staff_meal',
  'issue_tax_invoice',
  'start_training_mode',
  'open_counter_settings',
  'edit_floor_plan',
  'open_business_day',
  'close_business_day',
];

StaffMember _staff(
  String id,
  String code,
  String name,
  String shortName,
  String role,
  String pinHash,
  int position, {
  bool manager = false,
}) => StaffMember(
  id: id,
  code: code,
  name: name,
  shortName: shortName,
  role: role,
  permissions: manager ? managerPermissions : const [],
  pinHash: pinHash,
  pinChangedAt: DateTime.utc(2026, 11),
  position: position,
);

/// The dev tablet: Counter 1 at Mid Valley Megamall, the business day of
/// [businessDate] open; its outlet issues tax invoices unless [taxInvoices]
/// says not (T17).
PairedDevice testDevice({
  String? businessDate = '2026-12-10',
  String? businessDayStatus = 'open',
  bool taxInvoices = true,
}) => PairedDevice(
  id: 'dev-1',
  name: 'Samsung SM-X200',
  tenantId: 3,
  lastSequence: 0,
  outletId: 'out-mvm',
  outletName: 'Mid Valley Megamall',
  outletTimezone: 'Asia/Kuala_Lumpur',
  counterId: 'ctr-1',
  counterName: 'Counter 1',
  counterNumber: 1,
  lastOrderNumber: 0,
  receiptBaseUrl: 'https://receipts.example.test',
  businessDayId: businessDate == null ? null : 'bd-$businessDate',
  businessDate: businessDate,
  businessDayStatus: businessDate == null ? null : businessDayStatus,
  taxInvoices: taxInvoices,
  members: true,
  pairedAt: DateTime.utc(2026, 12),
);
