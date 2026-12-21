import 'package:drift/drift.dart';

/// Where this device's sync stands: the last sequence number it gave a
/// command, the change feed's cursor, and whether its outbox is blocked. One
/// row while paired, keyed by the device.
@DataClassName('SyncStateRow')
class SyncState extends Table {
  @override
  String get tableName => 'sync_state';

  TextColumn get deviceId => text()();

  /// The sequence of the last command made on this device: the next one
  /// takes this plus one. Taken in the transaction that writes the command.
  IntColumn get lastIssuedSequence => integer()();

  /// The feed's `next_cursor` as of the last page applied; null before the
  /// first pull (the next pull is a snapshot).
  TextColumn get cursor => text().nullable()();

  /// The record types this app reads from the feed (`feedShape`): a cursor
  /// stored under another shape is dropped for a snapshot.
  IntColumn get feedShape => integer()();
  DateTimeColumn get pulledAt => dateTime().nullable()();
  DateTimeColumn get pushedAt => dateTime().nullable()();

  /// Why pushing stopped (a batch refused, a second sequence conflict), or
  /// null while it runs.
  TextColumn get blockedCode => text().nullable()();
  DateTimeColumn get blockedAt => dateTime().nullable()();

  @override
  Set<Column<Object>> get primaryKey => {deviceId};
}

/// The commands this device made, until the server answers each: `pending`
/// (unsent, or sent with no answer), `accepted` (answered, kept until the
/// pull after it brings the records it changed), `rejected` (kept 14 days,
/// with the server's code). Sequences are unique among the commands not
/// rejected: a rejected `command_id_conflict` gives its number back.
@DataClassName('OutboxCommand')
@TableIndex.sql(
  'CREATE UNIQUE INDEX outbox_live_sequence ON outbox (sequence) '
  "WHERE status <> 'rejected'",
)
class Outbox extends Table {
  @override
  String get tableName => 'outbox';

  TextColumn get commandId => text()();
  IntColumn get sequence => integer()();
  TextColumn get type => text()();

  /// The envelope as sent (JSON), its sequence kept current.
  TextColumn get envelope => text()();

  /// The outlet the device was paired at when the command was made.
  TextColumn get outletId => text()();

  /// `pending`, `accepted` or `rejected`.
  TextColumn get status => text()();
  DateTimeColumn get createdAt => dateTime()();
  IntColumn get attempts => integer().withDefault(const Constant(0))();
  DateTimeColumn get lastAttemptAt => dateTime().nullable()();
  TextColumn get code => text().nullable()();
  TextColumn get message => text().nullable()();

  /// A refusal's problems by JSON path (JSON object).
  TextColumn get problems => text().nullable()();
  DateTimeColumn get answeredAt => dateTime().nullable()();

  /// The records the command changed when it was applied here, as a JSON
  /// list of `{"type", "id"}` (`outbox_refs.dart`): the one its envelope
  /// names, and any applying it named (a cash payment's drawer session).
  /// Null on a row written before schema 4: its envelope names them.
  TextColumn get records => text().nullable()();

  @override
  Set<Column<Object>> get primaryKey => {commandId};
}

/// The columns every record table has: the record's document as the screens
/// show it (the server's with this device's pending commands folded on),
/// and the server's own as the feed last sent it.
mixin RecordColumns on Table {
  TextColumn get id => text()();

  /// The time of the last command applied ([document]'s `changed_at`).
  DateTimeColumn get changedAt => dateTime()();

  /// The record as the screens show it (JSON).
  TextColumn get document => text()();

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  TextColumn get serverDocument => text().nullable()();

  /// [serverDocument]'s `revision`.
  IntColumn get serverRevision => integer().nullable()();

  @override
  Set<Column<Object>> get primaryKey => {id};
}

/// The outlet's orders. The other columns are projections of [document],
/// written with it, never alone.
@DataClassName('StoredOrder')
@TableIndex(
  name: 'orders_counter_number',
  columns: {#counterId, #businessDate, #number},
)
@TableIndex(name: 'orders_status', columns: {#status})
class StoredOrders extends Table with RecordColumns {
  @override
  String get tableName => 'orders';

  TextColumn get status => text()();
  TextColumn get type => text()();
  TextColumn get counterId => text()();
  TextColumn get businessDate => text()();
  IntColumn get number => integer()();
  TextColumn get displayNumber => text()();
  DateTimeColumn get openedAt => dateTime()();
  DateTimeColumn get closedAt => dateTime().nullable()();
}

/// The outlet's business days.
@DataClassName('StoredBusinessDay')
class StoredBusinessDays extends Table with RecordColumns {
  @override
  String get tableName => 'business_days';

  TextColumn get businessDate => text().unique()();
  TextColumn get status => text()();
}

/// The outlet's drawer sessions.
@DataClassName('StoredDrawerSession')
class StoredDrawerSessions extends Table with RecordColumns {
  @override
  String get tableName => 'drawer_sessions';

  TextColumn get counterId => text()();
  TextColumn get businessDate => text()();
  TextColumn get status => text()();
}

/// The outlet's clock entries.
@DataClassName('StoredClockEntry')
class StoredClockEntries extends Table with RecordColumns {
  @override
  String get tableName => 'clock_entries';

  TextColumn get staffId => text()();
  TextColumn get businessDate => text()();
  DateTimeColumn get clockedOutAt => dateTime().nullable()();
}

/// This outlet's training sessions as the feed sends them (B15): the
/// device's own tells it whether it is in training mode (an open one).
@DataClassName('StoredTrainingSession')
class StoredTrainingSessions extends Table with RecordColumns {
  @override
  String get tableName => 'training_sessions';

  TextColumn get deviceId => text()();
  TextColumn get counterId => text()();
  DateTimeColumn get endedAt => dateTime().nullable()();
}

/// The practice orders made on this tablet in training (T16), apart from
/// the outlet's [StoredOrders] on purpose: `PracticeStore` alone writes
/// them, and no sync, feed or outbox code reads them. The server never sees
/// one. Each names its training session, so a real order can't be a row
/// here. The other columns are projections of [document], written with it.
///
/// A migration that rewrites the documents of [StoredOrders] (a field the
/// reader now requires) must rewrite these too.
@DataClassName('PracticeOrder')
@TableIndex(
  name: 'practice_orders_session_status',
  columns: {#trainingSessionId, #status},
)
class PracticeOrders extends Table {
  @override
  String get tableName => 'practice_orders';

  TextColumn get id => text()();
  TextColumn get trainingSessionId => text()();
  TextColumn get counterId => text()();
  TextColumn get businessDate => text()();
  IntColumn get number => integer()();
  TextColumn get displayNumber => text()();
  TextColumn get type => text()();
  TextColumn get status => text()();
  DateTimeColumn get openedAt => dateTime()();
  DateTimeColumn get closedAt => dateTime().nullable()();
  DateTimeColumn get changedAt => dateTime()();

  /// The order (JSON), as `OrderDocument` writes it.
  TextColumn get document => text()();

  @override
  Set<Column<Object>> get primaryKey => {id};
}

/// The outlet's tax invoices and refund notes (B14a) as the change feed
/// last sent each (`tax_invoice`): the server's record alone, which no
/// command here changes, so it is kept whole as sent, with no fold. Never
/// the buyer. The other columns are projections of [document].
@DataClassName('StoredTaxInvoice')
@TableIndex(name: 'tax_invoices_order', columns: {#orderId})
class StoredTaxInvoices extends Table {
  @override
  String get tableName => 'tax_invoices';

  TextColumn get id => text()();
  TextColumn get orderId => text()();

  /// `invoice`, `refund_note` or `credit_note`.
  TextColumn get kind => text()();

  /// `requested`, `issued`, `submitted`, `valid`, `invalid`, `cancelled`,
  /// `withdrawn` or `declined` (B14c).
  TextColumn get status => text()();
  TextColumn get number => text().nullable()();

  /// The record as the feed last sent it (JSON).
  TextColumn get document => text()();

  /// When the feed last sent it (it has no `changed_at`).
  DateTimeColumn get receivedAt => dateTime()();

  @override
  Set<Column<Object>> get primaryKey => {id};
}

/// The outlet's catalogue as `GET /catalog` served it, whole: replaced on
/// every change, parsed when read.
@DataClassName('StoredCatalog')
class StoredCatalogs extends Table {
  @override
  String get tableName => 'catalog';

  TextColumn get outletId => text()();
  TextColumn get version => text()();

  /// For `If-None-Match`.
  TextColumn get etag => text().nullable()();

  /// The catalogue's JSON.
  TextColumn get document => text()();

  /// When it was last fetched (a 200).
  DateTimeColumn get fetchedAt => dateTime()();

  /// When the server last said it is current (a 200 or a 304).
  DateTimeColumn get checkedAt => dateTime()();

  @override
  Set<Column<Object>> get primaryKey => {outletId};
}
