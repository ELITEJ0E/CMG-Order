// dart format width=80
// ignore_for_file: type=lint
import 'package:drift/drift.dart' as i0;
import 'package:pos_terminal/core/database/sync_tables.drift.dart' as i1;
import 'package:pos_terminal/core/database/sync_tables.dart' as i2;
import 'package:drift/src/runtime/query_builder/query_builder.dart' as i3;

typedef $$SyncStateTableCreateCompanionBuilder =
    i1.SyncStateCompanion Function({
      required String deviceId,
      required int lastIssuedSequence,
      i0.Value<String?> cursor,
      required int feedShape,
      i0.Value<DateTime?> pulledAt,
      i0.Value<DateTime?> pushedAt,
      i0.Value<String?> blockedCode,
      i0.Value<DateTime?> blockedAt,
      i0.Value<int> rowid,
    });
typedef $$SyncStateTableUpdateCompanionBuilder =
    i1.SyncStateCompanion Function({
      i0.Value<String> deviceId,
      i0.Value<int> lastIssuedSequence,
      i0.Value<String?> cursor,
      i0.Value<int> feedShape,
      i0.Value<DateTime?> pulledAt,
      i0.Value<DateTime?> pushedAt,
      i0.Value<String?> blockedCode,
      i0.Value<DateTime?> blockedAt,
      i0.Value<int> rowid,
    });

class $$SyncStateTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$SyncStateTable> {
  $$SyncStateTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get deviceId => $composableBuilder(
    column: $table.deviceId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get lastIssuedSequence => $composableBuilder(
    column: $table.lastIssuedSequence,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get cursor => $composableBuilder(
    column: $table.cursor,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get feedShape => $composableBuilder(
    column: $table.feedShape,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get pulledAt => $composableBuilder(
    column: $table.pulledAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get pushedAt => $composableBuilder(
    column: $table.pushedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get blockedCode => $composableBuilder(
    column: $table.blockedCode,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get blockedAt => $composableBuilder(
    column: $table.blockedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$SyncStateTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$SyncStateTable> {
  $$SyncStateTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get deviceId => $composableBuilder(
    column: $table.deviceId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get lastIssuedSequence => $composableBuilder(
    column: $table.lastIssuedSequence,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get cursor => $composableBuilder(
    column: $table.cursor,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get feedShape => $composableBuilder(
    column: $table.feedShape,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get pulledAt => $composableBuilder(
    column: $table.pulledAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get pushedAt => $composableBuilder(
    column: $table.pushedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get blockedCode => $composableBuilder(
    column: $table.blockedCode,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get blockedAt => $composableBuilder(
    column: $table.blockedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$SyncStateTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$SyncStateTable> {
  $$SyncStateTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get deviceId =>
      $composableBuilder(column: $table.deviceId, builder: (column) => column);

  i0.GeneratedColumn<int> get lastIssuedSequence => $composableBuilder(
    column: $table.lastIssuedSequence,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get cursor =>
      $composableBuilder(column: $table.cursor, builder: (column) => column);

  i0.GeneratedColumn<int> get feedShape =>
      $composableBuilder(column: $table.feedShape, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get pulledAt =>
      $composableBuilder(column: $table.pulledAt, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get pushedAt =>
      $composableBuilder(column: $table.pushedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get blockedCode => $composableBuilder(
    column: $table.blockedCode,
    builder: (column) => column,
  );

  i0.GeneratedColumn<DateTime> get blockedAt =>
      $composableBuilder(column: $table.blockedAt, builder: (column) => column);
}

class $$SyncStateTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$SyncStateTable,
          i1.SyncStateRow,
          i1.$$SyncStateTableFilterComposer,
          i1.$$SyncStateTableOrderingComposer,
          i1.$$SyncStateTableAnnotationComposer,
          $$SyncStateTableCreateCompanionBuilder,
          $$SyncStateTableUpdateCompanionBuilder,
          (
            i1.SyncStateRow,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$SyncStateTable,
              i1.SyncStateRow
            >,
          ),
          i1.SyncStateRow,
          i0.PrefetchHooks Function()
        > {
  $$SyncStateTableTableManager(
    i0.GeneratedDatabase db,
    i1.$SyncStateTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$SyncStateTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$SyncStateTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$SyncStateTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> deviceId = const i0.Value.absent(),
                i0.Value<int> lastIssuedSequence = const i0.Value.absent(),
                i0.Value<String?> cursor = const i0.Value.absent(),
                i0.Value<int> feedShape = const i0.Value.absent(),
                i0.Value<DateTime?> pulledAt = const i0.Value.absent(),
                i0.Value<DateTime?> pushedAt = const i0.Value.absent(),
                i0.Value<String?> blockedCode = const i0.Value.absent(),
                i0.Value<DateTime?> blockedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.SyncStateCompanion(
                deviceId: deviceId,
                lastIssuedSequence: lastIssuedSequence,
                cursor: cursor,
                feedShape: feedShape,
                pulledAt: pulledAt,
                pushedAt: pushedAt,
                blockedCode: blockedCode,
                blockedAt: blockedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String deviceId,
                required int lastIssuedSequence,
                i0.Value<String?> cursor = const i0.Value.absent(),
                required int feedShape,
                i0.Value<DateTime?> pulledAt = const i0.Value.absent(),
                i0.Value<DateTime?> pushedAt = const i0.Value.absent(),
                i0.Value<String?> blockedCode = const i0.Value.absent(),
                i0.Value<DateTime?> blockedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.SyncStateCompanion.insert(
                deviceId: deviceId,
                lastIssuedSequence: lastIssuedSequence,
                cursor: cursor,
                feedShape: feedShape,
                pulledAt: pulledAt,
                pushedAt: pushedAt,
                blockedCode: blockedCode,
                blockedAt: blockedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$SyncStateTable, i1.SyncStateRow>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$SyncStateTable,
                    i1.SyncStateRow
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$SyncStateTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$SyncStateTable,
      i1.SyncStateRow,
      i1.$$SyncStateTableFilterComposer,
      i1.$$SyncStateTableOrderingComposer,
      i1.$$SyncStateTableAnnotationComposer,
      $$SyncStateTableCreateCompanionBuilder,
      $$SyncStateTableUpdateCompanionBuilder,
      (
        i1.SyncStateRow,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$SyncStateTable,
          i1.SyncStateRow
        >,
      ),
      i1.SyncStateRow,
      i0.PrefetchHooks Function()
    >;
typedef $$OutboxTableCreateCompanionBuilder = i1.OutboxCompanion Function({
  required String commandId,
  required int sequence,
  required String type,
  required String envelope,
  required String outletId,
  required String status,
  required DateTime createdAt,
  i0.Value<int> attempts,
  i0.Value<DateTime?> lastAttemptAt,
  i0.Value<String?> code,
  i0.Value<String?> message,
  i0.Value<String?> problems,
  i0.Value<DateTime?> answeredAt,
  i0.Value<String?> records,
  i0.Value<int> rowid,
});
typedef $$OutboxTableUpdateCompanionBuilder = i1.OutboxCompanion Function({
  i0.Value<String> commandId,
  i0.Value<int> sequence,
  i0.Value<String> type,
  i0.Value<String> envelope,
  i0.Value<String> outletId,
  i0.Value<String> status,
  i0.Value<DateTime> createdAt,
  i0.Value<int> attempts,
  i0.Value<DateTime?> lastAttemptAt,
  i0.Value<String?> code,
  i0.Value<String?> message,
  i0.Value<String?> problems,
  i0.Value<DateTime?> answeredAt,
  i0.Value<String?> records,
  i0.Value<int> rowid,
});

class $$OutboxTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$OutboxTable> {
  $$OutboxTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get commandId => $composableBuilder(
    column: $table.commandId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get sequence => $composableBuilder(
    column: $table.sequence,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get envelope => $composableBuilder(
    column: $table.envelope,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get createdAt => $composableBuilder(
    column: $table.createdAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get attempts => $composableBuilder(
    column: $table.attempts,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get lastAttemptAt => $composableBuilder(
    column: $table.lastAttemptAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get code => $composableBuilder(
    column: $table.code,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get message => $composableBuilder(
    column: $table.message,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get problems => $composableBuilder(
    column: $table.problems,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get answeredAt => $composableBuilder(
    column: $table.answeredAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get records => $composableBuilder(
    column: $table.records,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$OutboxTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$OutboxTable> {
  $$OutboxTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get commandId => $composableBuilder(
    column: $table.commandId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get sequence => $composableBuilder(
    column: $table.sequence,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get envelope => $composableBuilder(
    column: $table.envelope,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get createdAt => $composableBuilder(
    column: $table.createdAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get attempts => $composableBuilder(
    column: $table.attempts,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get lastAttemptAt => $composableBuilder(
    column: $table.lastAttemptAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get code => $composableBuilder(
    column: $table.code,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get message => $composableBuilder(
    column: $table.message,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get problems => $composableBuilder(
    column: $table.problems,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get answeredAt => $composableBuilder(
    column: $table.answeredAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get records => $composableBuilder(
    column: $table.records,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$OutboxTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$OutboxTable> {
  $$OutboxTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get commandId =>
      $composableBuilder(column: $table.commandId, builder: (column) => column);

  i0.GeneratedColumn<int> get sequence =>
      $composableBuilder(column: $table.sequence, builder: (column) => column);

  i0.GeneratedColumn<String> get type =>
      $composableBuilder(column: $table.type, builder: (column) => column);

  i0.GeneratedColumn<String> get envelope =>
      $composableBuilder(column: $table.envelope, builder: (column) => column);

  i0.GeneratedColumn<String> get outletId =>
      $composableBuilder(column: $table.outletId, builder: (column) => column);

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get createdAt =>
      $composableBuilder(column: $table.createdAt, builder: (column) => column);

  i0.GeneratedColumn<int> get attempts =>
      $composableBuilder(column: $table.attempts, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get lastAttemptAt => $composableBuilder(
    column: $table.lastAttemptAt,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get code =>
      $composableBuilder(column: $table.code, builder: (column) => column);

  i0.GeneratedColumn<String> get message =>
      $composableBuilder(column: $table.message, builder: (column) => column);

  i0.GeneratedColumn<String> get problems =>
      $composableBuilder(column: $table.problems, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get answeredAt => $composableBuilder(
    column: $table.answeredAt,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get records =>
      $composableBuilder(column: $table.records, builder: (column) => column);
}

class $$OutboxTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$OutboxTable,
          i1.OutboxCommand,
          i1.$$OutboxTableFilterComposer,
          i1.$$OutboxTableOrderingComposer,
          i1.$$OutboxTableAnnotationComposer,
          $$OutboxTableCreateCompanionBuilder,
          $$OutboxTableUpdateCompanionBuilder,
          (
            i1.OutboxCommand,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$OutboxTable,
              i1.OutboxCommand
            >,
          ),
          i1.OutboxCommand,
          i0.PrefetchHooks Function()
        > {
  $$OutboxTableTableManager(i0.GeneratedDatabase db, i1.$OutboxTable table)
    : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$OutboxTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$OutboxTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$OutboxTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> commandId = const i0.Value.absent(),
                i0.Value<int> sequence = const i0.Value.absent(),
                i0.Value<String> type = const i0.Value.absent(),
                i0.Value<String> envelope = const i0.Value.absent(),
                i0.Value<String> outletId = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<DateTime> createdAt = const i0.Value.absent(),
                i0.Value<int> attempts = const i0.Value.absent(),
                i0.Value<DateTime?> lastAttemptAt = const i0.Value.absent(),
                i0.Value<String?> code = const i0.Value.absent(),
                i0.Value<String?> message = const i0.Value.absent(),
                i0.Value<String?> problems = const i0.Value.absent(),
                i0.Value<DateTime?> answeredAt = const i0.Value.absent(),
                i0.Value<String?> records = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.OutboxCompanion(
                commandId: commandId,
                sequence: sequence,
                type: type,
                envelope: envelope,
                outletId: outletId,
                status: status,
                createdAt: createdAt,
                attempts: attempts,
                lastAttemptAt: lastAttemptAt,
                code: code,
                message: message,
                problems: problems,
                answeredAt: answeredAt,
                records: records,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String commandId,
                required int sequence,
                required String type,
                required String envelope,
                required String outletId,
                required String status,
                required DateTime createdAt,
                i0.Value<int> attempts = const i0.Value.absent(),
                i0.Value<DateTime?> lastAttemptAt = const i0.Value.absent(),
                i0.Value<String?> code = const i0.Value.absent(),
                i0.Value<String?> message = const i0.Value.absent(),
                i0.Value<String?> problems = const i0.Value.absent(),
                i0.Value<DateTime?> answeredAt = const i0.Value.absent(),
                i0.Value<String?> records = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.OutboxCompanion.insert(
                commandId: commandId,
                sequence: sequence,
                type: type,
                envelope: envelope,
                outletId: outletId,
                status: status,
                createdAt: createdAt,
                attempts: attempts,
                lastAttemptAt: lastAttemptAt,
                code: code,
                message: message,
                problems: problems,
                answeredAt: answeredAt,
                records: records,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$OutboxTable, i1.OutboxCommand>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$OutboxTable,
                    i1.OutboxCommand
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$OutboxTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$OutboxTable,
      i1.OutboxCommand,
      i1.$$OutboxTableFilterComposer,
      i1.$$OutboxTableOrderingComposer,
      i1.$$OutboxTableAnnotationComposer,
      $$OutboxTableCreateCompanionBuilder,
      $$OutboxTableUpdateCompanionBuilder,
      (
        i1.OutboxCommand,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$OutboxTable,
          i1.OutboxCommand
        >,
      ),
      i1.OutboxCommand,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredOrdersTableCreateCompanionBuilder =
    i1.StoredOrdersCompanion Function({
      required String id,
      required DateTime changedAt,
      required String document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      required String status,
      required String type,
      required String counterId,
      required String businessDate,
      required int number,
      required String displayNumber,
      required DateTime openedAt,
      i0.Value<DateTime?> closedAt,
      i0.Value<int> rowid,
    });
typedef $$StoredOrdersTableUpdateCompanionBuilder =
    i1.StoredOrdersCompanion Function({
      i0.Value<String> id,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      i0.Value<String> status,
      i0.Value<String> type,
      i0.Value<String> counterId,
      i0.Value<String> businessDate,
      i0.Value<int> number,
      i0.Value<String> displayNumber,
      i0.Value<DateTime> openedAt,
      i0.Value<DateTime?> closedAt,
      i0.Value<int> rowid,
    });

class $$StoredOrdersTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredOrdersTable> {
  $$StoredOrdersTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get openedAt => $composableBuilder(
    column: $table.openedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get closedAt => $composableBuilder(
    column: $table.closedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredOrdersTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredOrdersTable> {
  $$StoredOrdersTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get openedAt => $composableBuilder(
    column: $table.openedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get closedAt => $composableBuilder(
    column: $table.closedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredOrdersTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredOrdersTable> {
  $$StoredOrdersTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);

  i0.GeneratedColumn<String> get type =>
      $composableBuilder(column: $table.type, builder: (column) => column);

  i0.GeneratedColumn<String> get counterId =>
      $composableBuilder(column: $table.counterId, builder: (column) => column);

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get number =>
      $composableBuilder(column: $table.number, builder: (column) => column);

  i0.GeneratedColumn<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => column,
  );

  i0.GeneratedColumn<DateTime> get openedAt =>
      $composableBuilder(column: $table.openedAt, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get closedAt =>
      $composableBuilder(column: $table.closedAt, builder: (column) => column);
}

class $$StoredOrdersTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredOrdersTable,
          i1.StoredOrder,
          i1.$$StoredOrdersTableFilterComposer,
          i1.$$StoredOrdersTableOrderingComposer,
          i1.$$StoredOrdersTableAnnotationComposer,
          $$StoredOrdersTableCreateCompanionBuilder,
          $$StoredOrdersTableUpdateCompanionBuilder,
          (
            i1.StoredOrder,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredOrdersTable,
              i1.StoredOrder
            >,
          ),
          i1.StoredOrder,
          i0.PrefetchHooks Function()
        > {
  $$StoredOrdersTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredOrdersTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StoredOrdersTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$StoredOrdersTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$StoredOrdersTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<String> type = const i0.Value.absent(),
                i0.Value<String> counterId = const i0.Value.absent(),
                i0.Value<String> businessDate = const i0.Value.absent(),
                i0.Value<int> number = const i0.Value.absent(),
                i0.Value<String> displayNumber = const i0.Value.absent(),
                i0.Value<DateTime> openedAt = const i0.Value.absent(),
                i0.Value<DateTime?> closedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredOrdersCompanion(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                status: status,
                type: type,
                counterId: counterId,
                businessDate: businessDate,
                number: number,
                displayNumber: displayNumber,
                openedAt: openedAt,
                closedAt: closedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required DateTime changedAt,
                required String document,
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                required String status,
                required String type,
                required String counterId,
                required String businessDate,
                required int number,
                required String displayNumber,
                required DateTime openedAt,
                i0.Value<DateTime?> closedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredOrdersCompanion.insert(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                status: status,
                type: type,
                counterId: counterId,
                businessDate: businessDate,
                number: number,
                displayNumber: displayNumber,
                openedAt: openedAt,
                closedAt: closedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$StoredOrdersTable, i1.StoredOrder>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredOrdersTable,
                    i1.StoredOrder
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredOrdersTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredOrdersTable,
      i1.StoredOrder,
      i1.$$StoredOrdersTableFilterComposer,
      i1.$$StoredOrdersTableOrderingComposer,
      i1.$$StoredOrdersTableAnnotationComposer,
      $$StoredOrdersTableCreateCompanionBuilder,
      $$StoredOrdersTableUpdateCompanionBuilder,
      (
        i1.StoredOrder,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredOrdersTable,
          i1.StoredOrder
        >,
      ),
      i1.StoredOrder,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredBusinessDaysTableCreateCompanionBuilder =
    i1.StoredBusinessDaysCompanion Function({
      required String id,
      required DateTime changedAt,
      required String document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      required String businessDate,
      required String status,
      i0.Value<int> rowid,
    });
typedef $$StoredBusinessDaysTableUpdateCompanionBuilder =
    i1.StoredBusinessDaysCompanion Function({
      i0.Value<String> id,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      i0.Value<String> businessDate,
      i0.Value<String> status,
      i0.Value<int> rowid,
    });

class $$StoredBusinessDaysTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredBusinessDaysTable> {
  $$StoredBusinessDaysTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredBusinessDaysTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredBusinessDaysTable> {
  $$StoredBusinessDaysTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredBusinessDaysTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredBusinessDaysTable> {
  $$StoredBusinessDaysTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);
}

class $$StoredBusinessDaysTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredBusinessDaysTable,
          i1.StoredBusinessDay,
          i1.$$StoredBusinessDaysTableFilterComposer,
          i1.$$StoredBusinessDaysTableOrderingComposer,
          i1.$$StoredBusinessDaysTableAnnotationComposer,
          $$StoredBusinessDaysTableCreateCompanionBuilder,
          $$StoredBusinessDaysTableUpdateCompanionBuilder,
          (
            i1.StoredBusinessDay,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredBusinessDaysTable,
              i1.StoredBusinessDay
            >,
          ),
          i1.StoredBusinessDay,
          i0.PrefetchHooks Function()
        > {
  $$StoredBusinessDaysTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredBusinessDaysTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () => i1
              .$$StoredBusinessDaysTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$StoredBusinessDaysTableOrderingComposer(
                $db: db,
                $table: table,
              ),
          createComputedFieldComposer: () =>
              i1.$$StoredBusinessDaysTableAnnotationComposer(
                $db: db,
                $table: table,
              ),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                i0.Value<String> businessDate = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredBusinessDaysCompanion(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                businessDate: businessDate,
                status: status,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required DateTime changedAt,
                required String document,
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                required String businessDate,
                required String status,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredBusinessDaysCompanion.insert(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                businessDate: businessDate,
                status: status,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<
                    i1.$StoredBusinessDaysTable,
                    i1.StoredBusinessDay
                  >(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredBusinessDaysTable,
                    i1.StoredBusinessDay
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredBusinessDaysTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredBusinessDaysTable,
      i1.StoredBusinessDay,
      i1.$$StoredBusinessDaysTableFilterComposer,
      i1.$$StoredBusinessDaysTableOrderingComposer,
      i1.$$StoredBusinessDaysTableAnnotationComposer,
      $$StoredBusinessDaysTableCreateCompanionBuilder,
      $$StoredBusinessDaysTableUpdateCompanionBuilder,
      (
        i1.StoredBusinessDay,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredBusinessDaysTable,
          i1.StoredBusinessDay
        >,
      ),
      i1.StoredBusinessDay,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredDrawerSessionsTableCreateCompanionBuilder =
    i1.StoredDrawerSessionsCompanion Function({
      required String id,
      required DateTime changedAt,
      required String document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      required String counterId,
      required String businessDate,
      required String status,
      i0.Value<int> rowid,
    });
typedef $$StoredDrawerSessionsTableUpdateCompanionBuilder =
    i1.StoredDrawerSessionsCompanion Function({
      i0.Value<String> id,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      i0.Value<String> counterId,
      i0.Value<String> businessDate,
      i0.Value<String> status,
      i0.Value<int> rowid,
    });

class $$StoredDrawerSessionsTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredDrawerSessionsTable> {
  $$StoredDrawerSessionsTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredDrawerSessionsTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredDrawerSessionsTable> {
  $$StoredDrawerSessionsTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredDrawerSessionsTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredDrawerSessionsTable> {
  $$StoredDrawerSessionsTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get counterId =>
      $composableBuilder(column: $table.counterId, builder: (column) => column);

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);
}

class $$StoredDrawerSessionsTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredDrawerSessionsTable,
          i1.StoredDrawerSession,
          i1.$$StoredDrawerSessionsTableFilterComposer,
          i1.$$StoredDrawerSessionsTableOrderingComposer,
          i1.$$StoredDrawerSessionsTableAnnotationComposer,
          $$StoredDrawerSessionsTableCreateCompanionBuilder,
          $$StoredDrawerSessionsTableUpdateCompanionBuilder,
          (
            i1.StoredDrawerSession,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredDrawerSessionsTable,
              i1.StoredDrawerSession
            >,
          ),
          i1.StoredDrawerSession,
          i0.PrefetchHooks Function()
        > {
  $$StoredDrawerSessionsTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredDrawerSessionsTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StoredDrawerSessionsTableFilterComposer(
                $db: db,
                $table: table,
              ),
          createOrderingComposer: () =>
              i1.$$StoredDrawerSessionsTableOrderingComposer(
                $db: db,
                $table: table,
              ),
          createComputedFieldComposer: () =>
              i1.$$StoredDrawerSessionsTableAnnotationComposer(
                $db: db,
                $table: table,
              ),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                i0.Value<String> counterId = const i0.Value.absent(),
                i0.Value<String> businessDate = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredDrawerSessionsCompanion(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                counterId: counterId,
                businessDate: businessDate,
                status: status,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required DateTime changedAt,
                required String document,
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                required String counterId,
                required String businessDate,
                required String status,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredDrawerSessionsCompanion.insert(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                counterId: counterId,
                businessDate: businessDate,
                status: status,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<
                    i1.$StoredDrawerSessionsTable,
                    i1.StoredDrawerSession
                  >(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredDrawerSessionsTable,
                    i1.StoredDrawerSession
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredDrawerSessionsTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredDrawerSessionsTable,
      i1.StoredDrawerSession,
      i1.$$StoredDrawerSessionsTableFilterComposer,
      i1.$$StoredDrawerSessionsTableOrderingComposer,
      i1.$$StoredDrawerSessionsTableAnnotationComposer,
      $$StoredDrawerSessionsTableCreateCompanionBuilder,
      $$StoredDrawerSessionsTableUpdateCompanionBuilder,
      (
        i1.StoredDrawerSession,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredDrawerSessionsTable,
          i1.StoredDrawerSession
        >,
      ),
      i1.StoredDrawerSession,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredClockEntriesTableCreateCompanionBuilder =
    i1.StoredClockEntriesCompanion Function({
      required String id,
      required DateTime changedAt,
      required String document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      required String staffId,
      required String businessDate,
      i0.Value<DateTime?> clockedOutAt,
      i0.Value<int> rowid,
    });
typedef $$StoredClockEntriesTableUpdateCompanionBuilder =
    i1.StoredClockEntriesCompanion Function({
      i0.Value<String> id,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      i0.Value<String> staffId,
      i0.Value<String> businessDate,
      i0.Value<DateTime?> clockedOutAt,
      i0.Value<int> rowid,
    });

class $$StoredClockEntriesTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredClockEntriesTable> {
  $$StoredClockEntriesTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get staffId => $composableBuilder(
    column: $table.staffId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get clockedOutAt => $composableBuilder(
    column: $table.clockedOutAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredClockEntriesTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredClockEntriesTable> {
  $$StoredClockEntriesTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get staffId => $composableBuilder(
    column: $table.staffId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get clockedOutAt => $composableBuilder(
    column: $table.clockedOutAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredClockEntriesTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredClockEntriesTable> {
  $$StoredClockEntriesTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get staffId =>
      $composableBuilder(column: $table.staffId, builder: (column) => column);

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<DateTime> get clockedOutAt => $composableBuilder(
    column: $table.clockedOutAt,
    builder: (column) => column,
  );
}

class $$StoredClockEntriesTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredClockEntriesTable,
          i1.StoredClockEntry,
          i1.$$StoredClockEntriesTableFilterComposer,
          i1.$$StoredClockEntriesTableOrderingComposer,
          i1.$$StoredClockEntriesTableAnnotationComposer,
          $$StoredClockEntriesTableCreateCompanionBuilder,
          $$StoredClockEntriesTableUpdateCompanionBuilder,
          (
            i1.StoredClockEntry,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredClockEntriesTable,
              i1.StoredClockEntry
            >,
          ),
          i1.StoredClockEntry,
          i0.PrefetchHooks Function()
        > {
  $$StoredClockEntriesTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredClockEntriesTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () => i1
              .$$StoredClockEntriesTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$StoredClockEntriesTableOrderingComposer(
                $db: db,
                $table: table,
              ),
          createComputedFieldComposer: () =>
              i1.$$StoredClockEntriesTableAnnotationComposer(
                $db: db,
                $table: table,
              ),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                i0.Value<String> staffId = const i0.Value.absent(),
                i0.Value<String> businessDate = const i0.Value.absent(),
                i0.Value<DateTime?> clockedOutAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredClockEntriesCompanion(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                staffId: staffId,
                businessDate: businessDate,
                clockedOutAt: clockedOutAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required DateTime changedAt,
                required String document,
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                required String staffId,
                required String businessDate,
                i0.Value<DateTime?> clockedOutAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredClockEntriesCompanion.insert(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                staffId: staffId,
                businessDate: businessDate,
                clockedOutAt: clockedOutAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$StoredClockEntriesTable, i1.StoredClockEntry>(
                    table,
                  ),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredClockEntriesTable,
                    i1.StoredClockEntry
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredClockEntriesTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredClockEntriesTable,
      i1.StoredClockEntry,
      i1.$$StoredClockEntriesTableFilterComposer,
      i1.$$StoredClockEntriesTableOrderingComposer,
      i1.$$StoredClockEntriesTableAnnotationComposer,
      $$StoredClockEntriesTableCreateCompanionBuilder,
      $$StoredClockEntriesTableUpdateCompanionBuilder,
      (
        i1.StoredClockEntry,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredClockEntriesTable,
          i1.StoredClockEntry
        >,
      ),
      i1.StoredClockEntry,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredTrainingSessionsTableCreateCompanionBuilder =
    i1.StoredTrainingSessionsCompanion Function({
      required String id,
      required DateTime changedAt,
      required String document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      required String deviceId,
      required String counterId,
      i0.Value<DateTime?> endedAt,
      i0.Value<int> rowid,
    });
typedef $$StoredTrainingSessionsTableUpdateCompanionBuilder =
    i1.StoredTrainingSessionsCompanion Function({
      i0.Value<String> id,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<String?> serverDocument,
      i0.Value<int?> serverRevision,
      i0.Value<String> deviceId,
      i0.Value<String> counterId,
      i0.Value<DateTime?> endedAt,
      i0.Value<int> rowid,
    });

class $$StoredTrainingSessionsTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTrainingSessionsTable> {
  $$StoredTrainingSessionsTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get deviceId => $composableBuilder(
    column: $table.deviceId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get endedAt => $composableBuilder(
    column: $table.endedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredTrainingSessionsTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTrainingSessionsTable> {
  $$StoredTrainingSessionsTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get deviceId => $composableBuilder(
    column: $table.deviceId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get endedAt => $composableBuilder(
    column: $table.endedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredTrainingSessionsTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTrainingSessionsTable> {
  $$StoredTrainingSessionsTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<String> get serverDocument => $composableBuilder(
    column: $table.serverDocument,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get serverRevision => $composableBuilder(
    column: $table.serverRevision,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get deviceId =>
      $composableBuilder(column: $table.deviceId, builder: (column) => column);

  i0.GeneratedColumn<String> get counterId =>
      $composableBuilder(column: $table.counterId, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get endedAt =>
      $composableBuilder(column: $table.endedAt, builder: (column) => column);
}

class $$StoredTrainingSessionsTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredTrainingSessionsTable,
          i1.StoredTrainingSession,
          i1.$$StoredTrainingSessionsTableFilterComposer,
          i1.$$StoredTrainingSessionsTableOrderingComposer,
          i1.$$StoredTrainingSessionsTableAnnotationComposer,
          $$StoredTrainingSessionsTableCreateCompanionBuilder,
          $$StoredTrainingSessionsTableUpdateCompanionBuilder,
          (
            i1.StoredTrainingSession,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredTrainingSessionsTable,
              i1.StoredTrainingSession
            >,
          ),
          i1.StoredTrainingSession,
          i0.PrefetchHooks Function()
        > {
  $$StoredTrainingSessionsTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredTrainingSessionsTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StoredTrainingSessionsTableFilterComposer(
                $db: db,
                $table: table,
              ),
          createOrderingComposer: () =>
              i1.$$StoredTrainingSessionsTableOrderingComposer(
                $db: db,
                $table: table,
              ),
          createComputedFieldComposer: () =>
              i1.$$StoredTrainingSessionsTableAnnotationComposer(
                $db: db,
                $table: table,
              ),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                i0.Value<String> deviceId = const i0.Value.absent(),
                i0.Value<String> counterId = const i0.Value.absent(),
                i0.Value<DateTime?> endedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredTrainingSessionsCompanion(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                deviceId: deviceId,
                counterId: counterId,
                endedAt: endedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required DateTime changedAt,
                required String document,
                i0.Value<String?> serverDocument = const i0.Value.absent(),
                i0.Value<int?> serverRevision = const i0.Value.absent(),
                required String deviceId,
                required String counterId,
                i0.Value<DateTime?> endedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredTrainingSessionsCompanion.insert(
                id: id,
                changedAt: changedAt,
                document: document,
                serverDocument: serverDocument,
                serverRevision: serverRevision,
                deviceId: deviceId,
                counterId: counterId,
                endedAt: endedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<
                    i1.$StoredTrainingSessionsTable,
                    i1.StoredTrainingSession
                  >(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredTrainingSessionsTable,
                    i1.StoredTrainingSession
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredTrainingSessionsTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredTrainingSessionsTable,
      i1.StoredTrainingSession,
      i1.$$StoredTrainingSessionsTableFilterComposer,
      i1.$$StoredTrainingSessionsTableOrderingComposer,
      i1.$$StoredTrainingSessionsTableAnnotationComposer,
      $$StoredTrainingSessionsTableCreateCompanionBuilder,
      $$StoredTrainingSessionsTableUpdateCompanionBuilder,
      (
        i1.StoredTrainingSession,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredTrainingSessionsTable,
          i1.StoredTrainingSession
        >,
      ),
      i1.StoredTrainingSession,
      i0.PrefetchHooks Function()
    >;
typedef $$PracticeOrdersTableCreateCompanionBuilder =
    i1.PracticeOrdersCompanion Function({
      required String id,
      required String trainingSessionId,
      required String counterId,
      required String businessDate,
      required int number,
      required String displayNumber,
      required String type,
      required String status,
      required DateTime openedAt,
      i0.Value<DateTime?> closedAt,
      required DateTime changedAt,
      required String document,
      i0.Value<int> rowid,
    });
typedef $$PracticeOrdersTableUpdateCompanionBuilder =
    i1.PracticeOrdersCompanion Function({
      i0.Value<String> id,
      i0.Value<String> trainingSessionId,
      i0.Value<String> counterId,
      i0.Value<String> businessDate,
      i0.Value<int> number,
      i0.Value<String> displayNumber,
      i0.Value<String> type,
      i0.Value<String> status,
      i0.Value<DateTime> openedAt,
      i0.Value<DateTime?> closedAt,
      i0.Value<DateTime> changedAt,
      i0.Value<String> document,
      i0.Value<int> rowid,
    });

class $$PracticeOrdersTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$PracticeOrdersTable> {
  $$PracticeOrdersTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get trainingSessionId => $composableBuilder(
    column: $table.trainingSessionId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get openedAt => $composableBuilder(
    column: $table.openedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get closedAt => $composableBuilder(
    column: $table.closedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$PracticeOrdersTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$PracticeOrdersTable> {
  $$PracticeOrdersTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get trainingSessionId => $composableBuilder(
    column: $table.trainingSessionId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get type => $composableBuilder(
    column: $table.type,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get openedAt => $composableBuilder(
    column: $table.openedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get closedAt => $composableBuilder(
    column: $table.closedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get changedAt => $composableBuilder(
    column: $table.changedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$PracticeOrdersTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$PracticeOrdersTable> {
  $$PracticeOrdersTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<String> get trainingSessionId => $composableBuilder(
    column: $table.trainingSessionId,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get counterId =>
      $composableBuilder(column: $table.counterId, builder: (column) => column);

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get number =>
      $composableBuilder(column: $table.number, builder: (column) => column);

  i0.GeneratedColumn<String> get displayNumber => $composableBuilder(
    column: $table.displayNumber,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get type =>
      $composableBuilder(column: $table.type, builder: (column) => column);

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get openedAt =>
      $composableBuilder(column: $table.openedAt, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get closedAt =>
      $composableBuilder(column: $table.closedAt, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get changedAt =>
      $composableBuilder(column: $table.changedAt, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);
}

class $$PracticeOrdersTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$PracticeOrdersTable,
          i1.PracticeOrder,
          i1.$$PracticeOrdersTableFilterComposer,
          i1.$$PracticeOrdersTableOrderingComposer,
          i1.$$PracticeOrdersTableAnnotationComposer,
          $$PracticeOrdersTableCreateCompanionBuilder,
          $$PracticeOrdersTableUpdateCompanionBuilder,
          (
            i1.PracticeOrder,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$PracticeOrdersTable,
              i1.PracticeOrder
            >,
          ),
          i1.PracticeOrder,
          i0.PrefetchHooks Function()
        > {
  $$PracticeOrdersTableTableManager(
    i0.GeneratedDatabase db,
    i1.$PracticeOrdersTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$PracticeOrdersTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$PracticeOrdersTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () => i1
              .$$PracticeOrdersTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<String> trainingSessionId = const i0.Value.absent(),
                i0.Value<String> counterId = const i0.Value.absent(),
                i0.Value<String> businessDate = const i0.Value.absent(),
                i0.Value<int> number = const i0.Value.absent(),
                i0.Value<String> displayNumber = const i0.Value.absent(),
                i0.Value<String> type = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<DateTime> openedAt = const i0.Value.absent(),
                i0.Value<DateTime?> closedAt = const i0.Value.absent(),
                i0.Value<DateTime> changedAt = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.PracticeOrdersCompanion(
                id: id,
                trainingSessionId: trainingSessionId,
                counterId: counterId,
                businessDate: businessDate,
                number: number,
                displayNumber: displayNumber,
                type: type,
                status: status,
                openedAt: openedAt,
                closedAt: closedAt,
                changedAt: changedAt,
                document: document,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required String trainingSessionId,
                required String counterId,
                required String businessDate,
                required int number,
                required String displayNumber,
                required String type,
                required String status,
                required DateTime openedAt,
                i0.Value<DateTime?> closedAt = const i0.Value.absent(),
                required DateTime changedAt,
                required String document,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.PracticeOrdersCompanion.insert(
                id: id,
                trainingSessionId: trainingSessionId,
                counterId: counterId,
                businessDate: businessDate,
                number: number,
                displayNumber: displayNumber,
                type: type,
                status: status,
                openedAt: openedAt,
                closedAt: closedAt,
                changedAt: changedAt,
                document: document,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$PracticeOrdersTable, i1.PracticeOrder>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$PracticeOrdersTable,
                    i1.PracticeOrder
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$PracticeOrdersTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$PracticeOrdersTable,
      i1.PracticeOrder,
      i1.$$PracticeOrdersTableFilterComposer,
      i1.$$PracticeOrdersTableOrderingComposer,
      i1.$$PracticeOrdersTableAnnotationComposer,
      $$PracticeOrdersTableCreateCompanionBuilder,
      $$PracticeOrdersTableUpdateCompanionBuilder,
      (
        i1.PracticeOrder,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$PracticeOrdersTable,
          i1.PracticeOrder
        >,
      ),
      i1.PracticeOrder,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredTaxInvoicesTableCreateCompanionBuilder =
    i1.StoredTaxInvoicesCompanion Function({
      required String id,
      required String orderId,
      required String kind,
      required String status,
      i0.Value<String?> number,
      required String document,
      required DateTime receivedAt,
      i0.Value<int> rowid,
    });
typedef $$StoredTaxInvoicesTableUpdateCompanionBuilder =
    i1.StoredTaxInvoicesCompanion Function({
      i0.Value<String> id,
      i0.Value<String> orderId,
      i0.Value<String> kind,
      i0.Value<String> status,
      i0.Value<String?> number,
      i0.Value<String> document,
      i0.Value<DateTime> receivedAt,
      i0.Value<int> rowid,
    });

class $$StoredTaxInvoicesTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTaxInvoicesTable> {
  $$StoredTaxInvoicesTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get orderId => $composableBuilder(
    column: $table.orderId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get kind => $composableBuilder(
    column: $table.kind,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get receivedAt => $composableBuilder(
    column: $table.receivedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredTaxInvoicesTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTaxInvoicesTable> {
  $$StoredTaxInvoicesTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get id => $composableBuilder(
    column: $table.id,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get orderId => $composableBuilder(
    column: $table.orderId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get kind => $composableBuilder(
    column: $table.kind,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get status => $composableBuilder(
    column: $table.status,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get number => $composableBuilder(
    column: $table.number,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get receivedAt => $composableBuilder(
    column: $table.receivedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredTaxInvoicesTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredTaxInvoicesTable> {
  $$StoredTaxInvoicesTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<String> get orderId =>
      $composableBuilder(column: $table.orderId, builder: (column) => column);

  i0.GeneratedColumn<String> get kind =>
      $composableBuilder(column: $table.kind, builder: (column) => column);

  i0.GeneratedColumn<String> get status =>
      $composableBuilder(column: $table.status, builder: (column) => column);

  i0.GeneratedColumn<String> get number =>
      $composableBuilder(column: $table.number, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get receivedAt => $composableBuilder(
    column: $table.receivedAt,
    builder: (column) => column,
  );
}

class $$StoredTaxInvoicesTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredTaxInvoicesTable,
          i1.StoredTaxInvoice,
          i1.$$StoredTaxInvoicesTableFilterComposer,
          i1.$$StoredTaxInvoicesTableOrderingComposer,
          i1.$$StoredTaxInvoicesTableAnnotationComposer,
          $$StoredTaxInvoicesTableCreateCompanionBuilder,
          $$StoredTaxInvoicesTableUpdateCompanionBuilder,
          (
            i1.StoredTaxInvoice,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredTaxInvoicesTable,
              i1.StoredTaxInvoice
            >,
          ),
          i1.StoredTaxInvoice,
          i0.PrefetchHooks Function()
        > {
  $$StoredTaxInvoicesTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredTaxInvoicesTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StoredTaxInvoicesTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () => i1
              .$$StoredTaxInvoicesTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$StoredTaxInvoicesTableAnnotationComposer(
                $db: db,
                $table: table,
              ),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<String> orderId = const i0.Value.absent(),
                i0.Value<String> kind = const i0.Value.absent(),
                i0.Value<String> status = const i0.Value.absent(),
                i0.Value<String?> number = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<DateTime> receivedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredTaxInvoicesCompanion(
                id: id,
                orderId: orderId,
                kind: kind,
                status: status,
                number: number,
                document: document,
                receivedAt: receivedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required String orderId,
                required String kind,
                required String status,
                i0.Value<String?> number = const i0.Value.absent(),
                required String document,
                required DateTime receivedAt,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredTaxInvoicesCompanion.insert(
                id: id,
                orderId: orderId,
                kind: kind,
                status: status,
                number: number,
                document: document,
                receivedAt: receivedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$StoredTaxInvoicesTable, i1.StoredTaxInvoice>(
                    table,
                  ),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredTaxInvoicesTable,
                    i1.StoredTaxInvoice
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredTaxInvoicesTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredTaxInvoicesTable,
      i1.StoredTaxInvoice,
      i1.$$StoredTaxInvoicesTableFilterComposer,
      i1.$$StoredTaxInvoicesTableOrderingComposer,
      i1.$$StoredTaxInvoicesTableAnnotationComposer,
      $$StoredTaxInvoicesTableCreateCompanionBuilder,
      $$StoredTaxInvoicesTableUpdateCompanionBuilder,
      (
        i1.StoredTaxInvoice,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredTaxInvoicesTable,
          i1.StoredTaxInvoice
        >,
      ),
      i1.StoredTaxInvoice,
      i0.PrefetchHooks Function()
    >;
typedef $$StoredCatalogsTableCreateCompanionBuilder =
    i1.StoredCatalogsCompanion Function({
      required String outletId,
      required String version,
      i0.Value<String?> etag,
      required String document,
      required DateTime fetchedAt,
      required DateTime checkedAt,
      i0.Value<int> rowid,
    });
typedef $$StoredCatalogsTableUpdateCompanionBuilder =
    i1.StoredCatalogsCompanion Function({
      i0.Value<String> outletId,
      i0.Value<String> version,
      i0.Value<String?> etag,
      i0.Value<String> document,
      i0.Value<DateTime> fetchedAt,
      i0.Value<DateTime> checkedAt,
      i0.Value<int> rowid,
    });

class $$StoredCatalogsTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredCatalogsTable> {
  $$StoredCatalogsTableFilterComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnFilters<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get version => $composableBuilder(
    column: $table.version,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get etag => $composableBuilder(
    column: $table.etag,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get fetchedAt => $composableBuilder(
    column: $table.fetchedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get checkedAt => $composableBuilder(
    column: $table.checkedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StoredCatalogsTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredCatalogsTable> {
  $$StoredCatalogsTableOrderingComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.ColumnOrderings<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get version => $composableBuilder(
    column: $table.version,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get etag => $composableBuilder(
    column: $table.etag,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get document => $composableBuilder(
    column: $table.document,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get fetchedAt => $composableBuilder(
    column: $table.fetchedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get checkedAt => $composableBuilder(
    column: $table.checkedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StoredCatalogsTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StoredCatalogsTable> {
  $$StoredCatalogsTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get outletId =>
      $composableBuilder(column: $table.outletId, builder: (column) => column);

  i0.GeneratedColumn<String> get version =>
      $composableBuilder(column: $table.version, builder: (column) => column);

  i0.GeneratedColumn<String> get etag =>
      $composableBuilder(column: $table.etag, builder: (column) => column);

  i0.GeneratedColumn<String> get document =>
      $composableBuilder(column: $table.document, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get fetchedAt =>
      $composableBuilder(column: $table.fetchedAt, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get checkedAt =>
      $composableBuilder(column: $table.checkedAt, builder: (column) => column);
}

class $$StoredCatalogsTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StoredCatalogsTable,
          i1.StoredCatalog,
          i1.$$StoredCatalogsTableFilterComposer,
          i1.$$StoredCatalogsTableOrderingComposer,
          i1.$$StoredCatalogsTableAnnotationComposer,
          $$StoredCatalogsTableCreateCompanionBuilder,
          $$StoredCatalogsTableUpdateCompanionBuilder,
          (
            i1.StoredCatalog,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StoredCatalogsTable,
              i1.StoredCatalog
            >,
          ),
          i1.StoredCatalog,
          i0.PrefetchHooks Function()
        > {
  $$StoredCatalogsTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StoredCatalogsTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StoredCatalogsTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$StoredCatalogsTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () => i1
              .$$StoredCatalogsTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> outletId = const i0.Value.absent(),
                i0.Value<String> version = const i0.Value.absent(),
                i0.Value<String?> etag = const i0.Value.absent(),
                i0.Value<String> document = const i0.Value.absent(),
                i0.Value<DateTime> fetchedAt = const i0.Value.absent(),
                i0.Value<DateTime> checkedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredCatalogsCompanion(
                outletId: outletId,
                version: version,
                etag: etag,
                document: document,
                fetchedAt: fetchedAt,
                checkedAt: checkedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String outletId,
                required String version,
                i0.Value<String?> etag = const i0.Value.absent(),
                required String document,
                required DateTime fetchedAt,
                required DateTime checkedAt,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StoredCatalogsCompanion.insert(
                outletId: outletId,
                version: version,
                etag: etag,
                document: document,
                fetchedAt: fetchedAt,
                checkedAt: checkedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$StoredCatalogsTable, i1.StoredCatalog>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StoredCatalogsTable,
                    i1.StoredCatalog
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StoredCatalogsTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StoredCatalogsTable,
      i1.StoredCatalog,
      i1.$$StoredCatalogsTableFilterComposer,
      i1.$$StoredCatalogsTableOrderingComposer,
      i1.$$StoredCatalogsTableAnnotationComposer,
      $$StoredCatalogsTableCreateCompanionBuilder,
      $$StoredCatalogsTableUpdateCompanionBuilder,
      (
        i1.StoredCatalog,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StoredCatalogsTable,
          i1.StoredCatalog
        >,
      ),
      i1.StoredCatalog,
      i0.PrefetchHooks Function()
    >;

class $SyncStateTable extends i2.SyncState
    with i0.TableInfo<$SyncStateTable, i1.SyncStateRow> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $SyncStateTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _deviceIdMeta = const i0.VerificationMeta(
    'deviceId',
  );
  @override
  late final i0.GeneratedColumn<String> deviceId = i0.GeneratedColumn<String>(
    'device_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _lastIssuedSequenceMeta =
      const i0.VerificationMeta('lastIssuedSequence');
  @override
  late final i0.GeneratedColumn<int> lastIssuedSequence =
      i0.GeneratedColumn<int>(
        'last_issued_sequence',
        aliasedName,
        false,
        type: i0.DriftSqlType.int,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _cursorMeta = const i0.VerificationMeta(
    'cursor',
  );
  @override
  late final i0.GeneratedColumn<String> cursor = i0.GeneratedColumn<String>(
    'cursor',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _feedShapeMeta = const i0.VerificationMeta(
    'feedShape',
  );
  @override
  late final i0.GeneratedColumn<int> feedShape = i0.GeneratedColumn<int>(
    'feed_shape',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _pulledAtMeta = const i0.VerificationMeta(
    'pulledAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> pulledAt =
      i0.GeneratedColumn<DateTime>(
        'pulled_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _pushedAtMeta = const i0.VerificationMeta(
    'pushedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> pushedAt =
      i0.GeneratedColumn<DateTime>(
        'pushed_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _blockedCodeMeta = const i0.VerificationMeta(
    'blockedCode',
  );
  @override
  late final i0.GeneratedColumn<String> blockedCode =
      i0.GeneratedColumn<String>(
        'blocked_code',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _blockedAtMeta = const i0.VerificationMeta(
    'blockedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> blockedAt =
      i0.GeneratedColumn<DateTime>(
        'blocked_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    deviceId,
    lastIssuedSequence,
    cursor,
    feedShape,
    pulledAt,
    pushedAt,
    blockedCode,
    blockedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'sync_state';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.SyncStateRow> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('device_id')) {
      context.handle(
        _deviceIdMeta,
        deviceId.isAcceptableOrUnknown(data['device_id']!, _deviceIdMeta),
      );
    } else if (isInserting) {
      context.missing(_deviceIdMeta);
    }
    if (data.containsKey('last_issued_sequence')) {
      context.handle(
        _lastIssuedSequenceMeta,
        lastIssuedSequence.isAcceptableOrUnknown(
          data['last_issued_sequence']!,
          _lastIssuedSequenceMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_lastIssuedSequenceMeta);
    }
    if (data.containsKey('cursor')) {
      context.handle(
        _cursorMeta,
        cursor.isAcceptableOrUnknown(data['cursor']!, _cursorMeta),
      );
    }
    if (data.containsKey('feed_shape')) {
      context.handle(
        _feedShapeMeta,
        feedShape.isAcceptableOrUnknown(data['feed_shape']!, _feedShapeMeta),
      );
    } else if (isInserting) {
      context.missing(_feedShapeMeta);
    }
    if (data.containsKey('pulled_at')) {
      context.handle(
        _pulledAtMeta,
        pulledAt.isAcceptableOrUnknown(data['pulled_at']!, _pulledAtMeta),
      );
    }
    if (data.containsKey('pushed_at')) {
      context.handle(
        _pushedAtMeta,
        pushedAt.isAcceptableOrUnknown(data['pushed_at']!, _pushedAtMeta),
      );
    }
    if (data.containsKey('blocked_code')) {
      context.handle(
        _blockedCodeMeta,
        blockedCode.isAcceptableOrUnknown(
          data['blocked_code']!,
          _blockedCodeMeta,
        ),
      );
    }
    if (data.containsKey('blocked_at')) {
      context.handle(
        _blockedAtMeta,
        blockedAt.isAcceptableOrUnknown(data['blocked_at']!, _blockedAtMeta),
      );
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {deviceId};
  @override
  i1.SyncStateRow map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.SyncStateRow(
      deviceId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}device_id'],
      )!,
      lastIssuedSequence: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}last_issued_sequence'],
      )!,
      cursor: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}cursor'],
      ),
      feedShape: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}feed_shape'],
      )!,
      pulledAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}pulled_at'],
      ),
      pushedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}pushed_at'],
      ),
      blockedCode: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}blocked_code'],
      ),
      blockedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}blocked_at'],
      ),
    );
  }

  @override
  $SyncStateTable createAlias(String alias) {
    return $SyncStateTable(attachedDatabase, alias);
  }
}

class SyncStateRow extends i0.DataClass
    implements i0.Insertable<i1.SyncStateRow> {
  final String deviceId;

  /// The sequence of the last command made on this device: the next one
  /// takes this plus one. Taken in the transaction that writes the command.
  final int lastIssuedSequence;

  /// The feed's `next_cursor` as of the last page applied; null before the
  /// first pull (the next pull is a snapshot).
  final String? cursor;

  /// The record types this app reads from the feed (`feedShape`): a cursor
  /// stored under another shape is dropped for a snapshot.
  final int feedShape;
  final DateTime? pulledAt;
  final DateTime? pushedAt;

  /// Why pushing stopped (a batch refused, a second sequence conflict), or
  /// null while it runs.
  final String? blockedCode;
  final DateTime? blockedAt;
  const SyncStateRow({
    required this.deviceId,
    required this.lastIssuedSequence,
    this.cursor,
    required this.feedShape,
    this.pulledAt,
    this.pushedAt,
    this.blockedCode,
    this.blockedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['device_id'] = i0.Variable<String>(deviceId);
    map['last_issued_sequence'] = i0.Variable<int>(lastIssuedSequence);
    if (!nullToAbsent || cursor != null) {
      map['cursor'] = i0.Variable<String>(cursor);
    }
    map['feed_shape'] = i0.Variable<int>(feedShape);
    if (!nullToAbsent || pulledAt != null) {
      map['pulled_at'] = i0.Variable<DateTime>(pulledAt);
    }
    if (!nullToAbsent || pushedAt != null) {
      map['pushed_at'] = i0.Variable<DateTime>(pushedAt);
    }
    if (!nullToAbsent || blockedCode != null) {
      map['blocked_code'] = i0.Variable<String>(blockedCode);
    }
    if (!nullToAbsent || blockedAt != null) {
      map['blocked_at'] = i0.Variable<DateTime>(blockedAt);
    }
    return map;
  }

  i1.SyncStateCompanion toCompanion(bool nullToAbsent) {
    return i1.SyncStateCompanion(
      deviceId: i0.Value(deviceId),
      lastIssuedSequence: i0.Value(lastIssuedSequence),
      cursor: cursor == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(cursor),
      feedShape: i0.Value(feedShape),
      pulledAt: pulledAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(pulledAt),
      pushedAt: pushedAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(pushedAt),
      blockedCode: blockedCode == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(blockedCode),
      blockedAt: blockedAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(blockedAt),
    );
  }

  factory SyncStateRow.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return SyncStateRow(
      deviceId: serializer.fromJson<String>(json['deviceId']),
      lastIssuedSequence: serializer.fromJson<int>(json['lastIssuedSequence']),
      cursor: serializer.fromJson<String?>(json['cursor']),
      feedShape: serializer.fromJson<int>(json['feedShape']),
      pulledAt: serializer.fromJson<DateTime?>(json['pulledAt']),
      pushedAt: serializer.fromJson<DateTime?>(json['pushedAt']),
      blockedCode: serializer.fromJson<String?>(json['blockedCode']),
      blockedAt: serializer.fromJson<DateTime?>(json['blockedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'deviceId': serializer.toJson<String>(deviceId),
      'lastIssuedSequence': serializer.toJson<int>(lastIssuedSequence),
      'cursor': serializer.toJson<String?>(cursor),
      'feedShape': serializer.toJson<int>(feedShape),
      'pulledAt': serializer.toJson<DateTime?>(pulledAt),
      'pushedAt': serializer.toJson<DateTime?>(pushedAt),
      'blockedCode': serializer.toJson<String?>(blockedCode),
      'blockedAt': serializer.toJson<DateTime?>(blockedAt),
    };
  }

  i1.SyncStateRow copyWith({
    String? deviceId,
    int? lastIssuedSequence,
    i0.Value<String?> cursor = const i0.Value.absent(),
    int? feedShape,
    i0.Value<DateTime?> pulledAt = const i0.Value.absent(),
    i0.Value<DateTime?> pushedAt = const i0.Value.absent(),
    i0.Value<String?> blockedCode = const i0.Value.absent(),
    i0.Value<DateTime?> blockedAt = const i0.Value.absent(),
  }) => i1.SyncStateRow(
    deviceId: deviceId ?? this.deviceId,
    lastIssuedSequence: lastIssuedSequence ?? this.lastIssuedSequence,
    cursor: cursor.present ? cursor.value : this.cursor,
    feedShape: feedShape ?? this.feedShape,
    pulledAt: pulledAt.present ? pulledAt.value : this.pulledAt,
    pushedAt: pushedAt.present ? pushedAt.value : this.pushedAt,
    blockedCode: blockedCode.present ? blockedCode.value : this.blockedCode,
    blockedAt: blockedAt.present ? blockedAt.value : this.blockedAt,
  );
  SyncStateRow copyWithCompanion(i1.SyncStateCompanion data) {
    return SyncStateRow(
      deviceId: data.deviceId.present ? data.deviceId.value : this.deviceId,
      lastIssuedSequence: data.lastIssuedSequence.present
          ? data.lastIssuedSequence.value
          : this.lastIssuedSequence,
      cursor: data.cursor.present ? data.cursor.value : this.cursor,
      feedShape: data.feedShape.present ? data.feedShape.value : this.feedShape,
      pulledAt: data.pulledAt.present ? data.pulledAt.value : this.pulledAt,
      pushedAt: data.pushedAt.present ? data.pushedAt.value : this.pushedAt,
      blockedCode: data.blockedCode.present
          ? data.blockedCode.value
          : this.blockedCode,
      blockedAt: data.blockedAt.present ? data.blockedAt.value : this.blockedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('SyncStateRow(')
          ..write('deviceId: $deviceId, ')
          ..write('lastIssuedSequence: $lastIssuedSequence, ')
          ..write('cursor: $cursor, ')
          ..write('feedShape: $feedShape, ')
          ..write('pulledAt: $pulledAt, ')
          ..write('pushedAt: $pushedAt, ')
          ..write('blockedCode: $blockedCode, ')
          ..write('blockedAt: $blockedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    deviceId,
    lastIssuedSequence,
    cursor,
    feedShape,
    pulledAt,
    pushedAt,
    blockedCode,
    blockedAt,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.SyncStateRow &&
          other.deviceId == this.deviceId &&
          other.lastIssuedSequence == this.lastIssuedSequence &&
          other.cursor == this.cursor &&
          other.feedShape == this.feedShape &&
          other.pulledAt == this.pulledAt &&
          other.pushedAt == this.pushedAt &&
          other.blockedCode == this.blockedCode &&
          other.blockedAt == this.blockedAt);
}

class SyncStateCompanion extends i0.UpdateCompanion<i1.SyncStateRow> {
  final i0.Value<String> deviceId;
  final i0.Value<int> lastIssuedSequence;
  final i0.Value<String?> cursor;
  final i0.Value<int> feedShape;
  final i0.Value<DateTime?> pulledAt;
  final i0.Value<DateTime?> pushedAt;
  final i0.Value<String?> blockedCode;
  final i0.Value<DateTime?> blockedAt;
  final i0.Value<int> rowid;
  const SyncStateCompanion({
    this.deviceId = const i0.Value.absent(),
    this.lastIssuedSequence = const i0.Value.absent(),
    this.cursor = const i0.Value.absent(),
    this.feedShape = const i0.Value.absent(),
    this.pulledAt = const i0.Value.absent(),
    this.pushedAt = const i0.Value.absent(),
    this.blockedCode = const i0.Value.absent(),
    this.blockedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  SyncStateCompanion.insert({
    required String deviceId,
    required int lastIssuedSequence,
    this.cursor = const i0.Value.absent(),
    required int feedShape,
    this.pulledAt = const i0.Value.absent(),
    this.pushedAt = const i0.Value.absent(),
    this.blockedCode = const i0.Value.absent(),
    this.blockedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  }) : deviceId = i0.Value(deviceId),
       lastIssuedSequence = i0.Value(lastIssuedSequence),
       feedShape = i0.Value(feedShape);
  static i0.Insertable<i1.SyncStateRow> custom({
    i0.Expression<String>? deviceId,
    i0.Expression<int>? lastIssuedSequence,
    i0.Expression<String>? cursor,
    i0.Expression<int>? feedShape,
    i0.Expression<DateTime>? pulledAt,
    i0.Expression<DateTime>? pushedAt,
    i0.Expression<String>? blockedCode,
    i0.Expression<DateTime>? blockedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (deviceId != null) 'device_id': deviceId,
      if (lastIssuedSequence != null)
        'last_issued_sequence': lastIssuedSequence,
      if (cursor != null) 'cursor': cursor,
      if (feedShape != null) 'feed_shape': feedShape,
      if (pulledAt != null) 'pulled_at': pulledAt,
      if (pushedAt != null) 'pushed_at': pushedAt,
      if (blockedCode != null) 'blocked_code': blockedCode,
      if (blockedAt != null) 'blocked_at': blockedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.SyncStateCompanion copyWith({
    i0.Value<String>? deviceId,
    i0.Value<int>? lastIssuedSequence,
    i0.Value<String?>? cursor,
    i0.Value<int>? feedShape,
    i0.Value<DateTime?>? pulledAt,
    i0.Value<DateTime?>? pushedAt,
    i0.Value<String?>? blockedCode,
    i0.Value<DateTime?>? blockedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.SyncStateCompanion(
      deviceId: deviceId ?? this.deviceId,
      lastIssuedSequence: lastIssuedSequence ?? this.lastIssuedSequence,
      cursor: cursor ?? this.cursor,
      feedShape: feedShape ?? this.feedShape,
      pulledAt: pulledAt ?? this.pulledAt,
      pushedAt: pushedAt ?? this.pushedAt,
      blockedCode: blockedCode ?? this.blockedCode,
      blockedAt: blockedAt ?? this.blockedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (deviceId.present) {
      map['device_id'] = i0.Variable<String>(deviceId.value);
    }
    if (lastIssuedSequence.present) {
      map['last_issued_sequence'] = i0.Variable<int>(lastIssuedSequence.value);
    }
    if (cursor.present) {
      map['cursor'] = i0.Variable<String>(cursor.value);
    }
    if (feedShape.present) {
      map['feed_shape'] = i0.Variable<int>(feedShape.value);
    }
    if (pulledAt.present) {
      map['pulled_at'] = i0.Variable<DateTime>(pulledAt.value);
    }
    if (pushedAt.present) {
      map['pushed_at'] = i0.Variable<DateTime>(pushedAt.value);
    }
    if (blockedCode.present) {
      map['blocked_code'] = i0.Variable<String>(blockedCode.value);
    }
    if (blockedAt.present) {
      map['blocked_at'] = i0.Variable<DateTime>(blockedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('SyncStateCompanion(')
          ..write('deviceId: $deviceId, ')
          ..write('lastIssuedSequence: $lastIssuedSequence, ')
          ..write('cursor: $cursor, ')
          ..write('feedShape: $feedShape, ')
          ..write('pulledAt: $pulledAt, ')
          ..write('pushedAt: $pushedAt, ')
          ..write('blockedCode: $blockedCode, ')
          ..write('blockedAt: $blockedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

i0.Index get outboxLiveSequence => i0.Index(
  'outbox_live_sequence',
  'CREATE UNIQUE INDEX outbox_live_sequence ON outbox (sequence) WHERE status <> \'rejected\'',
);

class $OutboxTable extends i2.Outbox
    with i0.TableInfo<$OutboxTable, i1.OutboxCommand> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $OutboxTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _commandIdMeta = const i0.VerificationMeta(
    'commandId',
  );
  @override
  late final i0.GeneratedColumn<String> commandId = i0.GeneratedColumn<String>(
    'command_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _sequenceMeta = const i0.VerificationMeta(
    'sequence',
  );
  @override
  late final i0.GeneratedColumn<int> sequence = i0.GeneratedColumn<int>(
    'sequence',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _typeMeta = const i0.VerificationMeta(
    'type',
  );
  @override
  late final i0.GeneratedColumn<String> type = i0.GeneratedColumn<String>(
    'type',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _envelopeMeta = const i0.VerificationMeta(
    'envelope',
  );
  @override
  late final i0.GeneratedColumn<String> envelope = i0.GeneratedColumn<String>(
    'envelope',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _outletIdMeta = const i0.VerificationMeta(
    'outletId',
  );
  @override
  late final i0.GeneratedColumn<String> outletId = i0.GeneratedColumn<String>(
    'outlet_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _createdAtMeta = const i0.VerificationMeta(
    'createdAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> createdAt =
      i0.GeneratedColumn<DateTime>(
        'created_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _attemptsMeta = const i0.VerificationMeta(
    'attempts',
  );
  @override
  late final i0.GeneratedColumn<int> attempts = i0.GeneratedColumn<int>(
    'attempts',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
    defaultValue: const i3.Constant(0),
  );
  static const i0.VerificationMeta _lastAttemptAtMeta =
      const i0.VerificationMeta('lastAttemptAt');
  @override
  late final i0.GeneratedColumn<DateTime> lastAttemptAt =
      i0.GeneratedColumn<DateTime>(
        'last_attempt_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _codeMeta = const i0.VerificationMeta(
    'code',
  );
  @override
  late final i0.GeneratedColumn<String> code = i0.GeneratedColumn<String>(
    'code',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _messageMeta = const i0.VerificationMeta(
    'message',
  );
  @override
  late final i0.GeneratedColumn<String> message = i0.GeneratedColumn<String>(
    'message',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _problemsMeta = const i0.VerificationMeta(
    'problems',
  );
  @override
  late final i0.GeneratedColumn<String> problems = i0.GeneratedColumn<String>(
    'problems',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _answeredAtMeta = const i0.VerificationMeta(
    'answeredAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> answeredAt =
      i0.GeneratedColumn<DateTime>(
        'answered_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _recordsMeta = const i0.VerificationMeta(
    'records',
  );
  @override
  late final i0.GeneratedColumn<String> records = i0.GeneratedColumn<String>(
    'records',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  @override
  List<i0.GeneratedColumn> get $columns => [
    commandId,
    sequence,
    type,
    envelope,
    outletId,
    status,
    createdAt,
    attempts,
    lastAttemptAt,
    code,
    message,
    problems,
    answeredAt,
    records,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'outbox';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.OutboxCommand> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('command_id')) {
      context.handle(
        _commandIdMeta,
        commandId.isAcceptableOrUnknown(data['command_id']!, _commandIdMeta),
      );
    } else if (isInserting) {
      context.missing(_commandIdMeta);
    }
    if (data.containsKey('sequence')) {
      context.handle(
        _sequenceMeta,
        sequence.isAcceptableOrUnknown(data['sequence']!, _sequenceMeta),
      );
    } else if (isInserting) {
      context.missing(_sequenceMeta);
    }
    if (data.containsKey('type')) {
      context.handle(
        _typeMeta,
        type.isAcceptableOrUnknown(data['type']!, _typeMeta),
      );
    } else if (isInserting) {
      context.missing(_typeMeta);
    }
    if (data.containsKey('envelope')) {
      context.handle(
        _envelopeMeta,
        envelope.isAcceptableOrUnknown(data['envelope']!, _envelopeMeta),
      );
    } else if (isInserting) {
      context.missing(_envelopeMeta);
    }
    if (data.containsKey('outlet_id')) {
      context.handle(
        _outletIdMeta,
        outletId.isAcceptableOrUnknown(data['outlet_id']!, _outletIdMeta),
      );
    } else if (isInserting) {
      context.missing(_outletIdMeta);
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    if (data.containsKey('created_at')) {
      context.handle(
        _createdAtMeta,
        createdAt.isAcceptableOrUnknown(data['created_at']!, _createdAtMeta),
      );
    } else if (isInserting) {
      context.missing(_createdAtMeta);
    }
    if (data.containsKey('attempts')) {
      context.handle(
        _attemptsMeta,
        attempts.isAcceptableOrUnknown(data['attempts']!, _attemptsMeta),
      );
    }
    if (data.containsKey('last_attempt_at')) {
      context.handle(
        _lastAttemptAtMeta,
        lastAttemptAt.isAcceptableOrUnknown(
          data['last_attempt_at']!,
          _lastAttemptAtMeta,
        ),
      );
    }
    if (data.containsKey('code')) {
      context.handle(
        _codeMeta,
        code.isAcceptableOrUnknown(data['code']!, _codeMeta),
      );
    }
    if (data.containsKey('message')) {
      context.handle(
        _messageMeta,
        message.isAcceptableOrUnknown(data['message']!, _messageMeta),
      );
    }
    if (data.containsKey('problems')) {
      context.handle(
        _problemsMeta,
        problems.isAcceptableOrUnknown(data['problems']!, _problemsMeta),
      );
    }
    if (data.containsKey('answered_at')) {
      context.handle(
        _answeredAtMeta,
        answeredAt.isAcceptableOrUnknown(data['answered_at']!, _answeredAtMeta),
      );
    }
    if (data.containsKey('records')) {
      context.handle(
        _recordsMeta,
        records.isAcceptableOrUnknown(data['records']!, _recordsMeta),
      );
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {commandId};
  @override
  i1.OutboxCommand map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.OutboxCommand(
      commandId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}command_id'],
      )!,
      sequence: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}sequence'],
      )!,
      type: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}type'],
      )!,
      envelope: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}envelope'],
      )!,
      outletId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}outlet_id'],
      )!,
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
      createdAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}created_at'],
      )!,
      attempts: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}attempts'],
      )!,
      lastAttemptAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}last_attempt_at'],
      ),
      code: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}code'],
      ),
      message: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}message'],
      ),
      problems: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}problems'],
      ),
      answeredAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}answered_at'],
      ),
      records: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}records'],
      ),
    );
  }

  @override
  $OutboxTable createAlias(String alias) {
    return $OutboxTable(attachedDatabase, alias);
  }
}

class OutboxCommand extends i0.DataClass
    implements i0.Insertable<i1.OutboxCommand> {
  final String commandId;
  final int sequence;
  final String type;

  /// The envelope as sent (JSON), its sequence kept current.
  final String envelope;

  /// The outlet the device was paired at when the command was made.
  final String outletId;

  /// `pending`, `accepted` or `rejected`.
  final String status;
  final DateTime createdAt;
  final int attempts;
  final DateTime? lastAttemptAt;
  final String? code;
  final String? message;

  /// A refusal's problems by JSON path (JSON object).
  final String? problems;
  final DateTime? answeredAt;

  /// The records the command changed when it was applied here, as a JSON
  /// list of `{"type", "id"}` (`outbox_refs.dart`): the one its envelope
  /// names, and any applying it named (a cash payment's drawer session).
  /// Null on a row written before schema 4: its envelope names them.
  final String? records;
  const OutboxCommand({
    required this.commandId,
    required this.sequence,
    required this.type,
    required this.envelope,
    required this.outletId,
    required this.status,
    required this.createdAt,
    required this.attempts,
    this.lastAttemptAt,
    this.code,
    this.message,
    this.problems,
    this.answeredAt,
    this.records,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['command_id'] = i0.Variable<String>(commandId);
    map['sequence'] = i0.Variable<int>(sequence);
    map['type'] = i0.Variable<String>(type);
    map['envelope'] = i0.Variable<String>(envelope);
    map['outlet_id'] = i0.Variable<String>(outletId);
    map['status'] = i0.Variable<String>(status);
    map['created_at'] = i0.Variable<DateTime>(createdAt);
    map['attempts'] = i0.Variable<int>(attempts);
    if (!nullToAbsent || lastAttemptAt != null) {
      map['last_attempt_at'] = i0.Variable<DateTime>(lastAttemptAt);
    }
    if (!nullToAbsent || code != null) {
      map['code'] = i0.Variable<String>(code);
    }
    if (!nullToAbsent || message != null) {
      map['message'] = i0.Variable<String>(message);
    }
    if (!nullToAbsent || problems != null) {
      map['problems'] = i0.Variable<String>(problems);
    }
    if (!nullToAbsent || answeredAt != null) {
      map['answered_at'] = i0.Variable<DateTime>(answeredAt);
    }
    if (!nullToAbsent || records != null) {
      map['records'] = i0.Variable<String>(records);
    }
    return map;
  }

  i1.OutboxCompanion toCompanion(bool nullToAbsent) {
    return i1.OutboxCompanion(
      commandId: i0.Value(commandId),
      sequence: i0.Value(sequence),
      type: i0.Value(type),
      envelope: i0.Value(envelope),
      outletId: i0.Value(outletId),
      status: i0.Value(status),
      createdAt: i0.Value(createdAt),
      attempts: i0.Value(attempts),
      lastAttemptAt: lastAttemptAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(lastAttemptAt),
      code: code == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(code),
      message: message == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(message),
      problems: problems == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(problems),
      answeredAt: answeredAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(answeredAt),
      records: records == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(records),
    );
  }

  factory OutboxCommand.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return OutboxCommand(
      commandId: serializer.fromJson<String>(json['commandId']),
      sequence: serializer.fromJson<int>(json['sequence']),
      type: serializer.fromJson<String>(json['type']),
      envelope: serializer.fromJson<String>(json['envelope']),
      outletId: serializer.fromJson<String>(json['outletId']),
      status: serializer.fromJson<String>(json['status']),
      createdAt: serializer.fromJson<DateTime>(json['createdAt']),
      attempts: serializer.fromJson<int>(json['attempts']),
      lastAttemptAt: serializer.fromJson<DateTime?>(json['lastAttemptAt']),
      code: serializer.fromJson<String?>(json['code']),
      message: serializer.fromJson<String?>(json['message']),
      problems: serializer.fromJson<String?>(json['problems']),
      answeredAt: serializer.fromJson<DateTime?>(json['answeredAt']),
      records: serializer.fromJson<String?>(json['records']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'commandId': serializer.toJson<String>(commandId),
      'sequence': serializer.toJson<int>(sequence),
      'type': serializer.toJson<String>(type),
      'envelope': serializer.toJson<String>(envelope),
      'outletId': serializer.toJson<String>(outletId),
      'status': serializer.toJson<String>(status),
      'createdAt': serializer.toJson<DateTime>(createdAt),
      'attempts': serializer.toJson<int>(attempts),
      'lastAttemptAt': serializer.toJson<DateTime?>(lastAttemptAt),
      'code': serializer.toJson<String?>(code),
      'message': serializer.toJson<String?>(message),
      'problems': serializer.toJson<String?>(problems),
      'answeredAt': serializer.toJson<DateTime?>(answeredAt),
      'records': serializer.toJson<String?>(records),
    };
  }

  i1.OutboxCommand copyWith({
    String? commandId,
    int? sequence,
    String? type,
    String? envelope,
    String? outletId,
    String? status,
    DateTime? createdAt,
    int? attempts,
    i0.Value<DateTime?> lastAttemptAt = const i0.Value.absent(),
    i0.Value<String?> code = const i0.Value.absent(),
    i0.Value<String?> message = const i0.Value.absent(),
    i0.Value<String?> problems = const i0.Value.absent(),
    i0.Value<DateTime?> answeredAt = const i0.Value.absent(),
    i0.Value<String?> records = const i0.Value.absent(),
  }) => i1.OutboxCommand(
    commandId: commandId ?? this.commandId,
    sequence: sequence ?? this.sequence,
    type: type ?? this.type,
    envelope: envelope ?? this.envelope,
    outletId: outletId ?? this.outletId,
    status: status ?? this.status,
    createdAt: createdAt ?? this.createdAt,
    attempts: attempts ?? this.attempts,
    lastAttemptAt: lastAttemptAt.present
        ? lastAttemptAt.value
        : this.lastAttemptAt,
    code: code.present ? code.value : this.code,
    message: message.present ? message.value : this.message,
    problems: problems.present ? problems.value : this.problems,
    answeredAt: answeredAt.present ? answeredAt.value : this.answeredAt,
    records: records.present ? records.value : this.records,
  );
  OutboxCommand copyWithCompanion(i1.OutboxCompanion data) {
    return OutboxCommand(
      commandId: data.commandId.present ? data.commandId.value : this.commandId,
      sequence: data.sequence.present ? data.sequence.value : this.sequence,
      type: data.type.present ? data.type.value : this.type,
      envelope: data.envelope.present ? data.envelope.value : this.envelope,
      outletId: data.outletId.present ? data.outletId.value : this.outletId,
      status: data.status.present ? data.status.value : this.status,
      createdAt: data.createdAt.present ? data.createdAt.value : this.createdAt,
      attempts: data.attempts.present ? data.attempts.value : this.attempts,
      lastAttemptAt: data.lastAttemptAt.present
          ? data.lastAttemptAt.value
          : this.lastAttemptAt,
      code: data.code.present ? data.code.value : this.code,
      message: data.message.present ? data.message.value : this.message,
      problems: data.problems.present ? data.problems.value : this.problems,
      answeredAt: data.answeredAt.present
          ? data.answeredAt.value
          : this.answeredAt,
      records: data.records.present ? data.records.value : this.records,
    );
  }

  @override
  String toString() {
    return (StringBuffer('OutboxCommand(')
          ..write('commandId: $commandId, ')
          ..write('sequence: $sequence, ')
          ..write('type: $type, ')
          ..write('envelope: $envelope, ')
          ..write('outletId: $outletId, ')
          ..write('status: $status, ')
          ..write('createdAt: $createdAt, ')
          ..write('attempts: $attempts, ')
          ..write('lastAttemptAt: $lastAttemptAt, ')
          ..write('code: $code, ')
          ..write('message: $message, ')
          ..write('problems: $problems, ')
          ..write('answeredAt: $answeredAt, ')
          ..write('records: $records')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    commandId,
    sequence,
    type,
    envelope,
    outletId,
    status,
    createdAt,
    attempts,
    lastAttemptAt,
    code,
    message,
    problems,
    answeredAt,
    records,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.OutboxCommand &&
          other.commandId == this.commandId &&
          other.sequence == this.sequence &&
          other.type == this.type &&
          other.envelope == this.envelope &&
          other.outletId == this.outletId &&
          other.status == this.status &&
          other.createdAt == this.createdAt &&
          other.attempts == this.attempts &&
          other.lastAttemptAt == this.lastAttemptAt &&
          other.code == this.code &&
          other.message == this.message &&
          other.problems == this.problems &&
          other.answeredAt == this.answeredAt &&
          other.records == this.records);
}

class OutboxCompanion extends i0.UpdateCompanion<i1.OutboxCommand> {
  final i0.Value<String> commandId;
  final i0.Value<int> sequence;
  final i0.Value<String> type;
  final i0.Value<String> envelope;
  final i0.Value<String> outletId;
  final i0.Value<String> status;
  final i0.Value<DateTime> createdAt;
  final i0.Value<int> attempts;
  final i0.Value<DateTime?> lastAttemptAt;
  final i0.Value<String?> code;
  final i0.Value<String?> message;
  final i0.Value<String?> problems;
  final i0.Value<DateTime?> answeredAt;
  final i0.Value<String?> records;
  final i0.Value<int> rowid;
  const OutboxCompanion({
    this.commandId = const i0.Value.absent(),
    this.sequence = const i0.Value.absent(),
    this.type = const i0.Value.absent(),
    this.envelope = const i0.Value.absent(),
    this.outletId = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.createdAt = const i0.Value.absent(),
    this.attempts = const i0.Value.absent(),
    this.lastAttemptAt = const i0.Value.absent(),
    this.code = const i0.Value.absent(),
    this.message = const i0.Value.absent(),
    this.problems = const i0.Value.absent(),
    this.answeredAt = const i0.Value.absent(),
    this.records = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  OutboxCompanion.insert({
    required String commandId,
    required int sequence,
    required String type,
    required String envelope,
    required String outletId,
    required String status,
    required DateTime createdAt,
    this.attempts = const i0.Value.absent(),
    this.lastAttemptAt = const i0.Value.absent(),
    this.code = const i0.Value.absent(),
    this.message = const i0.Value.absent(),
    this.problems = const i0.Value.absent(),
    this.answeredAt = const i0.Value.absent(),
    this.records = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  }) : commandId = i0.Value(commandId),
       sequence = i0.Value(sequence),
       type = i0.Value(type),
       envelope = i0.Value(envelope),
       outletId = i0.Value(outletId),
       status = i0.Value(status),
       createdAt = i0.Value(createdAt);
  static i0.Insertable<i1.OutboxCommand> custom({
    i0.Expression<String>? commandId,
    i0.Expression<int>? sequence,
    i0.Expression<String>? type,
    i0.Expression<String>? envelope,
    i0.Expression<String>? outletId,
    i0.Expression<String>? status,
    i0.Expression<DateTime>? createdAt,
    i0.Expression<int>? attempts,
    i0.Expression<DateTime>? lastAttemptAt,
    i0.Expression<String>? code,
    i0.Expression<String>? message,
    i0.Expression<String>? problems,
    i0.Expression<DateTime>? answeredAt,
    i0.Expression<String>? records,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (commandId != null) 'command_id': commandId,
      if (sequence != null) 'sequence': sequence,
      if (type != null) 'type': type,
      if (envelope != null) 'envelope': envelope,
      if (outletId != null) 'outlet_id': outletId,
      if (status != null) 'status': status,
      if (createdAt != null) 'created_at': createdAt,
      if (attempts != null) 'attempts': attempts,
      if (lastAttemptAt != null) 'last_attempt_at': lastAttemptAt,
      if (code != null) 'code': code,
      if (message != null) 'message': message,
      if (problems != null) 'problems': problems,
      if (answeredAt != null) 'answered_at': answeredAt,
      if (records != null) 'records': records,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.OutboxCompanion copyWith({
    i0.Value<String>? commandId,
    i0.Value<int>? sequence,
    i0.Value<String>? type,
    i0.Value<String>? envelope,
    i0.Value<String>? outletId,
    i0.Value<String>? status,
    i0.Value<DateTime>? createdAt,
    i0.Value<int>? attempts,
    i0.Value<DateTime?>? lastAttemptAt,
    i0.Value<String?>? code,
    i0.Value<String?>? message,
    i0.Value<String?>? problems,
    i0.Value<DateTime?>? answeredAt,
    i0.Value<String?>? records,
    i0.Value<int>? rowid,
  }) {
    return i1.OutboxCompanion(
      commandId: commandId ?? this.commandId,
      sequence: sequence ?? this.sequence,
      type: type ?? this.type,
      envelope: envelope ?? this.envelope,
      outletId: outletId ?? this.outletId,
      status: status ?? this.status,
      createdAt: createdAt ?? this.createdAt,
      attempts: attempts ?? this.attempts,
      lastAttemptAt: lastAttemptAt ?? this.lastAttemptAt,
      code: code ?? this.code,
      message: message ?? this.message,
      problems: problems ?? this.problems,
      answeredAt: answeredAt ?? this.answeredAt,
      records: records ?? this.records,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (commandId.present) {
      map['command_id'] = i0.Variable<String>(commandId.value);
    }
    if (sequence.present) {
      map['sequence'] = i0.Variable<int>(sequence.value);
    }
    if (type.present) {
      map['type'] = i0.Variable<String>(type.value);
    }
    if (envelope.present) {
      map['envelope'] = i0.Variable<String>(envelope.value);
    }
    if (outletId.present) {
      map['outlet_id'] = i0.Variable<String>(outletId.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (createdAt.present) {
      map['created_at'] = i0.Variable<DateTime>(createdAt.value);
    }
    if (attempts.present) {
      map['attempts'] = i0.Variable<int>(attempts.value);
    }
    if (lastAttemptAt.present) {
      map['last_attempt_at'] = i0.Variable<DateTime>(lastAttemptAt.value);
    }
    if (code.present) {
      map['code'] = i0.Variable<String>(code.value);
    }
    if (message.present) {
      map['message'] = i0.Variable<String>(message.value);
    }
    if (problems.present) {
      map['problems'] = i0.Variable<String>(problems.value);
    }
    if (answeredAt.present) {
      map['answered_at'] = i0.Variable<DateTime>(answeredAt.value);
    }
    if (records.present) {
      map['records'] = i0.Variable<String>(records.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('OutboxCompanion(')
          ..write('commandId: $commandId, ')
          ..write('sequence: $sequence, ')
          ..write('type: $type, ')
          ..write('envelope: $envelope, ')
          ..write('outletId: $outletId, ')
          ..write('status: $status, ')
          ..write('createdAt: $createdAt, ')
          ..write('attempts: $attempts, ')
          ..write('lastAttemptAt: $lastAttemptAt, ')
          ..write('code: $code, ')
          ..write('message: $message, ')
          ..write('problems: $problems, ')
          ..write('answeredAt: $answeredAt, ')
          ..write('records: $records, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

i0.Index get ordersCounterNumber => i0.Index(
  'orders_counter_number',
  'CREATE INDEX orders_counter_number ON orders (counter_id, business_date, number)',
);

class $StoredOrdersTable extends i2.StoredOrders
    with i0.TableInfo<$StoredOrdersTable, i1.StoredOrder> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredOrdersTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _serverDocumentMeta =
      const i0.VerificationMeta('serverDocument');
  @override
  late final i0.GeneratedColumn<String> serverDocument =
      i0.GeneratedColumn<String>(
        'server_document',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _serverRevisionMeta =
      const i0.VerificationMeta('serverRevision');
  @override
  late final i0.GeneratedColumn<int> serverRevision = i0.GeneratedColumn<int>(
    'server_revision',
    aliasedName,
    true,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _typeMeta = const i0.VerificationMeta(
    'type',
  );
  @override
  late final i0.GeneratedColumn<String> type = i0.GeneratedColumn<String>(
    'type',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _counterIdMeta = const i0.VerificationMeta(
    'counterId',
  );
  @override
  late final i0.GeneratedColumn<String> counterId = i0.GeneratedColumn<String>(
    'counter_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _numberMeta = const i0.VerificationMeta(
    'number',
  );
  @override
  late final i0.GeneratedColumn<int> number = i0.GeneratedColumn<int>(
    'number',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _displayNumberMeta =
      const i0.VerificationMeta('displayNumber');
  @override
  late final i0.GeneratedColumn<String> displayNumber =
      i0.GeneratedColumn<String>(
        'display_number',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _openedAtMeta = const i0.VerificationMeta(
    'openedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> openedAt =
      i0.GeneratedColumn<DateTime>(
        'opened_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _closedAtMeta = const i0.VerificationMeta(
    'closedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> closedAt =
      i0.GeneratedColumn<DateTime>(
        'closed_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    status,
    type,
    counterId,
    businessDate,
    number,
    displayNumber,
    openedAt,
    closedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'orders';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredOrder> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('server_document')) {
      context.handle(
        _serverDocumentMeta,
        serverDocument.isAcceptableOrUnknown(
          data['server_document']!,
          _serverDocumentMeta,
        ),
      );
    }
    if (data.containsKey('server_revision')) {
      context.handle(
        _serverRevisionMeta,
        serverRevision.isAcceptableOrUnknown(
          data['server_revision']!,
          _serverRevisionMeta,
        ),
      );
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    if (data.containsKey('type')) {
      context.handle(
        _typeMeta,
        type.isAcceptableOrUnknown(data['type']!, _typeMeta),
      );
    } else if (isInserting) {
      context.missing(_typeMeta);
    }
    if (data.containsKey('counter_id')) {
      context.handle(
        _counterIdMeta,
        counterId.isAcceptableOrUnknown(data['counter_id']!, _counterIdMeta),
      );
    } else if (isInserting) {
      context.missing(_counterIdMeta);
    }
    if (data.containsKey('business_date')) {
      context.handle(
        _businessDateMeta,
        businessDate.isAcceptableOrUnknown(
          data['business_date']!,
          _businessDateMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_businessDateMeta);
    }
    if (data.containsKey('number')) {
      context.handle(
        _numberMeta,
        number.isAcceptableOrUnknown(data['number']!, _numberMeta),
      );
    } else if (isInserting) {
      context.missing(_numberMeta);
    }
    if (data.containsKey('display_number')) {
      context.handle(
        _displayNumberMeta,
        displayNumber.isAcceptableOrUnknown(
          data['display_number']!,
          _displayNumberMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_displayNumberMeta);
    }
    if (data.containsKey('opened_at')) {
      context.handle(
        _openedAtMeta,
        openedAt.isAcceptableOrUnknown(data['opened_at']!, _openedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_openedAtMeta);
    }
    if (data.containsKey('closed_at')) {
      context.handle(
        _closedAtMeta,
        closedAt.isAcceptableOrUnknown(data['closed_at']!, _closedAtMeta),
      );
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredOrder map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredOrder(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      serverDocument: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}server_document'],
      ),
      serverRevision: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}server_revision'],
      ),
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
      type: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}type'],
      )!,
      counterId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_id'],
      )!,
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      )!,
      number: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}number'],
      )!,
      displayNumber: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}display_number'],
      )!,
      openedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}opened_at'],
      )!,
      closedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}closed_at'],
      ),
    );
  }

  @override
  $StoredOrdersTable createAlias(String alias) {
    return $StoredOrdersTable(attachedDatabase, alias);
  }
}

class StoredOrder extends i0.DataClass
    implements i0.Insertable<i1.StoredOrder> {
  final String id;

  /// The time of the last command applied ([document]'s `changed_at`).
  final DateTime changedAt;

  /// The record as the screens show it (JSON).
  final String document;

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  final String? serverDocument;

  /// [serverDocument]'s `revision`.
  final int? serverRevision;
  final String status;
  final String type;
  final String counterId;
  final String businessDate;
  final int number;
  final String displayNumber;
  final DateTime openedAt;
  final DateTime? closedAt;
  const StoredOrder({
    required this.id,
    required this.changedAt,
    required this.document,
    this.serverDocument,
    this.serverRevision,
    required this.status,
    required this.type,
    required this.counterId,
    required this.businessDate,
    required this.number,
    required this.displayNumber,
    required this.openedAt,
    this.closedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    if (!nullToAbsent || serverDocument != null) {
      map['server_document'] = i0.Variable<String>(serverDocument);
    }
    if (!nullToAbsent || serverRevision != null) {
      map['server_revision'] = i0.Variable<int>(serverRevision);
    }
    map['status'] = i0.Variable<String>(status);
    map['type'] = i0.Variable<String>(type);
    map['counter_id'] = i0.Variable<String>(counterId);
    map['business_date'] = i0.Variable<String>(businessDate);
    map['number'] = i0.Variable<int>(number);
    map['display_number'] = i0.Variable<String>(displayNumber);
    map['opened_at'] = i0.Variable<DateTime>(openedAt);
    if (!nullToAbsent || closedAt != null) {
      map['closed_at'] = i0.Variable<DateTime>(closedAt);
    }
    return map;
  }

  i1.StoredOrdersCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredOrdersCompanion(
      id: i0.Value(id),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
      serverDocument: serverDocument == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverDocument),
      serverRevision: serverRevision == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverRevision),
      status: i0.Value(status),
      type: i0.Value(type),
      counterId: i0.Value(counterId),
      businessDate: i0.Value(businessDate),
      number: i0.Value(number),
      displayNumber: i0.Value(displayNumber),
      openedAt: i0.Value(openedAt),
      closedAt: closedAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(closedAt),
    );
  }

  factory StoredOrder.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredOrder(
      id: serializer.fromJson<String>(json['id']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
      serverDocument: serializer.fromJson<String?>(json['serverDocument']),
      serverRevision: serializer.fromJson<int?>(json['serverRevision']),
      status: serializer.fromJson<String>(json['status']),
      type: serializer.fromJson<String>(json['type']),
      counterId: serializer.fromJson<String>(json['counterId']),
      businessDate: serializer.fromJson<String>(json['businessDate']),
      number: serializer.fromJson<int>(json['number']),
      displayNumber: serializer.fromJson<String>(json['displayNumber']),
      openedAt: serializer.fromJson<DateTime>(json['openedAt']),
      closedAt: serializer.fromJson<DateTime?>(json['closedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
      'serverDocument': serializer.toJson<String?>(serverDocument),
      'serverRevision': serializer.toJson<int?>(serverRevision),
      'status': serializer.toJson<String>(status),
      'type': serializer.toJson<String>(type),
      'counterId': serializer.toJson<String>(counterId),
      'businessDate': serializer.toJson<String>(businessDate),
      'number': serializer.toJson<int>(number),
      'displayNumber': serializer.toJson<String>(displayNumber),
      'openedAt': serializer.toJson<DateTime>(openedAt),
      'closedAt': serializer.toJson<DateTime?>(closedAt),
    };
  }

  i1.StoredOrder copyWith({
    String? id,
    DateTime? changedAt,
    String? document,
    i0.Value<String?> serverDocument = const i0.Value.absent(),
    i0.Value<int?> serverRevision = const i0.Value.absent(),
    String? status,
    String? type,
    String? counterId,
    String? businessDate,
    int? number,
    String? displayNumber,
    DateTime? openedAt,
    i0.Value<DateTime?> closedAt = const i0.Value.absent(),
  }) => i1.StoredOrder(
    id: id ?? this.id,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
    serverDocument: serverDocument.present
        ? serverDocument.value
        : this.serverDocument,
    serverRevision: serverRevision.present
        ? serverRevision.value
        : this.serverRevision,
    status: status ?? this.status,
    type: type ?? this.type,
    counterId: counterId ?? this.counterId,
    businessDate: businessDate ?? this.businessDate,
    number: number ?? this.number,
    displayNumber: displayNumber ?? this.displayNumber,
    openedAt: openedAt ?? this.openedAt,
    closedAt: closedAt.present ? closedAt.value : this.closedAt,
  );
  StoredOrder copyWithCompanion(i1.StoredOrdersCompanion data) {
    return StoredOrder(
      id: data.id.present ? data.id.value : this.id,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
      serverDocument: data.serverDocument.present
          ? data.serverDocument.value
          : this.serverDocument,
      serverRevision: data.serverRevision.present
          ? data.serverRevision.value
          : this.serverRevision,
      status: data.status.present ? data.status.value : this.status,
      type: data.type.present ? data.type.value : this.type,
      counterId: data.counterId.present ? data.counterId.value : this.counterId,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      number: data.number.present ? data.number.value : this.number,
      displayNumber: data.displayNumber.present
          ? data.displayNumber.value
          : this.displayNumber,
      openedAt: data.openedAt.present ? data.openedAt.value : this.openedAt,
      closedAt: data.closedAt.present ? data.closedAt.value : this.closedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredOrder(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('status: $status, ')
          ..write('type: $type, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('number: $number, ')
          ..write('displayNumber: $displayNumber, ')
          ..write('openedAt: $openedAt, ')
          ..write('closedAt: $closedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    status,
    type,
    counterId,
    businessDate,
    number,
    displayNumber,
    openedAt,
    closedAt,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredOrder &&
          other.id == this.id &&
          other.changedAt == this.changedAt &&
          other.document == this.document &&
          other.serverDocument == this.serverDocument &&
          other.serverRevision == this.serverRevision &&
          other.status == this.status &&
          other.type == this.type &&
          other.counterId == this.counterId &&
          other.businessDate == this.businessDate &&
          other.number == this.number &&
          other.displayNumber == this.displayNumber &&
          other.openedAt == this.openedAt &&
          other.closedAt == this.closedAt);
}

class StoredOrdersCompanion extends i0.UpdateCompanion<i1.StoredOrder> {
  final i0.Value<String> id;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<String?> serverDocument;
  final i0.Value<int?> serverRevision;
  final i0.Value<String> status;
  final i0.Value<String> type;
  final i0.Value<String> counterId;
  final i0.Value<String> businessDate;
  final i0.Value<int> number;
  final i0.Value<String> displayNumber;
  final i0.Value<DateTime> openedAt;
  final i0.Value<DateTime?> closedAt;
  final i0.Value<int> rowid;
  const StoredOrdersCompanion({
    this.id = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.type = const i0.Value.absent(),
    this.counterId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.number = const i0.Value.absent(),
    this.displayNumber = const i0.Value.absent(),
    this.openedAt = const i0.Value.absent(),
    this.closedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredOrdersCompanion.insert({
    required String id,
    required DateTime changedAt,
    required String document,
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    required String status,
    required String type,
    required String counterId,
    required String businessDate,
    required int number,
    required String displayNumber,
    required DateTime openedAt,
    this.closedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document),
       status = i0.Value(status),
       type = i0.Value(type),
       counterId = i0.Value(counterId),
       businessDate = i0.Value(businessDate),
       number = i0.Value(number),
       displayNumber = i0.Value(displayNumber),
       openedAt = i0.Value(openedAt);
  static i0.Insertable<i1.StoredOrder> custom({
    i0.Expression<String>? id,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<String>? serverDocument,
    i0.Expression<int>? serverRevision,
    i0.Expression<String>? status,
    i0.Expression<String>? type,
    i0.Expression<String>? counterId,
    i0.Expression<String>? businessDate,
    i0.Expression<int>? number,
    i0.Expression<String>? displayNumber,
    i0.Expression<DateTime>? openedAt,
    i0.Expression<DateTime>? closedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (serverDocument != null) 'server_document': serverDocument,
      if (serverRevision != null) 'server_revision': serverRevision,
      if (status != null) 'status': status,
      if (type != null) 'type': type,
      if (counterId != null) 'counter_id': counterId,
      if (businessDate != null) 'business_date': businessDate,
      if (number != null) 'number': number,
      if (displayNumber != null) 'display_number': displayNumber,
      if (openedAt != null) 'opened_at': openedAt,
      if (closedAt != null) 'closed_at': closedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredOrdersCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<String?>? serverDocument,
    i0.Value<int?>? serverRevision,
    i0.Value<String>? status,
    i0.Value<String>? type,
    i0.Value<String>? counterId,
    i0.Value<String>? businessDate,
    i0.Value<int>? number,
    i0.Value<String>? displayNumber,
    i0.Value<DateTime>? openedAt,
    i0.Value<DateTime?>? closedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredOrdersCompanion(
      id: id ?? this.id,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      serverDocument: serverDocument ?? this.serverDocument,
      serverRevision: serverRevision ?? this.serverRevision,
      status: status ?? this.status,
      type: type ?? this.type,
      counterId: counterId ?? this.counterId,
      businessDate: businessDate ?? this.businessDate,
      number: number ?? this.number,
      displayNumber: displayNumber ?? this.displayNumber,
      openedAt: openedAt ?? this.openedAt,
      closedAt: closedAt ?? this.closedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (serverDocument.present) {
      map['server_document'] = i0.Variable<String>(serverDocument.value);
    }
    if (serverRevision.present) {
      map['server_revision'] = i0.Variable<int>(serverRevision.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (type.present) {
      map['type'] = i0.Variable<String>(type.value);
    }
    if (counterId.present) {
      map['counter_id'] = i0.Variable<String>(counterId.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (number.present) {
      map['number'] = i0.Variable<int>(number.value);
    }
    if (displayNumber.present) {
      map['display_number'] = i0.Variable<String>(displayNumber.value);
    }
    if (openedAt.present) {
      map['opened_at'] = i0.Variable<DateTime>(openedAt.value);
    }
    if (closedAt.present) {
      map['closed_at'] = i0.Variable<DateTime>(closedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredOrdersCompanion(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('status: $status, ')
          ..write('type: $type, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('number: $number, ')
          ..write('displayNumber: $displayNumber, ')
          ..write('openedAt: $openedAt, ')
          ..write('closedAt: $closedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

i0.Index get ordersStatus =>
    i0.Index('orders_status', 'CREATE INDEX orders_status ON orders (status)');

class $StoredBusinessDaysTable extends i2.StoredBusinessDays
    with i0.TableInfo<$StoredBusinessDaysTable, i1.StoredBusinessDay> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredBusinessDaysTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _serverDocumentMeta =
      const i0.VerificationMeta('serverDocument');
  @override
  late final i0.GeneratedColumn<String> serverDocument =
      i0.GeneratedColumn<String>(
        'server_document',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _serverRevisionMeta =
      const i0.VerificationMeta('serverRevision');
  @override
  late final i0.GeneratedColumn<int> serverRevision = i0.GeneratedColumn<int>(
    'server_revision',
    aliasedName,
    true,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
        defaultConstraints: i0.GeneratedColumn.constraintIsAlways('UNIQUE'),
      );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    businessDate,
    status,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'business_days';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredBusinessDay> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('server_document')) {
      context.handle(
        _serverDocumentMeta,
        serverDocument.isAcceptableOrUnknown(
          data['server_document']!,
          _serverDocumentMeta,
        ),
      );
    }
    if (data.containsKey('server_revision')) {
      context.handle(
        _serverRevisionMeta,
        serverRevision.isAcceptableOrUnknown(
          data['server_revision']!,
          _serverRevisionMeta,
        ),
      );
    }
    if (data.containsKey('business_date')) {
      context.handle(
        _businessDateMeta,
        businessDate.isAcceptableOrUnknown(
          data['business_date']!,
          _businessDateMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_businessDateMeta);
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredBusinessDay map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredBusinessDay(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      serverDocument: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}server_document'],
      ),
      serverRevision: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}server_revision'],
      ),
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      )!,
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
    );
  }

  @override
  $StoredBusinessDaysTable createAlias(String alias) {
    return $StoredBusinessDaysTable(attachedDatabase, alias);
  }
}

class StoredBusinessDay extends i0.DataClass
    implements i0.Insertable<i1.StoredBusinessDay> {
  final String id;

  /// The time of the last command applied ([document]'s `changed_at`).
  final DateTime changedAt;

  /// The record as the screens show it (JSON).
  final String document;

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  final String? serverDocument;

  /// [serverDocument]'s `revision`.
  final int? serverRevision;
  final String businessDate;
  final String status;
  const StoredBusinessDay({
    required this.id,
    required this.changedAt,
    required this.document,
    this.serverDocument,
    this.serverRevision,
    required this.businessDate,
    required this.status,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    if (!nullToAbsent || serverDocument != null) {
      map['server_document'] = i0.Variable<String>(serverDocument);
    }
    if (!nullToAbsent || serverRevision != null) {
      map['server_revision'] = i0.Variable<int>(serverRevision);
    }
    map['business_date'] = i0.Variable<String>(businessDate);
    map['status'] = i0.Variable<String>(status);
    return map;
  }

  i1.StoredBusinessDaysCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredBusinessDaysCompanion(
      id: i0.Value(id),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
      serverDocument: serverDocument == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverDocument),
      serverRevision: serverRevision == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverRevision),
      businessDate: i0.Value(businessDate),
      status: i0.Value(status),
    );
  }

  factory StoredBusinessDay.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredBusinessDay(
      id: serializer.fromJson<String>(json['id']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
      serverDocument: serializer.fromJson<String?>(json['serverDocument']),
      serverRevision: serializer.fromJson<int?>(json['serverRevision']),
      businessDate: serializer.fromJson<String>(json['businessDate']),
      status: serializer.fromJson<String>(json['status']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
      'serverDocument': serializer.toJson<String?>(serverDocument),
      'serverRevision': serializer.toJson<int?>(serverRevision),
      'businessDate': serializer.toJson<String>(businessDate),
      'status': serializer.toJson<String>(status),
    };
  }

  i1.StoredBusinessDay copyWith({
    String? id,
    DateTime? changedAt,
    String? document,
    i0.Value<String?> serverDocument = const i0.Value.absent(),
    i0.Value<int?> serverRevision = const i0.Value.absent(),
    String? businessDate,
    String? status,
  }) => i1.StoredBusinessDay(
    id: id ?? this.id,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
    serverDocument: serverDocument.present
        ? serverDocument.value
        : this.serverDocument,
    serverRevision: serverRevision.present
        ? serverRevision.value
        : this.serverRevision,
    businessDate: businessDate ?? this.businessDate,
    status: status ?? this.status,
  );
  StoredBusinessDay copyWithCompanion(i1.StoredBusinessDaysCompanion data) {
    return StoredBusinessDay(
      id: data.id.present ? data.id.value : this.id,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
      serverDocument: data.serverDocument.present
          ? data.serverDocument.value
          : this.serverDocument,
      serverRevision: data.serverRevision.present
          ? data.serverRevision.value
          : this.serverRevision,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      status: data.status.present ? data.status.value : this.status,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredBusinessDay(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('businessDate: $businessDate, ')
          ..write('status: $status')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    businessDate,
    status,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredBusinessDay &&
          other.id == this.id &&
          other.changedAt == this.changedAt &&
          other.document == this.document &&
          other.serverDocument == this.serverDocument &&
          other.serverRevision == this.serverRevision &&
          other.businessDate == this.businessDate &&
          other.status == this.status);
}

class StoredBusinessDaysCompanion
    extends i0.UpdateCompanion<i1.StoredBusinessDay> {
  final i0.Value<String> id;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<String?> serverDocument;
  final i0.Value<int?> serverRevision;
  final i0.Value<String> businessDate;
  final i0.Value<String> status;
  final i0.Value<int> rowid;
  const StoredBusinessDaysCompanion({
    this.id = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredBusinessDaysCompanion.insert({
    required String id,
    required DateTime changedAt,
    required String document,
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    required String businessDate,
    required String status,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document),
       businessDate = i0.Value(businessDate),
       status = i0.Value(status);
  static i0.Insertable<i1.StoredBusinessDay> custom({
    i0.Expression<String>? id,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<String>? serverDocument,
    i0.Expression<int>? serverRevision,
    i0.Expression<String>? businessDate,
    i0.Expression<String>? status,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (serverDocument != null) 'server_document': serverDocument,
      if (serverRevision != null) 'server_revision': serverRevision,
      if (businessDate != null) 'business_date': businessDate,
      if (status != null) 'status': status,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredBusinessDaysCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<String?>? serverDocument,
    i0.Value<int?>? serverRevision,
    i0.Value<String>? businessDate,
    i0.Value<String>? status,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredBusinessDaysCompanion(
      id: id ?? this.id,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      serverDocument: serverDocument ?? this.serverDocument,
      serverRevision: serverRevision ?? this.serverRevision,
      businessDate: businessDate ?? this.businessDate,
      status: status ?? this.status,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (serverDocument.present) {
      map['server_document'] = i0.Variable<String>(serverDocument.value);
    }
    if (serverRevision.present) {
      map['server_revision'] = i0.Variable<int>(serverRevision.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredBusinessDaysCompanion(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('businessDate: $businessDate, ')
          ..write('status: $status, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $StoredDrawerSessionsTable extends i2.StoredDrawerSessions
    with i0.TableInfo<$StoredDrawerSessionsTable, i1.StoredDrawerSession> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredDrawerSessionsTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _serverDocumentMeta =
      const i0.VerificationMeta('serverDocument');
  @override
  late final i0.GeneratedColumn<String> serverDocument =
      i0.GeneratedColumn<String>(
        'server_document',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _serverRevisionMeta =
      const i0.VerificationMeta('serverRevision');
  @override
  late final i0.GeneratedColumn<int> serverRevision = i0.GeneratedColumn<int>(
    'server_revision',
    aliasedName,
    true,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _counterIdMeta = const i0.VerificationMeta(
    'counterId',
  );
  @override
  late final i0.GeneratedColumn<String> counterId = i0.GeneratedColumn<String>(
    'counter_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    counterId,
    businessDate,
    status,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'drawer_sessions';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredDrawerSession> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('server_document')) {
      context.handle(
        _serverDocumentMeta,
        serverDocument.isAcceptableOrUnknown(
          data['server_document']!,
          _serverDocumentMeta,
        ),
      );
    }
    if (data.containsKey('server_revision')) {
      context.handle(
        _serverRevisionMeta,
        serverRevision.isAcceptableOrUnknown(
          data['server_revision']!,
          _serverRevisionMeta,
        ),
      );
    }
    if (data.containsKey('counter_id')) {
      context.handle(
        _counterIdMeta,
        counterId.isAcceptableOrUnknown(data['counter_id']!, _counterIdMeta),
      );
    } else if (isInserting) {
      context.missing(_counterIdMeta);
    }
    if (data.containsKey('business_date')) {
      context.handle(
        _businessDateMeta,
        businessDate.isAcceptableOrUnknown(
          data['business_date']!,
          _businessDateMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_businessDateMeta);
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredDrawerSession map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredDrawerSession(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      serverDocument: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}server_document'],
      ),
      serverRevision: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}server_revision'],
      ),
      counterId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_id'],
      )!,
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      )!,
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
    );
  }

  @override
  $StoredDrawerSessionsTable createAlias(String alias) {
    return $StoredDrawerSessionsTable(attachedDatabase, alias);
  }
}

class StoredDrawerSession extends i0.DataClass
    implements i0.Insertable<i1.StoredDrawerSession> {
  final String id;

  /// The time of the last command applied ([document]'s `changed_at`).
  final DateTime changedAt;

  /// The record as the screens show it (JSON).
  final String document;

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  final String? serverDocument;

  /// [serverDocument]'s `revision`.
  final int? serverRevision;
  final String counterId;
  final String businessDate;
  final String status;
  const StoredDrawerSession({
    required this.id,
    required this.changedAt,
    required this.document,
    this.serverDocument,
    this.serverRevision,
    required this.counterId,
    required this.businessDate,
    required this.status,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    if (!nullToAbsent || serverDocument != null) {
      map['server_document'] = i0.Variable<String>(serverDocument);
    }
    if (!nullToAbsent || serverRevision != null) {
      map['server_revision'] = i0.Variable<int>(serverRevision);
    }
    map['counter_id'] = i0.Variable<String>(counterId);
    map['business_date'] = i0.Variable<String>(businessDate);
    map['status'] = i0.Variable<String>(status);
    return map;
  }

  i1.StoredDrawerSessionsCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredDrawerSessionsCompanion(
      id: i0.Value(id),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
      serverDocument: serverDocument == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverDocument),
      serverRevision: serverRevision == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverRevision),
      counterId: i0.Value(counterId),
      businessDate: i0.Value(businessDate),
      status: i0.Value(status),
    );
  }

  factory StoredDrawerSession.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredDrawerSession(
      id: serializer.fromJson<String>(json['id']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
      serverDocument: serializer.fromJson<String?>(json['serverDocument']),
      serverRevision: serializer.fromJson<int?>(json['serverRevision']),
      counterId: serializer.fromJson<String>(json['counterId']),
      businessDate: serializer.fromJson<String>(json['businessDate']),
      status: serializer.fromJson<String>(json['status']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
      'serverDocument': serializer.toJson<String?>(serverDocument),
      'serverRevision': serializer.toJson<int?>(serverRevision),
      'counterId': serializer.toJson<String>(counterId),
      'businessDate': serializer.toJson<String>(businessDate),
      'status': serializer.toJson<String>(status),
    };
  }

  i1.StoredDrawerSession copyWith({
    String? id,
    DateTime? changedAt,
    String? document,
    i0.Value<String?> serverDocument = const i0.Value.absent(),
    i0.Value<int?> serverRevision = const i0.Value.absent(),
    String? counterId,
    String? businessDate,
    String? status,
  }) => i1.StoredDrawerSession(
    id: id ?? this.id,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
    serverDocument: serverDocument.present
        ? serverDocument.value
        : this.serverDocument,
    serverRevision: serverRevision.present
        ? serverRevision.value
        : this.serverRevision,
    counterId: counterId ?? this.counterId,
    businessDate: businessDate ?? this.businessDate,
    status: status ?? this.status,
  );
  StoredDrawerSession copyWithCompanion(i1.StoredDrawerSessionsCompanion data) {
    return StoredDrawerSession(
      id: data.id.present ? data.id.value : this.id,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
      serverDocument: data.serverDocument.present
          ? data.serverDocument.value
          : this.serverDocument,
      serverRevision: data.serverRevision.present
          ? data.serverRevision.value
          : this.serverRevision,
      counterId: data.counterId.present ? data.counterId.value : this.counterId,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      status: data.status.present ? data.status.value : this.status,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredDrawerSession(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('status: $status')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    counterId,
    businessDate,
    status,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredDrawerSession &&
          other.id == this.id &&
          other.changedAt == this.changedAt &&
          other.document == this.document &&
          other.serverDocument == this.serverDocument &&
          other.serverRevision == this.serverRevision &&
          other.counterId == this.counterId &&
          other.businessDate == this.businessDate &&
          other.status == this.status);
}

class StoredDrawerSessionsCompanion
    extends i0.UpdateCompanion<i1.StoredDrawerSession> {
  final i0.Value<String> id;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<String?> serverDocument;
  final i0.Value<int?> serverRevision;
  final i0.Value<String> counterId;
  final i0.Value<String> businessDate;
  final i0.Value<String> status;
  final i0.Value<int> rowid;
  const StoredDrawerSessionsCompanion({
    this.id = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    this.counterId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredDrawerSessionsCompanion.insert({
    required String id,
    required DateTime changedAt,
    required String document,
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    required String counterId,
    required String businessDate,
    required String status,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document),
       counterId = i0.Value(counterId),
       businessDate = i0.Value(businessDate),
       status = i0.Value(status);
  static i0.Insertable<i1.StoredDrawerSession> custom({
    i0.Expression<String>? id,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<String>? serverDocument,
    i0.Expression<int>? serverRevision,
    i0.Expression<String>? counterId,
    i0.Expression<String>? businessDate,
    i0.Expression<String>? status,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (serverDocument != null) 'server_document': serverDocument,
      if (serverRevision != null) 'server_revision': serverRevision,
      if (counterId != null) 'counter_id': counterId,
      if (businessDate != null) 'business_date': businessDate,
      if (status != null) 'status': status,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredDrawerSessionsCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<String?>? serverDocument,
    i0.Value<int?>? serverRevision,
    i0.Value<String>? counterId,
    i0.Value<String>? businessDate,
    i0.Value<String>? status,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredDrawerSessionsCompanion(
      id: id ?? this.id,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      serverDocument: serverDocument ?? this.serverDocument,
      serverRevision: serverRevision ?? this.serverRevision,
      counterId: counterId ?? this.counterId,
      businessDate: businessDate ?? this.businessDate,
      status: status ?? this.status,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (serverDocument.present) {
      map['server_document'] = i0.Variable<String>(serverDocument.value);
    }
    if (serverRevision.present) {
      map['server_revision'] = i0.Variable<int>(serverRevision.value);
    }
    if (counterId.present) {
      map['counter_id'] = i0.Variable<String>(counterId.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredDrawerSessionsCompanion(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('status: $status, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $StoredClockEntriesTable extends i2.StoredClockEntries
    with i0.TableInfo<$StoredClockEntriesTable, i1.StoredClockEntry> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredClockEntriesTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _serverDocumentMeta =
      const i0.VerificationMeta('serverDocument');
  @override
  late final i0.GeneratedColumn<String> serverDocument =
      i0.GeneratedColumn<String>(
        'server_document',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _serverRevisionMeta =
      const i0.VerificationMeta('serverRevision');
  @override
  late final i0.GeneratedColumn<int> serverRevision = i0.GeneratedColumn<int>(
    'server_revision',
    aliasedName,
    true,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _staffIdMeta = const i0.VerificationMeta(
    'staffId',
  );
  @override
  late final i0.GeneratedColumn<String> staffId = i0.GeneratedColumn<String>(
    'staff_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _clockedOutAtMeta =
      const i0.VerificationMeta('clockedOutAt');
  @override
  late final i0.GeneratedColumn<DateTime> clockedOutAt =
      i0.GeneratedColumn<DateTime>(
        'clocked_out_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    staffId,
    businessDate,
    clockedOutAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'clock_entries';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredClockEntry> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('server_document')) {
      context.handle(
        _serverDocumentMeta,
        serverDocument.isAcceptableOrUnknown(
          data['server_document']!,
          _serverDocumentMeta,
        ),
      );
    }
    if (data.containsKey('server_revision')) {
      context.handle(
        _serverRevisionMeta,
        serverRevision.isAcceptableOrUnknown(
          data['server_revision']!,
          _serverRevisionMeta,
        ),
      );
    }
    if (data.containsKey('staff_id')) {
      context.handle(
        _staffIdMeta,
        staffId.isAcceptableOrUnknown(data['staff_id']!, _staffIdMeta),
      );
    } else if (isInserting) {
      context.missing(_staffIdMeta);
    }
    if (data.containsKey('business_date')) {
      context.handle(
        _businessDateMeta,
        businessDate.isAcceptableOrUnknown(
          data['business_date']!,
          _businessDateMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_businessDateMeta);
    }
    if (data.containsKey('clocked_out_at')) {
      context.handle(
        _clockedOutAtMeta,
        clockedOutAt.isAcceptableOrUnknown(
          data['clocked_out_at']!,
          _clockedOutAtMeta,
        ),
      );
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredClockEntry map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredClockEntry(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      serverDocument: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}server_document'],
      ),
      serverRevision: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}server_revision'],
      ),
      staffId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}staff_id'],
      )!,
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      )!,
      clockedOutAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}clocked_out_at'],
      ),
    );
  }

  @override
  $StoredClockEntriesTable createAlias(String alias) {
    return $StoredClockEntriesTable(attachedDatabase, alias);
  }
}

class StoredClockEntry extends i0.DataClass
    implements i0.Insertable<i1.StoredClockEntry> {
  final String id;

  /// The time of the last command applied ([document]'s `changed_at`).
  final DateTime changedAt;

  /// The record as the screens show it (JSON).
  final String document;

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  final String? serverDocument;

  /// [serverDocument]'s `revision`.
  final int? serverRevision;
  final String staffId;
  final String businessDate;
  final DateTime? clockedOutAt;
  const StoredClockEntry({
    required this.id,
    required this.changedAt,
    required this.document,
    this.serverDocument,
    this.serverRevision,
    required this.staffId,
    required this.businessDate,
    this.clockedOutAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    if (!nullToAbsent || serverDocument != null) {
      map['server_document'] = i0.Variable<String>(serverDocument);
    }
    if (!nullToAbsent || serverRevision != null) {
      map['server_revision'] = i0.Variable<int>(serverRevision);
    }
    map['staff_id'] = i0.Variable<String>(staffId);
    map['business_date'] = i0.Variable<String>(businessDate);
    if (!nullToAbsent || clockedOutAt != null) {
      map['clocked_out_at'] = i0.Variable<DateTime>(clockedOutAt);
    }
    return map;
  }

  i1.StoredClockEntriesCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredClockEntriesCompanion(
      id: i0.Value(id),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
      serverDocument: serverDocument == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverDocument),
      serverRevision: serverRevision == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverRevision),
      staffId: i0.Value(staffId),
      businessDate: i0.Value(businessDate),
      clockedOutAt: clockedOutAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(clockedOutAt),
    );
  }

  factory StoredClockEntry.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredClockEntry(
      id: serializer.fromJson<String>(json['id']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
      serverDocument: serializer.fromJson<String?>(json['serverDocument']),
      serverRevision: serializer.fromJson<int?>(json['serverRevision']),
      staffId: serializer.fromJson<String>(json['staffId']),
      businessDate: serializer.fromJson<String>(json['businessDate']),
      clockedOutAt: serializer.fromJson<DateTime?>(json['clockedOutAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
      'serverDocument': serializer.toJson<String?>(serverDocument),
      'serverRevision': serializer.toJson<int?>(serverRevision),
      'staffId': serializer.toJson<String>(staffId),
      'businessDate': serializer.toJson<String>(businessDate),
      'clockedOutAt': serializer.toJson<DateTime?>(clockedOutAt),
    };
  }

  i1.StoredClockEntry copyWith({
    String? id,
    DateTime? changedAt,
    String? document,
    i0.Value<String?> serverDocument = const i0.Value.absent(),
    i0.Value<int?> serverRevision = const i0.Value.absent(),
    String? staffId,
    String? businessDate,
    i0.Value<DateTime?> clockedOutAt = const i0.Value.absent(),
  }) => i1.StoredClockEntry(
    id: id ?? this.id,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
    serverDocument: serverDocument.present
        ? serverDocument.value
        : this.serverDocument,
    serverRevision: serverRevision.present
        ? serverRevision.value
        : this.serverRevision,
    staffId: staffId ?? this.staffId,
    businessDate: businessDate ?? this.businessDate,
    clockedOutAt: clockedOutAt.present ? clockedOutAt.value : this.clockedOutAt,
  );
  StoredClockEntry copyWithCompanion(i1.StoredClockEntriesCompanion data) {
    return StoredClockEntry(
      id: data.id.present ? data.id.value : this.id,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
      serverDocument: data.serverDocument.present
          ? data.serverDocument.value
          : this.serverDocument,
      serverRevision: data.serverRevision.present
          ? data.serverRevision.value
          : this.serverRevision,
      staffId: data.staffId.present ? data.staffId.value : this.staffId,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      clockedOutAt: data.clockedOutAt.present
          ? data.clockedOutAt.value
          : this.clockedOutAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredClockEntry(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('staffId: $staffId, ')
          ..write('businessDate: $businessDate, ')
          ..write('clockedOutAt: $clockedOutAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    staffId,
    businessDate,
    clockedOutAt,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredClockEntry &&
          other.id == this.id &&
          other.changedAt == this.changedAt &&
          other.document == this.document &&
          other.serverDocument == this.serverDocument &&
          other.serverRevision == this.serverRevision &&
          other.staffId == this.staffId &&
          other.businessDate == this.businessDate &&
          other.clockedOutAt == this.clockedOutAt);
}

class StoredClockEntriesCompanion
    extends i0.UpdateCompanion<i1.StoredClockEntry> {
  final i0.Value<String> id;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<String?> serverDocument;
  final i0.Value<int?> serverRevision;
  final i0.Value<String> staffId;
  final i0.Value<String> businessDate;
  final i0.Value<DateTime?> clockedOutAt;
  final i0.Value<int> rowid;
  const StoredClockEntriesCompanion({
    this.id = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    this.staffId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.clockedOutAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredClockEntriesCompanion.insert({
    required String id,
    required DateTime changedAt,
    required String document,
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    required String staffId,
    required String businessDate,
    this.clockedOutAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document),
       staffId = i0.Value(staffId),
       businessDate = i0.Value(businessDate);
  static i0.Insertable<i1.StoredClockEntry> custom({
    i0.Expression<String>? id,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<String>? serverDocument,
    i0.Expression<int>? serverRevision,
    i0.Expression<String>? staffId,
    i0.Expression<String>? businessDate,
    i0.Expression<DateTime>? clockedOutAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (serverDocument != null) 'server_document': serverDocument,
      if (serverRevision != null) 'server_revision': serverRevision,
      if (staffId != null) 'staff_id': staffId,
      if (businessDate != null) 'business_date': businessDate,
      if (clockedOutAt != null) 'clocked_out_at': clockedOutAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredClockEntriesCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<String?>? serverDocument,
    i0.Value<int?>? serverRevision,
    i0.Value<String>? staffId,
    i0.Value<String>? businessDate,
    i0.Value<DateTime?>? clockedOutAt,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredClockEntriesCompanion(
      id: id ?? this.id,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      serverDocument: serverDocument ?? this.serverDocument,
      serverRevision: serverRevision ?? this.serverRevision,
      staffId: staffId ?? this.staffId,
      businessDate: businessDate ?? this.businessDate,
      clockedOutAt: clockedOutAt ?? this.clockedOutAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (serverDocument.present) {
      map['server_document'] = i0.Variable<String>(serverDocument.value);
    }
    if (serverRevision.present) {
      map['server_revision'] = i0.Variable<int>(serverRevision.value);
    }
    if (staffId.present) {
      map['staff_id'] = i0.Variable<String>(staffId.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (clockedOutAt.present) {
      map['clocked_out_at'] = i0.Variable<DateTime>(clockedOutAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredClockEntriesCompanion(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('staffId: $staffId, ')
          ..write('businessDate: $businessDate, ')
          ..write('clockedOutAt: $clockedOutAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $StoredTrainingSessionsTable extends i2.StoredTrainingSessions
    with i0.TableInfo<$StoredTrainingSessionsTable, i1.StoredTrainingSession> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredTrainingSessionsTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _serverDocumentMeta =
      const i0.VerificationMeta('serverDocument');
  @override
  late final i0.GeneratedColumn<String> serverDocument =
      i0.GeneratedColumn<String>(
        'server_document',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _serverRevisionMeta =
      const i0.VerificationMeta('serverRevision');
  @override
  late final i0.GeneratedColumn<int> serverRevision = i0.GeneratedColumn<int>(
    'server_revision',
    aliasedName,
    true,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _deviceIdMeta = const i0.VerificationMeta(
    'deviceId',
  );
  @override
  late final i0.GeneratedColumn<String> deviceId = i0.GeneratedColumn<String>(
    'device_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _counterIdMeta = const i0.VerificationMeta(
    'counterId',
  );
  @override
  late final i0.GeneratedColumn<String> counterId = i0.GeneratedColumn<String>(
    'counter_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _endedAtMeta = const i0.VerificationMeta(
    'endedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> endedAt =
      i0.GeneratedColumn<DateTime>(
        'ended_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    deviceId,
    counterId,
    endedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'training_sessions';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredTrainingSession> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('server_document')) {
      context.handle(
        _serverDocumentMeta,
        serverDocument.isAcceptableOrUnknown(
          data['server_document']!,
          _serverDocumentMeta,
        ),
      );
    }
    if (data.containsKey('server_revision')) {
      context.handle(
        _serverRevisionMeta,
        serverRevision.isAcceptableOrUnknown(
          data['server_revision']!,
          _serverRevisionMeta,
        ),
      );
    }
    if (data.containsKey('device_id')) {
      context.handle(
        _deviceIdMeta,
        deviceId.isAcceptableOrUnknown(data['device_id']!, _deviceIdMeta),
      );
    } else if (isInserting) {
      context.missing(_deviceIdMeta);
    }
    if (data.containsKey('counter_id')) {
      context.handle(
        _counterIdMeta,
        counterId.isAcceptableOrUnknown(data['counter_id']!, _counterIdMeta),
      );
    } else if (isInserting) {
      context.missing(_counterIdMeta);
    }
    if (data.containsKey('ended_at')) {
      context.handle(
        _endedAtMeta,
        endedAt.isAcceptableOrUnknown(data['ended_at']!, _endedAtMeta),
      );
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredTrainingSession map(
    Map<String, dynamic> data, {
    String? tablePrefix,
  }) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredTrainingSession(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      serverDocument: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}server_document'],
      ),
      serverRevision: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}server_revision'],
      ),
      deviceId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}device_id'],
      )!,
      counterId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_id'],
      )!,
      endedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}ended_at'],
      ),
    );
  }

  @override
  $StoredTrainingSessionsTable createAlias(String alias) {
    return $StoredTrainingSessionsTable(attachedDatabase, alias);
  }
}

class StoredTrainingSession extends i0.DataClass
    implements i0.Insertable<i1.StoredTrainingSession> {
  final String id;

  /// The time of the last command applied ([document]'s `changed_at`).
  final DateTime changedAt;

  /// The record as the screens show it (JSON).
  final String document;

  /// The record as the feed last sent it (JSON), or null while the server
  /// has not sent it (made here, not yet pulled).
  final String? serverDocument;

  /// [serverDocument]'s `revision`.
  final int? serverRevision;
  final String deviceId;
  final String counterId;
  final DateTime? endedAt;
  const StoredTrainingSession({
    required this.id,
    required this.changedAt,
    required this.document,
    this.serverDocument,
    this.serverRevision,
    required this.deviceId,
    required this.counterId,
    this.endedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    if (!nullToAbsent || serverDocument != null) {
      map['server_document'] = i0.Variable<String>(serverDocument);
    }
    if (!nullToAbsent || serverRevision != null) {
      map['server_revision'] = i0.Variable<int>(serverRevision);
    }
    map['device_id'] = i0.Variable<String>(deviceId);
    map['counter_id'] = i0.Variable<String>(counterId);
    if (!nullToAbsent || endedAt != null) {
      map['ended_at'] = i0.Variable<DateTime>(endedAt);
    }
    return map;
  }

  i1.StoredTrainingSessionsCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredTrainingSessionsCompanion(
      id: i0.Value(id),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
      serverDocument: serverDocument == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverDocument),
      serverRevision: serverRevision == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(serverRevision),
      deviceId: i0.Value(deviceId),
      counterId: i0.Value(counterId),
      endedAt: endedAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(endedAt),
    );
  }

  factory StoredTrainingSession.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredTrainingSession(
      id: serializer.fromJson<String>(json['id']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
      serverDocument: serializer.fromJson<String?>(json['serverDocument']),
      serverRevision: serializer.fromJson<int?>(json['serverRevision']),
      deviceId: serializer.fromJson<String>(json['deviceId']),
      counterId: serializer.fromJson<String>(json['counterId']),
      endedAt: serializer.fromJson<DateTime?>(json['endedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
      'serverDocument': serializer.toJson<String?>(serverDocument),
      'serverRevision': serializer.toJson<int?>(serverRevision),
      'deviceId': serializer.toJson<String>(deviceId),
      'counterId': serializer.toJson<String>(counterId),
      'endedAt': serializer.toJson<DateTime?>(endedAt),
    };
  }

  i1.StoredTrainingSession copyWith({
    String? id,
    DateTime? changedAt,
    String? document,
    i0.Value<String?> serverDocument = const i0.Value.absent(),
    i0.Value<int?> serverRevision = const i0.Value.absent(),
    String? deviceId,
    String? counterId,
    i0.Value<DateTime?> endedAt = const i0.Value.absent(),
  }) => i1.StoredTrainingSession(
    id: id ?? this.id,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
    serverDocument: serverDocument.present
        ? serverDocument.value
        : this.serverDocument,
    serverRevision: serverRevision.present
        ? serverRevision.value
        : this.serverRevision,
    deviceId: deviceId ?? this.deviceId,
    counterId: counterId ?? this.counterId,
    endedAt: endedAt.present ? endedAt.value : this.endedAt,
  );
  StoredTrainingSession copyWithCompanion(
    i1.StoredTrainingSessionsCompanion data,
  ) {
    return StoredTrainingSession(
      id: data.id.present ? data.id.value : this.id,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
      serverDocument: data.serverDocument.present
          ? data.serverDocument.value
          : this.serverDocument,
      serverRevision: data.serverRevision.present
          ? data.serverRevision.value
          : this.serverRevision,
      deviceId: data.deviceId.present ? data.deviceId.value : this.deviceId,
      counterId: data.counterId.present ? data.counterId.value : this.counterId,
      endedAt: data.endedAt.present ? data.endedAt.value : this.endedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredTrainingSession(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('deviceId: $deviceId, ')
          ..write('counterId: $counterId, ')
          ..write('endedAt: $endedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    changedAt,
    document,
    serverDocument,
    serverRevision,
    deviceId,
    counterId,
    endedAt,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredTrainingSession &&
          other.id == this.id &&
          other.changedAt == this.changedAt &&
          other.document == this.document &&
          other.serverDocument == this.serverDocument &&
          other.serverRevision == this.serverRevision &&
          other.deviceId == this.deviceId &&
          other.counterId == this.counterId &&
          other.endedAt == this.endedAt);
}

class StoredTrainingSessionsCompanion
    extends i0.UpdateCompanion<i1.StoredTrainingSession> {
  final i0.Value<String> id;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<String?> serverDocument;
  final i0.Value<int?> serverRevision;
  final i0.Value<String> deviceId;
  final i0.Value<String> counterId;
  final i0.Value<DateTime?> endedAt;
  final i0.Value<int> rowid;
  const StoredTrainingSessionsCompanion({
    this.id = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    this.deviceId = const i0.Value.absent(),
    this.counterId = const i0.Value.absent(),
    this.endedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredTrainingSessionsCompanion.insert({
    required String id,
    required DateTime changedAt,
    required String document,
    this.serverDocument = const i0.Value.absent(),
    this.serverRevision = const i0.Value.absent(),
    required String deviceId,
    required String counterId,
    this.endedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document),
       deviceId = i0.Value(deviceId),
       counterId = i0.Value(counterId);
  static i0.Insertable<i1.StoredTrainingSession> custom({
    i0.Expression<String>? id,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<String>? serverDocument,
    i0.Expression<int>? serverRevision,
    i0.Expression<String>? deviceId,
    i0.Expression<String>? counterId,
    i0.Expression<DateTime>? endedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (serverDocument != null) 'server_document': serverDocument,
      if (serverRevision != null) 'server_revision': serverRevision,
      if (deviceId != null) 'device_id': deviceId,
      if (counterId != null) 'counter_id': counterId,
      if (endedAt != null) 'ended_at': endedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredTrainingSessionsCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<String?>? serverDocument,
    i0.Value<int?>? serverRevision,
    i0.Value<String>? deviceId,
    i0.Value<String>? counterId,
    i0.Value<DateTime?>? endedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredTrainingSessionsCompanion(
      id: id ?? this.id,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      serverDocument: serverDocument ?? this.serverDocument,
      serverRevision: serverRevision ?? this.serverRevision,
      deviceId: deviceId ?? this.deviceId,
      counterId: counterId ?? this.counterId,
      endedAt: endedAt ?? this.endedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (serverDocument.present) {
      map['server_document'] = i0.Variable<String>(serverDocument.value);
    }
    if (serverRevision.present) {
      map['server_revision'] = i0.Variable<int>(serverRevision.value);
    }
    if (deviceId.present) {
      map['device_id'] = i0.Variable<String>(deviceId.value);
    }
    if (counterId.present) {
      map['counter_id'] = i0.Variable<String>(counterId.value);
    }
    if (endedAt.present) {
      map['ended_at'] = i0.Variable<DateTime>(endedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredTrainingSessionsCompanion(')
          ..write('id: $id, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('serverDocument: $serverDocument, ')
          ..write('serverRevision: $serverRevision, ')
          ..write('deviceId: $deviceId, ')
          ..write('counterId: $counterId, ')
          ..write('endedAt: $endedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

i0.Index get practiceOrdersSessionStatus => i0.Index(
  'practice_orders_session_status',
  'CREATE INDEX practice_orders_session_status ON practice_orders (training_session_id, status)',
);

class $PracticeOrdersTable extends i2.PracticeOrders
    with i0.TableInfo<$PracticeOrdersTable, i1.PracticeOrder> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $PracticeOrdersTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _trainingSessionIdMeta =
      const i0.VerificationMeta('trainingSessionId');
  @override
  late final i0.GeneratedColumn<String> trainingSessionId =
      i0.GeneratedColumn<String>(
        'training_session_id',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _counterIdMeta = const i0.VerificationMeta(
    'counterId',
  );
  @override
  late final i0.GeneratedColumn<String> counterId = i0.GeneratedColumn<String>(
    'counter_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _numberMeta = const i0.VerificationMeta(
    'number',
  );
  @override
  late final i0.GeneratedColumn<int> number = i0.GeneratedColumn<int>(
    'number',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _displayNumberMeta =
      const i0.VerificationMeta('displayNumber');
  @override
  late final i0.GeneratedColumn<String> displayNumber =
      i0.GeneratedColumn<String>(
        'display_number',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _typeMeta = const i0.VerificationMeta(
    'type',
  );
  @override
  late final i0.GeneratedColumn<String> type = i0.GeneratedColumn<String>(
    'type',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _openedAtMeta = const i0.VerificationMeta(
    'openedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> openedAt =
      i0.GeneratedColumn<DateTime>(
        'opened_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _closedAtMeta = const i0.VerificationMeta(
    'closedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> closedAt =
      i0.GeneratedColumn<DateTime>(
        'closed_at',
        aliasedName,
        true,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _changedAtMeta = const i0.VerificationMeta(
    'changedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> changedAt =
      i0.GeneratedColumn<DateTime>(
        'changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    trainingSessionId,
    counterId,
    businessDate,
    number,
    displayNumber,
    type,
    status,
    openedAt,
    closedAt,
    changedAt,
    document,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'practice_orders';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.PracticeOrder> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('training_session_id')) {
      context.handle(
        _trainingSessionIdMeta,
        trainingSessionId.isAcceptableOrUnknown(
          data['training_session_id']!,
          _trainingSessionIdMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_trainingSessionIdMeta);
    }
    if (data.containsKey('counter_id')) {
      context.handle(
        _counterIdMeta,
        counterId.isAcceptableOrUnknown(data['counter_id']!, _counterIdMeta),
      );
    } else if (isInserting) {
      context.missing(_counterIdMeta);
    }
    if (data.containsKey('business_date')) {
      context.handle(
        _businessDateMeta,
        businessDate.isAcceptableOrUnknown(
          data['business_date']!,
          _businessDateMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_businessDateMeta);
    }
    if (data.containsKey('number')) {
      context.handle(
        _numberMeta,
        number.isAcceptableOrUnknown(data['number']!, _numberMeta),
      );
    } else if (isInserting) {
      context.missing(_numberMeta);
    }
    if (data.containsKey('display_number')) {
      context.handle(
        _displayNumberMeta,
        displayNumber.isAcceptableOrUnknown(
          data['display_number']!,
          _displayNumberMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_displayNumberMeta);
    }
    if (data.containsKey('type')) {
      context.handle(
        _typeMeta,
        type.isAcceptableOrUnknown(data['type']!, _typeMeta),
      );
    } else if (isInserting) {
      context.missing(_typeMeta);
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    if (data.containsKey('opened_at')) {
      context.handle(
        _openedAtMeta,
        openedAt.isAcceptableOrUnknown(data['opened_at']!, _openedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_openedAtMeta);
    }
    if (data.containsKey('closed_at')) {
      context.handle(
        _closedAtMeta,
        closedAt.isAcceptableOrUnknown(data['closed_at']!, _closedAtMeta),
      );
    }
    if (data.containsKey('changed_at')) {
      context.handle(
        _changedAtMeta,
        changedAt.isAcceptableOrUnknown(data['changed_at']!, _changedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_changedAtMeta);
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.PracticeOrder map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.PracticeOrder(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      trainingSessionId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}training_session_id'],
      )!,
      counterId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_id'],
      )!,
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      )!,
      number: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}number'],
      )!,
      displayNumber: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}display_number'],
      )!,
      type: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}type'],
      )!,
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
      openedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}opened_at'],
      )!,
      closedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}closed_at'],
      ),
      changedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}changed_at'],
      )!,
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
    );
  }

  @override
  $PracticeOrdersTable createAlias(String alias) {
    return $PracticeOrdersTable(attachedDatabase, alias);
  }
}

class PracticeOrder extends i0.DataClass
    implements i0.Insertable<i1.PracticeOrder> {
  final String id;
  final String trainingSessionId;
  final String counterId;
  final String businessDate;
  final int number;
  final String displayNumber;
  final String type;
  final String status;
  final DateTime openedAt;
  final DateTime? closedAt;
  final DateTime changedAt;

  /// The order (JSON), as `OrderDocument` writes it.
  final String document;
  const PracticeOrder({
    required this.id,
    required this.trainingSessionId,
    required this.counterId,
    required this.businessDate,
    required this.number,
    required this.displayNumber,
    required this.type,
    required this.status,
    required this.openedAt,
    this.closedAt,
    required this.changedAt,
    required this.document,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['training_session_id'] = i0.Variable<String>(trainingSessionId);
    map['counter_id'] = i0.Variable<String>(counterId);
    map['business_date'] = i0.Variable<String>(businessDate);
    map['number'] = i0.Variable<int>(number);
    map['display_number'] = i0.Variable<String>(displayNumber);
    map['type'] = i0.Variable<String>(type);
    map['status'] = i0.Variable<String>(status);
    map['opened_at'] = i0.Variable<DateTime>(openedAt);
    if (!nullToAbsent || closedAt != null) {
      map['closed_at'] = i0.Variable<DateTime>(closedAt);
    }
    map['changed_at'] = i0.Variable<DateTime>(changedAt);
    map['document'] = i0.Variable<String>(document);
    return map;
  }

  i1.PracticeOrdersCompanion toCompanion(bool nullToAbsent) {
    return i1.PracticeOrdersCompanion(
      id: i0.Value(id),
      trainingSessionId: i0.Value(trainingSessionId),
      counterId: i0.Value(counterId),
      businessDate: i0.Value(businessDate),
      number: i0.Value(number),
      displayNumber: i0.Value(displayNumber),
      type: i0.Value(type),
      status: i0.Value(status),
      openedAt: i0.Value(openedAt),
      closedAt: closedAt == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(closedAt),
      changedAt: i0.Value(changedAt),
      document: i0.Value(document),
    );
  }

  factory PracticeOrder.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return PracticeOrder(
      id: serializer.fromJson<String>(json['id']),
      trainingSessionId: serializer.fromJson<String>(json['trainingSessionId']),
      counterId: serializer.fromJson<String>(json['counterId']),
      businessDate: serializer.fromJson<String>(json['businessDate']),
      number: serializer.fromJson<int>(json['number']),
      displayNumber: serializer.fromJson<String>(json['displayNumber']),
      type: serializer.fromJson<String>(json['type']),
      status: serializer.fromJson<String>(json['status']),
      openedAt: serializer.fromJson<DateTime>(json['openedAt']),
      closedAt: serializer.fromJson<DateTime?>(json['closedAt']),
      changedAt: serializer.fromJson<DateTime>(json['changedAt']),
      document: serializer.fromJson<String>(json['document']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'trainingSessionId': serializer.toJson<String>(trainingSessionId),
      'counterId': serializer.toJson<String>(counterId),
      'businessDate': serializer.toJson<String>(businessDate),
      'number': serializer.toJson<int>(number),
      'displayNumber': serializer.toJson<String>(displayNumber),
      'type': serializer.toJson<String>(type),
      'status': serializer.toJson<String>(status),
      'openedAt': serializer.toJson<DateTime>(openedAt),
      'closedAt': serializer.toJson<DateTime?>(closedAt),
      'changedAt': serializer.toJson<DateTime>(changedAt),
      'document': serializer.toJson<String>(document),
    };
  }

  i1.PracticeOrder copyWith({
    String? id,
    String? trainingSessionId,
    String? counterId,
    String? businessDate,
    int? number,
    String? displayNumber,
    String? type,
    String? status,
    DateTime? openedAt,
    i0.Value<DateTime?> closedAt = const i0.Value.absent(),
    DateTime? changedAt,
    String? document,
  }) => i1.PracticeOrder(
    id: id ?? this.id,
    trainingSessionId: trainingSessionId ?? this.trainingSessionId,
    counterId: counterId ?? this.counterId,
    businessDate: businessDate ?? this.businessDate,
    number: number ?? this.number,
    displayNumber: displayNumber ?? this.displayNumber,
    type: type ?? this.type,
    status: status ?? this.status,
    openedAt: openedAt ?? this.openedAt,
    closedAt: closedAt.present ? closedAt.value : this.closedAt,
    changedAt: changedAt ?? this.changedAt,
    document: document ?? this.document,
  );
  PracticeOrder copyWithCompanion(i1.PracticeOrdersCompanion data) {
    return PracticeOrder(
      id: data.id.present ? data.id.value : this.id,
      trainingSessionId: data.trainingSessionId.present
          ? data.trainingSessionId.value
          : this.trainingSessionId,
      counterId: data.counterId.present ? data.counterId.value : this.counterId,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      number: data.number.present ? data.number.value : this.number,
      displayNumber: data.displayNumber.present
          ? data.displayNumber.value
          : this.displayNumber,
      type: data.type.present ? data.type.value : this.type,
      status: data.status.present ? data.status.value : this.status,
      openedAt: data.openedAt.present ? data.openedAt.value : this.openedAt,
      closedAt: data.closedAt.present ? data.closedAt.value : this.closedAt,
      changedAt: data.changedAt.present ? data.changedAt.value : this.changedAt,
      document: data.document.present ? data.document.value : this.document,
    );
  }

  @override
  String toString() {
    return (StringBuffer('PracticeOrder(')
          ..write('id: $id, ')
          ..write('trainingSessionId: $trainingSessionId, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('number: $number, ')
          ..write('displayNumber: $displayNumber, ')
          ..write('type: $type, ')
          ..write('status: $status, ')
          ..write('openedAt: $openedAt, ')
          ..write('closedAt: $closedAt, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    trainingSessionId,
    counterId,
    businessDate,
    number,
    displayNumber,
    type,
    status,
    openedAt,
    closedAt,
    changedAt,
    document,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.PracticeOrder &&
          other.id == this.id &&
          other.trainingSessionId == this.trainingSessionId &&
          other.counterId == this.counterId &&
          other.businessDate == this.businessDate &&
          other.number == this.number &&
          other.displayNumber == this.displayNumber &&
          other.type == this.type &&
          other.status == this.status &&
          other.openedAt == this.openedAt &&
          other.closedAt == this.closedAt &&
          other.changedAt == this.changedAt &&
          other.document == this.document);
}

class PracticeOrdersCompanion extends i0.UpdateCompanion<i1.PracticeOrder> {
  final i0.Value<String> id;
  final i0.Value<String> trainingSessionId;
  final i0.Value<String> counterId;
  final i0.Value<String> businessDate;
  final i0.Value<int> number;
  final i0.Value<String> displayNumber;
  final i0.Value<String> type;
  final i0.Value<String> status;
  final i0.Value<DateTime> openedAt;
  final i0.Value<DateTime?> closedAt;
  final i0.Value<DateTime> changedAt;
  final i0.Value<String> document;
  final i0.Value<int> rowid;
  const PracticeOrdersCompanion({
    this.id = const i0.Value.absent(),
    this.trainingSessionId = const i0.Value.absent(),
    this.counterId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.number = const i0.Value.absent(),
    this.displayNumber = const i0.Value.absent(),
    this.type = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.openedAt = const i0.Value.absent(),
    this.closedAt = const i0.Value.absent(),
    this.changedAt = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  PracticeOrdersCompanion.insert({
    required String id,
    required String trainingSessionId,
    required String counterId,
    required String businessDate,
    required int number,
    required String displayNumber,
    required String type,
    required String status,
    required DateTime openedAt,
    this.closedAt = const i0.Value.absent(),
    required DateTime changedAt,
    required String document,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       trainingSessionId = i0.Value(trainingSessionId),
       counterId = i0.Value(counterId),
       businessDate = i0.Value(businessDate),
       number = i0.Value(number),
       displayNumber = i0.Value(displayNumber),
       type = i0.Value(type),
       status = i0.Value(status),
       openedAt = i0.Value(openedAt),
       changedAt = i0.Value(changedAt),
       document = i0.Value(document);
  static i0.Insertable<i1.PracticeOrder> custom({
    i0.Expression<String>? id,
    i0.Expression<String>? trainingSessionId,
    i0.Expression<String>? counterId,
    i0.Expression<String>? businessDate,
    i0.Expression<int>? number,
    i0.Expression<String>? displayNumber,
    i0.Expression<String>? type,
    i0.Expression<String>? status,
    i0.Expression<DateTime>? openedAt,
    i0.Expression<DateTime>? closedAt,
    i0.Expression<DateTime>? changedAt,
    i0.Expression<String>? document,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (trainingSessionId != null) 'training_session_id': trainingSessionId,
      if (counterId != null) 'counter_id': counterId,
      if (businessDate != null) 'business_date': businessDate,
      if (number != null) 'number': number,
      if (displayNumber != null) 'display_number': displayNumber,
      if (type != null) 'type': type,
      if (status != null) 'status': status,
      if (openedAt != null) 'opened_at': openedAt,
      if (closedAt != null) 'closed_at': closedAt,
      if (changedAt != null) 'changed_at': changedAt,
      if (document != null) 'document': document,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.PracticeOrdersCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<String>? trainingSessionId,
    i0.Value<String>? counterId,
    i0.Value<String>? businessDate,
    i0.Value<int>? number,
    i0.Value<String>? displayNumber,
    i0.Value<String>? type,
    i0.Value<String>? status,
    i0.Value<DateTime>? openedAt,
    i0.Value<DateTime?>? closedAt,
    i0.Value<DateTime>? changedAt,
    i0.Value<String>? document,
    i0.Value<int>? rowid,
  }) {
    return i1.PracticeOrdersCompanion(
      id: id ?? this.id,
      trainingSessionId: trainingSessionId ?? this.trainingSessionId,
      counterId: counterId ?? this.counterId,
      businessDate: businessDate ?? this.businessDate,
      number: number ?? this.number,
      displayNumber: displayNumber ?? this.displayNumber,
      type: type ?? this.type,
      status: status ?? this.status,
      openedAt: openedAt ?? this.openedAt,
      closedAt: closedAt ?? this.closedAt,
      changedAt: changedAt ?? this.changedAt,
      document: document ?? this.document,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (trainingSessionId.present) {
      map['training_session_id'] = i0.Variable<String>(trainingSessionId.value);
    }
    if (counterId.present) {
      map['counter_id'] = i0.Variable<String>(counterId.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (number.present) {
      map['number'] = i0.Variable<int>(number.value);
    }
    if (displayNumber.present) {
      map['display_number'] = i0.Variable<String>(displayNumber.value);
    }
    if (type.present) {
      map['type'] = i0.Variable<String>(type.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (openedAt.present) {
      map['opened_at'] = i0.Variable<DateTime>(openedAt.value);
    }
    if (closedAt.present) {
      map['closed_at'] = i0.Variable<DateTime>(closedAt.value);
    }
    if (changedAt.present) {
      map['changed_at'] = i0.Variable<DateTime>(changedAt.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('PracticeOrdersCompanion(')
          ..write('id: $id, ')
          ..write('trainingSessionId: $trainingSessionId, ')
          ..write('counterId: $counterId, ')
          ..write('businessDate: $businessDate, ')
          ..write('number: $number, ')
          ..write('displayNumber: $displayNumber, ')
          ..write('type: $type, ')
          ..write('status: $status, ')
          ..write('openedAt: $openedAt, ')
          ..write('closedAt: $closedAt, ')
          ..write('changedAt: $changedAt, ')
          ..write('document: $document, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

i0.Index get taxInvoicesOrder => i0.Index(
  'tax_invoices_order',
  'CREATE INDEX tax_invoices_order ON tax_invoices (order_id)',
);

class $StoredTaxInvoicesTable extends i2.StoredTaxInvoices
    with i0.TableInfo<$StoredTaxInvoicesTable, i1.StoredTaxInvoice> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredTaxInvoicesTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _orderIdMeta = const i0.VerificationMeta(
    'orderId',
  );
  @override
  late final i0.GeneratedColumn<String> orderId = i0.GeneratedColumn<String>(
    'order_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _kindMeta = const i0.VerificationMeta(
    'kind',
  );
  @override
  late final i0.GeneratedColumn<String> kind = i0.GeneratedColumn<String>(
    'kind',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _statusMeta = const i0.VerificationMeta(
    'status',
  );
  @override
  late final i0.GeneratedColumn<String> status = i0.GeneratedColumn<String>(
    'status',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _numberMeta = const i0.VerificationMeta(
    'number',
  );
  @override
  late final i0.GeneratedColumn<String> number = i0.GeneratedColumn<String>(
    'number',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _receivedAtMeta = const i0.VerificationMeta(
    'receivedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> receivedAt =
      i0.GeneratedColumn<DateTime>(
        'received_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    orderId,
    kind,
    status,
    number,
    document,
    receivedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'tax_invoices';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredTaxInvoice> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('order_id')) {
      context.handle(
        _orderIdMeta,
        orderId.isAcceptableOrUnknown(data['order_id']!, _orderIdMeta),
      );
    } else if (isInserting) {
      context.missing(_orderIdMeta);
    }
    if (data.containsKey('kind')) {
      context.handle(
        _kindMeta,
        kind.isAcceptableOrUnknown(data['kind']!, _kindMeta),
      );
    } else if (isInserting) {
      context.missing(_kindMeta);
    }
    if (data.containsKey('status')) {
      context.handle(
        _statusMeta,
        status.isAcceptableOrUnknown(data['status']!, _statusMeta),
      );
    } else if (isInserting) {
      context.missing(_statusMeta);
    }
    if (data.containsKey('number')) {
      context.handle(
        _numberMeta,
        number.isAcceptableOrUnknown(data['number']!, _numberMeta),
      );
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('received_at')) {
      context.handle(
        _receivedAtMeta,
        receivedAt.isAcceptableOrUnknown(data['received_at']!, _receivedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_receivedAtMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StoredTaxInvoice map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredTaxInvoice(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      orderId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}order_id'],
      )!,
      kind: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}kind'],
      )!,
      status: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}status'],
      )!,
      number: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}number'],
      ),
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      receivedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}received_at'],
      )!,
    );
  }

  @override
  $StoredTaxInvoicesTable createAlias(String alias) {
    return $StoredTaxInvoicesTable(attachedDatabase, alias);
  }
}

class StoredTaxInvoice extends i0.DataClass
    implements i0.Insertable<i1.StoredTaxInvoice> {
  final String id;
  final String orderId;

  /// `invoice`, `refund_note` or `credit_note`.
  final String kind;

  /// `requested`, `issued`, `submitted`, `valid`, `invalid`, `cancelled`,
  /// `withdrawn` or `declined` (B14c).
  final String status;
  final String? number;

  /// The record as the feed last sent it (JSON).
  final String document;

  /// When the feed last sent it (it has no `changed_at`).
  final DateTime receivedAt;
  const StoredTaxInvoice({
    required this.id,
    required this.orderId,
    required this.kind,
    required this.status,
    this.number,
    required this.document,
    required this.receivedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['order_id'] = i0.Variable<String>(orderId);
    map['kind'] = i0.Variable<String>(kind);
    map['status'] = i0.Variable<String>(status);
    if (!nullToAbsent || number != null) {
      map['number'] = i0.Variable<String>(number);
    }
    map['document'] = i0.Variable<String>(document);
    map['received_at'] = i0.Variable<DateTime>(receivedAt);
    return map;
  }

  i1.StoredTaxInvoicesCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredTaxInvoicesCompanion(
      id: i0.Value(id),
      orderId: i0.Value(orderId),
      kind: i0.Value(kind),
      status: i0.Value(status),
      number: number == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(number),
      document: i0.Value(document),
      receivedAt: i0.Value(receivedAt),
    );
  }

  factory StoredTaxInvoice.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredTaxInvoice(
      id: serializer.fromJson<String>(json['id']),
      orderId: serializer.fromJson<String>(json['orderId']),
      kind: serializer.fromJson<String>(json['kind']),
      status: serializer.fromJson<String>(json['status']),
      number: serializer.fromJson<String?>(json['number']),
      document: serializer.fromJson<String>(json['document']),
      receivedAt: serializer.fromJson<DateTime>(json['receivedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'orderId': serializer.toJson<String>(orderId),
      'kind': serializer.toJson<String>(kind),
      'status': serializer.toJson<String>(status),
      'number': serializer.toJson<String?>(number),
      'document': serializer.toJson<String>(document),
      'receivedAt': serializer.toJson<DateTime>(receivedAt),
    };
  }

  i1.StoredTaxInvoice copyWith({
    String? id,
    String? orderId,
    String? kind,
    String? status,
    i0.Value<String?> number = const i0.Value.absent(),
    String? document,
    DateTime? receivedAt,
  }) => i1.StoredTaxInvoice(
    id: id ?? this.id,
    orderId: orderId ?? this.orderId,
    kind: kind ?? this.kind,
    status: status ?? this.status,
    number: number.present ? number.value : this.number,
    document: document ?? this.document,
    receivedAt: receivedAt ?? this.receivedAt,
  );
  StoredTaxInvoice copyWithCompanion(i1.StoredTaxInvoicesCompanion data) {
    return StoredTaxInvoice(
      id: data.id.present ? data.id.value : this.id,
      orderId: data.orderId.present ? data.orderId.value : this.orderId,
      kind: data.kind.present ? data.kind.value : this.kind,
      status: data.status.present ? data.status.value : this.status,
      number: data.number.present ? data.number.value : this.number,
      document: data.document.present ? data.document.value : this.document,
      receivedAt: data.receivedAt.present
          ? data.receivedAt.value
          : this.receivedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredTaxInvoice(')
          ..write('id: $id, ')
          ..write('orderId: $orderId, ')
          ..write('kind: $kind, ')
          ..write('status: $status, ')
          ..write('number: $number, ')
          ..write('document: $document, ')
          ..write('receivedAt: $receivedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode =>
      Object.hash(id, orderId, kind, status, number, document, receivedAt);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredTaxInvoice &&
          other.id == this.id &&
          other.orderId == this.orderId &&
          other.kind == this.kind &&
          other.status == this.status &&
          other.number == this.number &&
          other.document == this.document &&
          other.receivedAt == this.receivedAt);
}

class StoredTaxInvoicesCompanion
    extends i0.UpdateCompanion<i1.StoredTaxInvoice> {
  final i0.Value<String> id;
  final i0.Value<String> orderId;
  final i0.Value<String> kind;
  final i0.Value<String> status;
  final i0.Value<String?> number;
  final i0.Value<String> document;
  final i0.Value<DateTime> receivedAt;
  final i0.Value<int> rowid;
  const StoredTaxInvoicesCompanion({
    this.id = const i0.Value.absent(),
    this.orderId = const i0.Value.absent(),
    this.kind = const i0.Value.absent(),
    this.status = const i0.Value.absent(),
    this.number = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.receivedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredTaxInvoicesCompanion.insert({
    required String id,
    required String orderId,
    required String kind,
    required String status,
    this.number = const i0.Value.absent(),
    required String document,
    required DateTime receivedAt,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       orderId = i0.Value(orderId),
       kind = i0.Value(kind),
       status = i0.Value(status),
       document = i0.Value(document),
       receivedAt = i0.Value(receivedAt);
  static i0.Insertable<i1.StoredTaxInvoice> custom({
    i0.Expression<String>? id,
    i0.Expression<String>? orderId,
    i0.Expression<String>? kind,
    i0.Expression<String>? status,
    i0.Expression<String>? number,
    i0.Expression<String>? document,
    i0.Expression<DateTime>? receivedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (orderId != null) 'order_id': orderId,
      if (kind != null) 'kind': kind,
      if (status != null) 'status': status,
      if (number != null) 'number': number,
      if (document != null) 'document': document,
      if (receivedAt != null) 'received_at': receivedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredTaxInvoicesCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<String>? orderId,
    i0.Value<String>? kind,
    i0.Value<String>? status,
    i0.Value<String?>? number,
    i0.Value<String>? document,
    i0.Value<DateTime>? receivedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredTaxInvoicesCompanion(
      id: id ?? this.id,
      orderId: orderId ?? this.orderId,
      kind: kind ?? this.kind,
      status: status ?? this.status,
      number: number ?? this.number,
      document: document ?? this.document,
      receivedAt: receivedAt ?? this.receivedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (orderId.present) {
      map['order_id'] = i0.Variable<String>(orderId.value);
    }
    if (kind.present) {
      map['kind'] = i0.Variable<String>(kind.value);
    }
    if (status.present) {
      map['status'] = i0.Variable<String>(status.value);
    }
    if (number.present) {
      map['number'] = i0.Variable<String>(number.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (receivedAt.present) {
      map['received_at'] = i0.Variable<DateTime>(receivedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredTaxInvoicesCompanion(')
          ..write('id: $id, ')
          ..write('orderId: $orderId, ')
          ..write('kind: $kind, ')
          ..write('status: $status, ')
          ..write('number: $number, ')
          ..write('document: $document, ')
          ..write('receivedAt: $receivedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $StoredCatalogsTable extends i2.StoredCatalogs
    with i0.TableInfo<$StoredCatalogsTable, i1.StoredCatalog> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StoredCatalogsTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _outletIdMeta = const i0.VerificationMeta(
    'outletId',
  );
  @override
  late final i0.GeneratedColumn<String> outletId = i0.GeneratedColumn<String>(
    'outlet_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _versionMeta = const i0.VerificationMeta(
    'version',
  );
  @override
  late final i0.GeneratedColumn<String> version = i0.GeneratedColumn<String>(
    'version',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _etagMeta = const i0.VerificationMeta(
    'etag',
  );
  @override
  late final i0.GeneratedColumn<String> etag = i0.GeneratedColumn<String>(
    'etag',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _documentMeta = const i0.VerificationMeta(
    'document',
  );
  @override
  late final i0.GeneratedColumn<String> document = i0.GeneratedColumn<String>(
    'document',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _fetchedAtMeta = const i0.VerificationMeta(
    'fetchedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> fetchedAt =
      i0.GeneratedColumn<DateTime>(
        'fetched_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _checkedAtMeta = const i0.VerificationMeta(
    'checkedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> checkedAt =
      i0.GeneratedColumn<DateTime>(
        'checked_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    outletId,
    version,
    etag,
    document,
    fetchedAt,
    checkedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'catalog';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StoredCatalog> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('outlet_id')) {
      context.handle(
        _outletIdMeta,
        outletId.isAcceptableOrUnknown(data['outlet_id']!, _outletIdMeta),
      );
    } else if (isInserting) {
      context.missing(_outletIdMeta);
    }
    if (data.containsKey('version')) {
      context.handle(
        _versionMeta,
        version.isAcceptableOrUnknown(data['version']!, _versionMeta),
      );
    } else if (isInserting) {
      context.missing(_versionMeta);
    }
    if (data.containsKey('etag')) {
      context.handle(
        _etagMeta,
        etag.isAcceptableOrUnknown(data['etag']!, _etagMeta),
      );
    }
    if (data.containsKey('document')) {
      context.handle(
        _documentMeta,
        document.isAcceptableOrUnknown(data['document']!, _documentMeta),
      );
    } else if (isInserting) {
      context.missing(_documentMeta);
    }
    if (data.containsKey('fetched_at')) {
      context.handle(
        _fetchedAtMeta,
        fetchedAt.isAcceptableOrUnknown(data['fetched_at']!, _fetchedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_fetchedAtMeta);
    }
    if (data.containsKey('checked_at')) {
      context.handle(
        _checkedAtMeta,
        checkedAt.isAcceptableOrUnknown(data['checked_at']!, _checkedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_checkedAtMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {outletId};
  @override
  i1.StoredCatalog map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StoredCatalog(
      outletId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}outlet_id'],
      )!,
      version: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}version'],
      )!,
      etag: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}etag'],
      ),
      document: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}document'],
      )!,
      fetchedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}fetched_at'],
      )!,
      checkedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}checked_at'],
      )!,
    );
  }

  @override
  $StoredCatalogsTable createAlias(String alias) {
    return $StoredCatalogsTable(attachedDatabase, alias);
  }
}

class StoredCatalog extends i0.DataClass
    implements i0.Insertable<i1.StoredCatalog> {
  final String outletId;
  final String version;

  /// For `If-None-Match`.
  final String? etag;

  /// The catalogue's JSON.
  final String document;

  /// When it was last fetched (a 200).
  final DateTime fetchedAt;

  /// When the server last said it is current (a 200 or a 304).
  final DateTime checkedAt;
  const StoredCatalog({
    required this.outletId,
    required this.version,
    this.etag,
    required this.document,
    required this.fetchedAt,
    required this.checkedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['outlet_id'] = i0.Variable<String>(outletId);
    map['version'] = i0.Variable<String>(version);
    if (!nullToAbsent || etag != null) {
      map['etag'] = i0.Variable<String>(etag);
    }
    map['document'] = i0.Variable<String>(document);
    map['fetched_at'] = i0.Variable<DateTime>(fetchedAt);
    map['checked_at'] = i0.Variable<DateTime>(checkedAt);
    return map;
  }

  i1.StoredCatalogsCompanion toCompanion(bool nullToAbsent) {
    return i1.StoredCatalogsCompanion(
      outletId: i0.Value(outletId),
      version: i0.Value(version),
      etag: etag == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(etag),
      document: i0.Value(document),
      fetchedAt: i0.Value(fetchedAt),
      checkedAt: i0.Value(checkedAt),
    );
  }

  factory StoredCatalog.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StoredCatalog(
      outletId: serializer.fromJson<String>(json['outletId']),
      version: serializer.fromJson<String>(json['version']),
      etag: serializer.fromJson<String?>(json['etag']),
      document: serializer.fromJson<String>(json['document']),
      fetchedAt: serializer.fromJson<DateTime>(json['fetchedAt']),
      checkedAt: serializer.fromJson<DateTime>(json['checkedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'outletId': serializer.toJson<String>(outletId),
      'version': serializer.toJson<String>(version),
      'etag': serializer.toJson<String?>(etag),
      'document': serializer.toJson<String>(document),
      'fetchedAt': serializer.toJson<DateTime>(fetchedAt),
      'checkedAt': serializer.toJson<DateTime>(checkedAt),
    };
  }

  i1.StoredCatalog copyWith({
    String? outletId,
    String? version,
    i0.Value<String?> etag = const i0.Value.absent(),
    String? document,
    DateTime? fetchedAt,
    DateTime? checkedAt,
  }) => i1.StoredCatalog(
    outletId: outletId ?? this.outletId,
    version: version ?? this.version,
    etag: etag.present ? etag.value : this.etag,
    document: document ?? this.document,
    fetchedAt: fetchedAt ?? this.fetchedAt,
    checkedAt: checkedAt ?? this.checkedAt,
  );
  StoredCatalog copyWithCompanion(i1.StoredCatalogsCompanion data) {
    return StoredCatalog(
      outletId: data.outletId.present ? data.outletId.value : this.outletId,
      version: data.version.present ? data.version.value : this.version,
      etag: data.etag.present ? data.etag.value : this.etag,
      document: data.document.present ? data.document.value : this.document,
      fetchedAt: data.fetchedAt.present ? data.fetchedAt.value : this.fetchedAt,
      checkedAt: data.checkedAt.present ? data.checkedAt.value : this.checkedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StoredCatalog(')
          ..write('outletId: $outletId, ')
          ..write('version: $version, ')
          ..write('etag: $etag, ')
          ..write('document: $document, ')
          ..write('fetchedAt: $fetchedAt, ')
          ..write('checkedAt: $checkedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode =>
      Object.hash(outletId, version, etag, document, fetchedAt, checkedAt);
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StoredCatalog &&
          other.outletId == this.outletId &&
          other.version == this.version &&
          other.etag == this.etag &&
          other.document == this.document &&
          other.fetchedAt == this.fetchedAt &&
          other.checkedAt == this.checkedAt);
}

class StoredCatalogsCompanion extends i0.UpdateCompanion<i1.StoredCatalog> {
  final i0.Value<String> outletId;
  final i0.Value<String> version;
  final i0.Value<String?> etag;
  final i0.Value<String> document;
  final i0.Value<DateTime> fetchedAt;
  final i0.Value<DateTime> checkedAt;
  final i0.Value<int> rowid;
  const StoredCatalogsCompanion({
    this.outletId = const i0.Value.absent(),
    this.version = const i0.Value.absent(),
    this.etag = const i0.Value.absent(),
    this.document = const i0.Value.absent(),
    this.fetchedAt = const i0.Value.absent(),
    this.checkedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StoredCatalogsCompanion.insert({
    required String outletId,
    required String version,
    this.etag = const i0.Value.absent(),
    required String document,
    required DateTime fetchedAt,
    required DateTime checkedAt,
    this.rowid = const i0.Value.absent(),
  }) : outletId = i0.Value(outletId),
       version = i0.Value(version),
       document = i0.Value(document),
       fetchedAt = i0.Value(fetchedAt),
       checkedAt = i0.Value(checkedAt);
  static i0.Insertable<i1.StoredCatalog> custom({
    i0.Expression<String>? outletId,
    i0.Expression<String>? version,
    i0.Expression<String>? etag,
    i0.Expression<String>? document,
    i0.Expression<DateTime>? fetchedAt,
    i0.Expression<DateTime>? checkedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (outletId != null) 'outlet_id': outletId,
      if (version != null) 'version': version,
      if (etag != null) 'etag': etag,
      if (document != null) 'document': document,
      if (fetchedAt != null) 'fetched_at': fetchedAt,
      if (checkedAt != null) 'checked_at': checkedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StoredCatalogsCompanion copyWith({
    i0.Value<String>? outletId,
    i0.Value<String>? version,
    i0.Value<String?>? etag,
    i0.Value<String>? document,
    i0.Value<DateTime>? fetchedAt,
    i0.Value<DateTime>? checkedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.StoredCatalogsCompanion(
      outletId: outletId ?? this.outletId,
      version: version ?? this.version,
      etag: etag ?? this.etag,
      document: document ?? this.document,
      fetchedAt: fetchedAt ?? this.fetchedAt,
      checkedAt: checkedAt ?? this.checkedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (outletId.present) {
      map['outlet_id'] = i0.Variable<String>(outletId.value);
    }
    if (version.present) {
      map['version'] = i0.Variable<String>(version.value);
    }
    if (etag.present) {
      map['etag'] = i0.Variable<String>(etag.value);
    }
    if (document.present) {
      map['document'] = i0.Variable<String>(document.value);
    }
    if (fetchedAt.present) {
      map['fetched_at'] = i0.Variable<DateTime>(fetchedAt.value);
    }
    if (checkedAt.present) {
      map['checked_at'] = i0.Variable<DateTime>(checkedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StoredCatalogsCompanion(')
          ..write('outletId: $outletId, ')
          ..write('version: $version, ')
          ..write('etag: $etag, ')
          ..write('document: $document, ')
          ..write('fetchedAt: $fetchedAt, ')
          ..write('checkedAt: $checkedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}
