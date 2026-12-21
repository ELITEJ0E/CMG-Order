import 'dart:convert';

import 'package:drift/drift.dart';

/// This device, as pairing and `GET /device` describe it: one row while the
/// device is paired, none before.
@DataClassName('PairedDevice')
class Devices extends Table {
  TextColumn get id => text()();
  TextColumn get name => text()();
  IntColumn get tenantId => integer()();

  /// The sequence of the last command the server took from this device.
  IntColumn get lastSequence => integer()();
  TextColumn get outletId => text()();
  TextColumn get outletName => text()();

  /// An IANA zone: the outlet's business day runs in it.
  TextColumn get outletTimezone => text()();
  TextColumn get counterId => text()();
  TextColumn get counterName => text()();
  IntColumn get counterNumber => integer()();

  /// The highest order number the server has for the counter.
  IntColumn get lastOrderNumber => integer()();
  TextColumn get receiptBaseUrl => text()();

  /// The outlet's business day as the server last said (its latest open
  /// one, else its latest): null before the outlet's first.
  TextColumn get businessDayId => text().nullable()();

  /// The date sales are filed under, `yyyy-MM-dd`.
  TextColumn get businessDate => text().nullable()();

  /// `open` or `closed`, as sent.
  TextColumn get businessDayStatus => text().nullable()();

  /// The `ETag` of the staff list held in [StaffMembers], for
  /// `If-None-Match`.
  TextColumn get staffEtag => text().nullable()();

  /// Whether the outlet issues full tax invoices (B14a: it has a supplier
  /// with e-invoicing on), as `GET /device`'s `tax_invoices` last said: only
  /// then does the device send `TaxInvoiceRequested`.
  BoolColumn get taxInvoices => boolean().withDefault(const Constant(false))();

  /// Whether the Tenant has the CDP, so orders can take a member (B11), as
  /// `GET /device`'s `members` last said.
  BoolColumn get members => boolean().withDefault(const Constant(false))();
  DateTimeColumn get pairedAt => dateTime()();

  @override
  Set<Column<Object>> get primaryKey => {id};
}

/// The outlet's active staff, as `GET /staff` lists them, with each PIN's
/// bcrypt hash for signing in offline. The hashes live here and in memory
/// only.
@DataClassName('StaffMember')
class StaffMembers extends Table {
  @override
  String get tableName => 'staff';

  TextColumn get id => text()();
  TextColumn get code => text()();
  TextColumn get name => text()();
  TextColumn get shortName => text()();

  /// The role's wire value (`cashier`, `outlet_manager`, …), kept as sent so
  /// a role a newer backend adds survives until the app knows it.
  TextColumn get role => text()();

  /// The permissions' wire values, as a JSON array.
  TextColumn get permissions => text().map(const StringListConverter())();
  TextColumn get pinHash => text()();
  DateTimeColumn get pinChangedAt => dateTime()();

  /// The list's order (by name, then ID, as the backend sends it).
  IntColumn get position => integer()();

  @override
  Set<Column<Object>> get primaryKey => {id};
}

/// A list of strings as a JSON array.
class StringListConverter extends TypeConverter<List<String>, String> {
  const new();

  @override
  List<String> fromSql(String fromDb) =>
      (jsonDecode(fromDb) as List<Object?>).whereType<String>().toList();

  @override
  String toSql(List<String> value) => jsonEncode(value);
}
