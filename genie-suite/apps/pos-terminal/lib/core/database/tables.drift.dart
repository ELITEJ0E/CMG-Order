// dart format width=80
// ignore_for_file: type=lint
import 'package:drift/drift.dart' as i0;
import 'package:pos_terminal/core/database/tables.drift.dart' as i1;
import 'package:pos_terminal/core/database/tables.dart' as i2;
import 'package:drift/src/runtime/query_builder/query_builder.dart' as i3;

typedef $$DevicesTableCreateCompanionBuilder = i1.DevicesCompanion Function({
  required String id,
  required String name,
  required int tenantId,
  required int lastSequence,
  required String outletId,
  required String outletName,
  required String outletTimezone,
  required String counterId,
  required String counterName,
  required int counterNumber,
  required int lastOrderNumber,
  required String receiptBaseUrl,
  i0.Value<String?> businessDayId,
  i0.Value<String?> businessDate,
  i0.Value<String?> businessDayStatus,
  i0.Value<String?> staffEtag,
  i0.Value<bool> taxInvoices,
  i0.Value<bool> members,
  required DateTime pairedAt,
  i0.Value<int> rowid,
});
typedef $$DevicesTableUpdateCompanionBuilder = i1.DevicesCompanion Function({
  i0.Value<String> id,
  i0.Value<String> name,
  i0.Value<int> tenantId,
  i0.Value<int> lastSequence,
  i0.Value<String> outletId,
  i0.Value<String> outletName,
  i0.Value<String> outletTimezone,
  i0.Value<String> counterId,
  i0.Value<String> counterName,
  i0.Value<int> counterNumber,
  i0.Value<int> lastOrderNumber,
  i0.Value<String> receiptBaseUrl,
  i0.Value<String?> businessDayId,
  i0.Value<String?> businessDate,
  i0.Value<String?> businessDayStatus,
  i0.Value<String?> staffEtag,
  i0.Value<bool> taxInvoices,
  i0.Value<bool> members,
  i0.Value<DateTime> pairedAt,
  i0.Value<int> rowid,
});

class $$DevicesTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$DevicesTable> {
  $$DevicesTableFilterComposer({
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

  i0.ColumnFilters<String> get name => $composableBuilder(
    column: $table.name,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get tenantId => $composableBuilder(
    column: $table.tenantId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get lastSequence => $composableBuilder(
    column: $table.lastSequence,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get outletName => $composableBuilder(
    column: $table.outletName,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get outletTimezone => $composableBuilder(
    column: $table.outletTimezone,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get counterName => $composableBuilder(
    column: $table.counterName,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get counterNumber => $composableBuilder(
    column: $table.counterNumber,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get lastOrderNumber => $composableBuilder(
    column: $table.lastOrderNumber,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get receiptBaseUrl => $composableBuilder(
    column: $table.receiptBaseUrl,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDayId => $composableBuilder(
    column: $table.businessDayId,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get businessDayStatus => $composableBuilder(
    column: $table.businessDayStatus,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get staffEtag => $composableBuilder(
    column: $table.staffEtag,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<bool> get taxInvoices => $composableBuilder(
    column: $table.taxInvoices,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<bool> get members => $composableBuilder(
    column: $table.members,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get pairedAt => $composableBuilder(
    column: $table.pairedAt,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$DevicesTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$DevicesTable> {
  $$DevicesTableOrderingComposer({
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

  i0.ColumnOrderings<String> get name => $composableBuilder(
    column: $table.name,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get tenantId => $composableBuilder(
    column: $table.tenantId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get lastSequence => $composableBuilder(
    column: $table.lastSequence,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get outletId => $composableBuilder(
    column: $table.outletId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get outletName => $composableBuilder(
    column: $table.outletName,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get outletTimezone => $composableBuilder(
    column: $table.outletTimezone,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterId => $composableBuilder(
    column: $table.counterId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get counterName => $composableBuilder(
    column: $table.counterName,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get counterNumber => $composableBuilder(
    column: $table.counterNumber,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get lastOrderNumber => $composableBuilder(
    column: $table.lastOrderNumber,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get receiptBaseUrl => $composableBuilder(
    column: $table.receiptBaseUrl,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDayId => $composableBuilder(
    column: $table.businessDayId,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get businessDayStatus => $composableBuilder(
    column: $table.businessDayStatus,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get staffEtag => $composableBuilder(
    column: $table.staffEtag,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<bool> get taxInvoices => $composableBuilder(
    column: $table.taxInvoices,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<bool> get members => $composableBuilder(
    column: $table.members,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get pairedAt => $composableBuilder(
    column: $table.pairedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$DevicesTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$DevicesTable> {
  $$DevicesTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<String> get name =>
      $composableBuilder(column: $table.name, builder: (column) => column);

  i0.GeneratedColumn<int> get tenantId =>
      $composableBuilder(column: $table.tenantId, builder: (column) => column);

  i0.GeneratedColumn<int> get lastSequence => $composableBuilder(
    column: $table.lastSequence,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get outletId =>
      $composableBuilder(column: $table.outletId, builder: (column) => column);

  i0.GeneratedColumn<String> get outletName => $composableBuilder(
    column: $table.outletName,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get outletTimezone => $composableBuilder(
    column: $table.outletTimezone,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get counterId =>
      $composableBuilder(column: $table.counterId, builder: (column) => column);

  i0.GeneratedColumn<String> get counterName => $composableBuilder(
    column: $table.counterName,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get counterNumber => $composableBuilder(
    column: $table.counterNumber,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get lastOrderNumber => $composableBuilder(
    column: $table.lastOrderNumber,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get receiptBaseUrl => $composableBuilder(
    column: $table.receiptBaseUrl,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get businessDayId => $composableBuilder(
    column: $table.businessDayId,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get businessDate => $composableBuilder(
    column: $table.businessDate,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get businessDayStatus => $composableBuilder(
    column: $table.businessDayStatus,
    builder: (column) => column,
  );

  i0.GeneratedColumn<String> get staffEtag =>
      $composableBuilder(column: $table.staffEtag, builder: (column) => column);

  i0.GeneratedColumn<bool> get taxInvoices => $composableBuilder(
    column: $table.taxInvoices,
    builder: (column) => column,
  );

  i0.GeneratedColumn<bool> get members =>
      $composableBuilder(column: $table.members, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get pairedAt =>
      $composableBuilder(column: $table.pairedAt, builder: (column) => column);
}

class $$DevicesTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$DevicesTable,
          i1.PairedDevice,
          i1.$$DevicesTableFilterComposer,
          i1.$$DevicesTableOrderingComposer,
          i1.$$DevicesTableAnnotationComposer,
          $$DevicesTableCreateCompanionBuilder,
          $$DevicesTableUpdateCompanionBuilder,
          (
            i1.PairedDevice,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$DevicesTable,
              i1.PairedDevice
            >,
          ),
          i1.PairedDevice,
          i0.PrefetchHooks Function()
        > {
  $$DevicesTableTableManager(i0.GeneratedDatabase db, i1.$DevicesTable table)
    : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$DevicesTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$DevicesTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$DevicesTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<String> name = const i0.Value.absent(),
                i0.Value<int> tenantId = const i0.Value.absent(),
                i0.Value<int> lastSequence = const i0.Value.absent(),
                i0.Value<String> outletId = const i0.Value.absent(),
                i0.Value<String> outletName = const i0.Value.absent(),
                i0.Value<String> outletTimezone = const i0.Value.absent(),
                i0.Value<String> counterId = const i0.Value.absent(),
                i0.Value<String> counterName = const i0.Value.absent(),
                i0.Value<int> counterNumber = const i0.Value.absent(),
                i0.Value<int> lastOrderNumber = const i0.Value.absent(),
                i0.Value<String> receiptBaseUrl = const i0.Value.absent(),
                i0.Value<String?> businessDayId = const i0.Value.absent(),
                i0.Value<String?> businessDate = const i0.Value.absent(),
                i0.Value<String?> businessDayStatus = const i0.Value.absent(),
                i0.Value<String?> staffEtag = const i0.Value.absent(),
                i0.Value<bool> taxInvoices = const i0.Value.absent(),
                i0.Value<bool> members = const i0.Value.absent(),
                i0.Value<DateTime> pairedAt = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.DevicesCompanion(
                id: id,
                name: name,
                tenantId: tenantId,
                lastSequence: lastSequence,
                outletId: outletId,
                outletName: outletName,
                outletTimezone: outletTimezone,
                counterId: counterId,
                counterName: counterName,
                counterNumber: counterNumber,
                lastOrderNumber: lastOrderNumber,
                receiptBaseUrl: receiptBaseUrl,
                businessDayId: businessDayId,
                businessDate: businessDate,
                businessDayStatus: businessDayStatus,
                staffEtag: staffEtag,
                taxInvoices: taxInvoices,
                members: members,
                pairedAt: pairedAt,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required String name,
                required int tenantId,
                required int lastSequence,
                required String outletId,
                required String outletName,
                required String outletTimezone,
                required String counterId,
                required String counterName,
                required int counterNumber,
                required int lastOrderNumber,
                required String receiptBaseUrl,
                i0.Value<String?> businessDayId = const i0.Value.absent(),
                i0.Value<String?> businessDate = const i0.Value.absent(),
                i0.Value<String?> businessDayStatus = const i0.Value.absent(),
                i0.Value<String?> staffEtag = const i0.Value.absent(),
                i0.Value<bool> taxInvoices = const i0.Value.absent(),
                i0.Value<bool> members = const i0.Value.absent(),
                required DateTime pairedAt,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.DevicesCompanion.insert(
                id: id,
                name: name,
                tenantId: tenantId,
                lastSequence: lastSequence,
                outletId: outletId,
                outletName: outletName,
                outletTimezone: outletTimezone,
                counterId: counterId,
                counterName: counterName,
                counterNumber: counterNumber,
                lastOrderNumber: lastOrderNumber,
                receiptBaseUrl: receiptBaseUrl,
                businessDayId: businessDayId,
                businessDate: businessDate,
                businessDayStatus: businessDayStatus,
                staffEtag: staffEtag,
                taxInvoices: taxInvoices,
                members: members,
                pairedAt: pairedAt,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$DevicesTable, i1.PairedDevice>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$DevicesTable,
                    i1.PairedDevice
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$DevicesTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$DevicesTable,
      i1.PairedDevice,
      i1.$$DevicesTableFilterComposer,
      i1.$$DevicesTableOrderingComposer,
      i1.$$DevicesTableAnnotationComposer,
      $$DevicesTableCreateCompanionBuilder,
      $$DevicesTableUpdateCompanionBuilder,
      (
        i1.PairedDevice,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$DevicesTable,
          i1.PairedDevice
        >,
      ),
      i1.PairedDevice,
      i0.PrefetchHooks Function()
    >;
typedef $$StaffMembersTableCreateCompanionBuilder =
    i1.StaffMembersCompanion Function({
      required String id,
      required String code,
      required String name,
      required String shortName,
      required String role,
      required List<String> permissions,
      required String pinHash,
      required DateTime pinChangedAt,
      required int position,
      i0.Value<int> rowid,
    });
typedef $$StaffMembersTableUpdateCompanionBuilder =
    i1.StaffMembersCompanion Function({
      i0.Value<String> id,
      i0.Value<String> code,
      i0.Value<String> name,
      i0.Value<String> shortName,
      i0.Value<String> role,
      i0.Value<List<String>> permissions,
      i0.Value<String> pinHash,
      i0.Value<DateTime> pinChangedAt,
      i0.Value<int> position,
      i0.Value<int> rowid,
    });

class $$StaffMembersTableFilterComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StaffMembersTable> {
  $$StaffMembersTableFilterComposer({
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

  i0.ColumnFilters<String> get code => $composableBuilder(
    column: $table.code,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get name => $composableBuilder(
    column: $table.name,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get shortName => $composableBuilder(
    column: $table.shortName,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<String> get role => $composableBuilder(
    column: $table.role,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnWithTypeConverterFilters<List<String>, List<String>, String>
  get permissions => $composableBuilder(
    column: $table.permissions,
    builder: (column) => i0.ColumnWithTypeConverterFilters(column),
  );

  i0.ColumnFilters<String> get pinHash => $composableBuilder(
    column: $table.pinHash,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<DateTime> get pinChangedAt => $composableBuilder(
    column: $table.pinChangedAt,
    builder: (column) => i0.ColumnFilters(column),
  );

  i0.ColumnFilters<int> get position => $composableBuilder(
    column: $table.position,
    builder: (column) => i0.ColumnFilters(column),
  );
}

class $$StaffMembersTableOrderingComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StaffMembersTable> {
  $$StaffMembersTableOrderingComposer({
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

  i0.ColumnOrderings<String> get code => $composableBuilder(
    column: $table.code,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get name => $composableBuilder(
    column: $table.name,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get shortName => $composableBuilder(
    column: $table.shortName,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get role => $composableBuilder(
    column: $table.role,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get permissions => $composableBuilder(
    column: $table.permissions,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<String> get pinHash => $composableBuilder(
    column: $table.pinHash,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<DateTime> get pinChangedAt => $composableBuilder(
    column: $table.pinChangedAt,
    builder: (column) => i0.ColumnOrderings(column),
  );

  i0.ColumnOrderings<int> get position => $composableBuilder(
    column: $table.position,
    builder: (column) => i0.ColumnOrderings(column),
  );
}

class $$StaffMembersTableAnnotationComposer
    extends i0.Composer<i0.GeneratedDatabase, i1.$StaffMembersTable> {
  $$StaffMembersTableAnnotationComposer({
    required super.$db,
    required super.$table,
    super.joinBuilder,
    super.$addJoinBuilderToRootComposer,
    super.$removeJoinBuilderFromRootComposer,
  });
  i0.GeneratedColumn<String> get id =>
      $composableBuilder(column: $table.id, builder: (column) => column);

  i0.GeneratedColumn<String> get code =>
      $composableBuilder(column: $table.code, builder: (column) => column);

  i0.GeneratedColumn<String> get name =>
      $composableBuilder(column: $table.name, builder: (column) => column);

  i0.GeneratedColumn<String> get shortName =>
      $composableBuilder(column: $table.shortName, builder: (column) => column);

  i0.GeneratedColumn<String> get role =>
      $composableBuilder(column: $table.role, builder: (column) => column);

  i0.GeneratedColumnWithTypeConverter<List<String>, String> get permissions =>
      $composableBuilder(
        column: $table.permissions,
        builder: (column) => column,
      );

  i0.GeneratedColumn<String> get pinHash =>
      $composableBuilder(column: $table.pinHash, builder: (column) => column);

  i0.GeneratedColumn<DateTime> get pinChangedAt => $composableBuilder(
    column: $table.pinChangedAt,
    builder: (column) => column,
  );

  i0.GeneratedColumn<int> get position =>
      $composableBuilder(column: $table.position, builder: (column) => column);
}

class $$StaffMembersTableTableManager
    extends
        i0.RootTableManager<
          i0.GeneratedDatabase,
          i1.$StaffMembersTable,
          i1.StaffMember,
          i1.$$StaffMembersTableFilterComposer,
          i1.$$StaffMembersTableOrderingComposer,
          i1.$$StaffMembersTableAnnotationComposer,
          $$StaffMembersTableCreateCompanionBuilder,
          $$StaffMembersTableUpdateCompanionBuilder,
          (
            i1.StaffMember,
            i0.BaseReferences<
              i0.GeneratedDatabase,
              i1.$StaffMembersTable,
              i1.StaffMember
            >,
          ),
          i1.StaffMember,
          i0.PrefetchHooks Function()
        > {
  $$StaffMembersTableTableManager(
    i0.GeneratedDatabase db,
    i1.$StaffMembersTable table,
  ) : super(
        i0.TableManagerState(
          db: db,
          table: table,
          createFilteringComposer: () =>
              i1.$$StaffMembersTableFilterComposer($db: db, $table: table),
          createOrderingComposer: () =>
              i1.$$StaffMembersTableOrderingComposer($db: db, $table: table),
          createComputedFieldComposer: () =>
              i1.$$StaffMembersTableAnnotationComposer($db: db, $table: table),
          updateCompanionCallback:
              ({
                i0.Value<String> id = const i0.Value.absent(),
                i0.Value<String> code = const i0.Value.absent(),
                i0.Value<String> name = const i0.Value.absent(),
                i0.Value<String> shortName = const i0.Value.absent(),
                i0.Value<String> role = const i0.Value.absent(),
                i0.Value<List<String>> permissions = const i0.Value.absent(),
                i0.Value<String> pinHash = const i0.Value.absent(),
                i0.Value<DateTime> pinChangedAt = const i0.Value.absent(),
                i0.Value<int> position = const i0.Value.absent(),
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StaffMembersCompanion(
                id: id,
                code: code,
                name: name,
                shortName: shortName,
                role: role,
                permissions: permissions,
                pinHash: pinHash,
                pinChangedAt: pinChangedAt,
                position: position,
                rowid: rowid,
              ),
          createCompanionCallback:
              ({
                required String id,
                required String code,
                required String name,
                required String shortName,
                required String role,
                required List<String> permissions,
                required String pinHash,
                required DateTime pinChangedAt,
                required int position,
                i0.Value<int> rowid = const i0.Value.absent(),
              }) => i1.StaffMembersCompanion.insert(
                id: id,
                code: code,
                name: name,
                shortName: shortName,
                role: role,
                permissions: permissions,
                pinHash: pinHash,
                pinChangedAt: pinChangedAt,
                position: position,
                rowid: rowid,
              ),
          withReferenceMapper: (p0) => p0
              .map(
                (e) => (
                  e.readTable<i1.$StaffMembersTable, i1.StaffMember>(table),
                  i0.BaseReferences<
                    i0.GeneratedDatabase,
                    i1.$StaffMembersTable,
                    i1.StaffMember
                  >(db, table, e),
                ),
              )
              .toList(),
          prefetchHooksCallback: null,
        ),
      );
}

typedef $$StaffMembersTableProcessedTableManager =
    i0.ProcessedTableManager<
      i0.GeneratedDatabase,
      i1.$StaffMembersTable,
      i1.StaffMember,
      i1.$$StaffMembersTableFilterComposer,
      i1.$$StaffMembersTableOrderingComposer,
      i1.$$StaffMembersTableAnnotationComposer,
      $$StaffMembersTableCreateCompanionBuilder,
      $$StaffMembersTableUpdateCompanionBuilder,
      (
        i1.StaffMember,
        i0.BaseReferences<
          i0.GeneratedDatabase,
          i1.$StaffMembersTable,
          i1.StaffMember
        >,
      ),
      i1.StaffMember,
      i0.PrefetchHooks Function()
    >;

class $DevicesTable extends i2.Devices
    with i0.TableInfo<$DevicesTable, i1.PairedDevice> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $DevicesTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _nameMeta = const i0.VerificationMeta(
    'name',
  );
  @override
  late final i0.GeneratedColumn<String> name = i0.GeneratedColumn<String>(
    'name',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _tenantIdMeta = const i0.VerificationMeta(
    'tenantId',
  );
  @override
  late final i0.GeneratedColumn<int> tenantId = i0.GeneratedColumn<int>(
    'tenant_id',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _lastSequenceMeta =
      const i0.VerificationMeta('lastSequence');
  @override
  late final i0.GeneratedColumn<int> lastSequence = i0.GeneratedColumn<int>(
    'last_sequence',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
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
  static const i0.VerificationMeta _outletNameMeta = const i0.VerificationMeta(
    'outletName',
  );
  @override
  late final i0.GeneratedColumn<String> outletName = i0.GeneratedColumn<String>(
    'outlet_name',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _outletTimezoneMeta =
      const i0.VerificationMeta('outletTimezone');
  @override
  late final i0.GeneratedColumn<String> outletTimezone =
      i0.GeneratedColumn<String>(
        'outlet_timezone',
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
  static const i0.VerificationMeta _counterNameMeta = const i0.VerificationMeta(
    'counterName',
  );
  @override
  late final i0.GeneratedColumn<String> counterName =
      i0.GeneratedColumn<String>(
        'counter_name',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _counterNumberMeta =
      const i0.VerificationMeta('counterNumber');
  @override
  late final i0.GeneratedColumn<int> counterNumber = i0.GeneratedColumn<int>(
    'counter_number',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _lastOrderNumberMeta =
      const i0.VerificationMeta('lastOrderNumber');
  @override
  late final i0.GeneratedColumn<int> lastOrderNumber = i0.GeneratedColumn<int>(
    'last_order_number',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _receiptBaseUrlMeta =
      const i0.VerificationMeta('receiptBaseUrl');
  @override
  late final i0.GeneratedColumn<String> receiptBaseUrl =
      i0.GeneratedColumn<String>(
        'receipt_base_url',
        aliasedName,
        false,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _businessDayIdMeta =
      const i0.VerificationMeta('businessDayId');
  @override
  late final i0.GeneratedColumn<String> businessDayId =
      i0.GeneratedColumn<String>(
        'business_day_id',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _businessDateMeta =
      const i0.VerificationMeta('businessDate');
  @override
  late final i0.GeneratedColumn<String> businessDate =
      i0.GeneratedColumn<String>(
        'business_date',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _businessDayStatusMeta =
      const i0.VerificationMeta('businessDayStatus');
  @override
  late final i0.GeneratedColumn<String> businessDayStatus =
      i0.GeneratedColumn<String>(
        'business_day_status',
        aliasedName,
        true,
        type: i0.DriftSqlType.string,
        requiredDuringInsert: false,
      );
  static const i0.VerificationMeta _staffEtagMeta = const i0.VerificationMeta(
    'staffEtag',
  );
  @override
  late final i0.GeneratedColumn<String> staffEtag = i0.GeneratedColumn<String>(
    'staff_etag',
    aliasedName,
    true,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: false,
  );
  static const i0.VerificationMeta _taxInvoicesMeta = const i0.VerificationMeta(
    'taxInvoices',
  );
  @override
  late final i0.GeneratedColumn<bool> taxInvoices = i0.GeneratedColumn<bool>(
    'tax_invoices',
    aliasedName,
    false,
    type: i0.DriftSqlType.bool,
    requiredDuringInsert: false,
    defaultConstraints: i0.GeneratedColumn.constraintIsAlways(
      'CHECK ("tax_invoices" IN (0, 1))',
    ),
    defaultValue: const i3.Constant(false),
  );
  static const i0.VerificationMeta _membersMeta = const i0.VerificationMeta(
    'members',
  );
  @override
  late final i0.GeneratedColumn<bool> members = i0.GeneratedColumn<bool>(
    'members',
    aliasedName,
    false,
    type: i0.DriftSqlType.bool,
    requiredDuringInsert: false,
    defaultConstraints: i0.GeneratedColumn.constraintIsAlways(
      'CHECK ("members" IN (0, 1))',
    ),
    defaultValue: const i3.Constant(false),
  );
  static const i0.VerificationMeta _pairedAtMeta = const i0.VerificationMeta(
    'pairedAt',
  );
  @override
  late final i0.GeneratedColumn<DateTime> pairedAt =
      i0.GeneratedColumn<DateTime>(
        'paired_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    name,
    tenantId,
    lastSequence,
    outletId,
    outletName,
    outletTimezone,
    counterId,
    counterName,
    counterNumber,
    lastOrderNumber,
    receiptBaseUrl,
    businessDayId,
    businessDate,
    businessDayStatus,
    staffEtag,
    taxInvoices,
    members,
    pairedAt,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'devices';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.PairedDevice> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('name')) {
      context.handle(
        _nameMeta,
        name.isAcceptableOrUnknown(data['name']!, _nameMeta),
      );
    } else if (isInserting) {
      context.missing(_nameMeta);
    }
    if (data.containsKey('tenant_id')) {
      context.handle(
        _tenantIdMeta,
        tenantId.isAcceptableOrUnknown(data['tenant_id']!, _tenantIdMeta),
      );
    } else if (isInserting) {
      context.missing(_tenantIdMeta);
    }
    if (data.containsKey('last_sequence')) {
      context.handle(
        _lastSequenceMeta,
        lastSequence.isAcceptableOrUnknown(
          data['last_sequence']!,
          _lastSequenceMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_lastSequenceMeta);
    }
    if (data.containsKey('outlet_id')) {
      context.handle(
        _outletIdMeta,
        outletId.isAcceptableOrUnknown(data['outlet_id']!, _outletIdMeta),
      );
    } else if (isInserting) {
      context.missing(_outletIdMeta);
    }
    if (data.containsKey('outlet_name')) {
      context.handle(
        _outletNameMeta,
        outletName.isAcceptableOrUnknown(data['outlet_name']!, _outletNameMeta),
      );
    } else if (isInserting) {
      context.missing(_outletNameMeta);
    }
    if (data.containsKey('outlet_timezone')) {
      context.handle(
        _outletTimezoneMeta,
        outletTimezone.isAcceptableOrUnknown(
          data['outlet_timezone']!,
          _outletTimezoneMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_outletTimezoneMeta);
    }
    if (data.containsKey('counter_id')) {
      context.handle(
        _counterIdMeta,
        counterId.isAcceptableOrUnknown(data['counter_id']!, _counterIdMeta),
      );
    } else if (isInserting) {
      context.missing(_counterIdMeta);
    }
    if (data.containsKey('counter_name')) {
      context.handle(
        _counterNameMeta,
        counterName.isAcceptableOrUnknown(
          data['counter_name']!,
          _counterNameMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_counterNameMeta);
    }
    if (data.containsKey('counter_number')) {
      context.handle(
        _counterNumberMeta,
        counterNumber.isAcceptableOrUnknown(
          data['counter_number']!,
          _counterNumberMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_counterNumberMeta);
    }
    if (data.containsKey('last_order_number')) {
      context.handle(
        _lastOrderNumberMeta,
        lastOrderNumber.isAcceptableOrUnknown(
          data['last_order_number']!,
          _lastOrderNumberMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_lastOrderNumberMeta);
    }
    if (data.containsKey('receipt_base_url')) {
      context.handle(
        _receiptBaseUrlMeta,
        receiptBaseUrl.isAcceptableOrUnknown(
          data['receipt_base_url']!,
          _receiptBaseUrlMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_receiptBaseUrlMeta);
    }
    if (data.containsKey('business_day_id')) {
      context.handle(
        _businessDayIdMeta,
        businessDayId.isAcceptableOrUnknown(
          data['business_day_id']!,
          _businessDayIdMeta,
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
    }
    if (data.containsKey('business_day_status')) {
      context.handle(
        _businessDayStatusMeta,
        businessDayStatus.isAcceptableOrUnknown(
          data['business_day_status']!,
          _businessDayStatusMeta,
        ),
      );
    }
    if (data.containsKey('staff_etag')) {
      context.handle(
        _staffEtagMeta,
        staffEtag.isAcceptableOrUnknown(data['staff_etag']!, _staffEtagMeta),
      );
    }
    if (data.containsKey('tax_invoices')) {
      context.handle(
        _taxInvoicesMeta,
        taxInvoices.isAcceptableOrUnknown(
          data['tax_invoices']!,
          _taxInvoicesMeta,
        ),
      );
    }
    if (data.containsKey('members')) {
      context.handle(
        _membersMeta,
        members.isAcceptableOrUnknown(data['members']!, _membersMeta),
      );
    }
    if (data.containsKey('paired_at')) {
      context.handle(
        _pairedAtMeta,
        pairedAt.isAcceptableOrUnknown(data['paired_at']!, _pairedAtMeta),
      );
    } else if (isInserting) {
      context.missing(_pairedAtMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.PairedDevice map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.PairedDevice(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      name: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}name'],
      )!,
      tenantId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}tenant_id'],
      )!,
      lastSequence: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}last_sequence'],
      )!,
      outletId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}outlet_id'],
      )!,
      outletName: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}outlet_name'],
      )!,
      outletTimezone: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}outlet_timezone'],
      )!,
      counterId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_id'],
      )!,
      counterName: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}counter_name'],
      )!,
      counterNumber: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}counter_number'],
      )!,
      lastOrderNumber: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}last_order_number'],
      )!,
      receiptBaseUrl: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}receipt_base_url'],
      )!,
      businessDayId: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_day_id'],
      ),
      businessDate: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_date'],
      ),
      businessDayStatus: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}business_day_status'],
      ),
      staffEtag: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}staff_etag'],
      ),
      taxInvoices: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.bool,
        data['${effectivePrefix}tax_invoices'],
      )!,
      members: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.bool,
        data['${effectivePrefix}members'],
      )!,
      pairedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}paired_at'],
      )!,
    );
  }

  @override
  $DevicesTable createAlias(String alias) {
    return $DevicesTable(attachedDatabase, alias);
  }
}

class PairedDevice extends i0.DataClass
    implements i0.Insertable<i1.PairedDevice> {
  final String id;
  final String name;
  final int tenantId;

  /// The sequence of the last command the server took from this device.
  final int lastSequence;
  final String outletId;
  final String outletName;

  /// An IANA zone: the outlet's business day runs in it.
  final String outletTimezone;
  final String counterId;
  final String counterName;
  final int counterNumber;

  /// The highest order number the server has for the counter.
  final int lastOrderNumber;
  final String receiptBaseUrl;

  /// The outlet's business day as the server last said (its latest open
  /// one, else its latest): null before the outlet's first.
  final String? businessDayId;

  /// The date sales are filed under, `yyyy-MM-dd`.
  final String? businessDate;

  /// `open` or `closed`, as sent.
  final String? businessDayStatus;

  /// The `ETag` of the staff list held in [StaffMembers], for
  /// `If-None-Match`.
  final String? staffEtag;

  /// Whether the outlet issues full tax invoices (B14a: it has a supplier
  /// with e-invoicing on), as `GET /device`'s `tax_invoices` last said: only
  /// then does the device send `TaxInvoiceRequested`.
  final bool taxInvoices;

  /// Whether the Tenant has the CDP, so orders can take a member (B11), as
  /// `GET /device`'s `members` last said.
  final bool members;
  final DateTime pairedAt;
  const PairedDevice({
    required this.id,
    required this.name,
    required this.tenantId,
    required this.lastSequence,
    required this.outletId,
    required this.outletName,
    required this.outletTimezone,
    required this.counterId,
    required this.counterName,
    required this.counterNumber,
    required this.lastOrderNumber,
    required this.receiptBaseUrl,
    this.businessDayId,
    this.businessDate,
    this.businessDayStatus,
    this.staffEtag,
    required this.taxInvoices,
    required this.members,
    required this.pairedAt,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['name'] = i0.Variable<String>(name);
    map['tenant_id'] = i0.Variable<int>(tenantId);
    map['last_sequence'] = i0.Variable<int>(lastSequence);
    map['outlet_id'] = i0.Variable<String>(outletId);
    map['outlet_name'] = i0.Variable<String>(outletName);
    map['outlet_timezone'] = i0.Variable<String>(outletTimezone);
    map['counter_id'] = i0.Variable<String>(counterId);
    map['counter_name'] = i0.Variable<String>(counterName);
    map['counter_number'] = i0.Variable<int>(counterNumber);
    map['last_order_number'] = i0.Variable<int>(lastOrderNumber);
    map['receipt_base_url'] = i0.Variable<String>(receiptBaseUrl);
    if (!nullToAbsent || businessDayId != null) {
      map['business_day_id'] = i0.Variable<String>(businessDayId);
    }
    if (!nullToAbsent || businessDate != null) {
      map['business_date'] = i0.Variable<String>(businessDate);
    }
    if (!nullToAbsent || businessDayStatus != null) {
      map['business_day_status'] = i0.Variable<String>(businessDayStatus);
    }
    if (!nullToAbsent || staffEtag != null) {
      map['staff_etag'] = i0.Variable<String>(staffEtag);
    }
    map['tax_invoices'] = i0.Variable<bool>(taxInvoices);
    map['members'] = i0.Variable<bool>(members);
    map['paired_at'] = i0.Variable<DateTime>(pairedAt);
    return map;
  }

  i1.DevicesCompanion toCompanion(bool nullToAbsent) {
    return i1.DevicesCompanion(
      id: i0.Value(id),
      name: i0.Value(name),
      tenantId: i0.Value(tenantId),
      lastSequence: i0.Value(lastSequence),
      outletId: i0.Value(outletId),
      outletName: i0.Value(outletName),
      outletTimezone: i0.Value(outletTimezone),
      counterId: i0.Value(counterId),
      counterName: i0.Value(counterName),
      counterNumber: i0.Value(counterNumber),
      lastOrderNumber: i0.Value(lastOrderNumber),
      receiptBaseUrl: i0.Value(receiptBaseUrl),
      businessDayId: businessDayId == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(businessDayId),
      businessDate: businessDate == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(businessDate),
      businessDayStatus: businessDayStatus == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(businessDayStatus),
      staffEtag: staffEtag == null && nullToAbsent
          ? const i0.Value.absent()
          : i0.Value(staffEtag),
      taxInvoices: i0.Value(taxInvoices),
      members: i0.Value(members),
      pairedAt: i0.Value(pairedAt),
    );
  }

  factory PairedDevice.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return PairedDevice(
      id: serializer.fromJson<String>(json['id']),
      name: serializer.fromJson<String>(json['name']),
      tenantId: serializer.fromJson<int>(json['tenantId']),
      lastSequence: serializer.fromJson<int>(json['lastSequence']),
      outletId: serializer.fromJson<String>(json['outletId']),
      outletName: serializer.fromJson<String>(json['outletName']),
      outletTimezone: serializer.fromJson<String>(json['outletTimezone']),
      counterId: serializer.fromJson<String>(json['counterId']),
      counterName: serializer.fromJson<String>(json['counterName']),
      counterNumber: serializer.fromJson<int>(json['counterNumber']),
      lastOrderNumber: serializer.fromJson<int>(json['lastOrderNumber']),
      receiptBaseUrl: serializer.fromJson<String>(json['receiptBaseUrl']),
      businessDayId: serializer.fromJson<String?>(json['businessDayId']),
      businessDate: serializer.fromJson<String?>(json['businessDate']),
      businessDayStatus: serializer.fromJson<String?>(
        json['businessDayStatus'],
      ),
      staffEtag: serializer.fromJson<String?>(json['staffEtag']),
      taxInvoices: serializer.fromJson<bool>(json['taxInvoices']),
      members: serializer.fromJson<bool>(json['members']),
      pairedAt: serializer.fromJson<DateTime>(json['pairedAt']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'name': serializer.toJson<String>(name),
      'tenantId': serializer.toJson<int>(tenantId),
      'lastSequence': serializer.toJson<int>(lastSequence),
      'outletId': serializer.toJson<String>(outletId),
      'outletName': serializer.toJson<String>(outletName),
      'outletTimezone': serializer.toJson<String>(outletTimezone),
      'counterId': serializer.toJson<String>(counterId),
      'counterName': serializer.toJson<String>(counterName),
      'counterNumber': serializer.toJson<int>(counterNumber),
      'lastOrderNumber': serializer.toJson<int>(lastOrderNumber),
      'receiptBaseUrl': serializer.toJson<String>(receiptBaseUrl),
      'businessDayId': serializer.toJson<String?>(businessDayId),
      'businessDate': serializer.toJson<String?>(businessDate),
      'businessDayStatus': serializer.toJson<String?>(businessDayStatus),
      'staffEtag': serializer.toJson<String?>(staffEtag),
      'taxInvoices': serializer.toJson<bool>(taxInvoices),
      'members': serializer.toJson<bool>(members),
      'pairedAt': serializer.toJson<DateTime>(pairedAt),
    };
  }

  i1.PairedDevice copyWith({
    String? id,
    String? name,
    int? tenantId,
    int? lastSequence,
    String? outletId,
    String? outletName,
    String? outletTimezone,
    String? counterId,
    String? counterName,
    int? counterNumber,
    int? lastOrderNumber,
    String? receiptBaseUrl,
    i0.Value<String?> businessDayId = const i0.Value.absent(),
    i0.Value<String?> businessDate = const i0.Value.absent(),
    i0.Value<String?> businessDayStatus = const i0.Value.absent(),
    i0.Value<String?> staffEtag = const i0.Value.absent(),
    bool? taxInvoices,
    bool? members,
    DateTime? pairedAt,
  }) => i1.PairedDevice(
    id: id ?? this.id,
    name: name ?? this.name,
    tenantId: tenantId ?? this.tenantId,
    lastSequence: lastSequence ?? this.lastSequence,
    outletId: outletId ?? this.outletId,
    outletName: outletName ?? this.outletName,
    outletTimezone: outletTimezone ?? this.outletTimezone,
    counterId: counterId ?? this.counterId,
    counterName: counterName ?? this.counterName,
    counterNumber: counterNumber ?? this.counterNumber,
    lastOrderNumber: lastOrderNumber ?? this.lastOrderNumber,
    receiptBaseUrl: receiptBaseUrl ?? this.receiptBaseUrl,
    businessDayId: businessDayId.present
        ? businessDayId.value
        : this.businessDayId,
    businessDate: businessDate.present ? businessDate.value : this.businessDate,
    businessDayStatus: businessDayStatus.present
        ? businessDayStatus.value
        : this.businessDayStatus,
    staffEtag: staffEtag.present ? staffEtag.value : this.staffEtag,
    taxInvoices: taxInvoices ?? this.taxInvoices,
    members: members ?? this.members,
    pairedAt: pairedAt ?? this.pairedAt,
  );
  PairedDevice copyWithCompanion(i1.DevicesCompanion data) {
    return PairedDevice(
      id: data.id.present ? data.id.value : this.id,
      name: data.name.present ? data.name.value : this.name,
      tenantId: data.tenantId.present ? data.tenantId.value : this.tenantId,
      lastSequence: data.lastSequence.present
          ? data.lastSequence.value
          : this.lastSequence,
      outletId: data.outletId.present ? data.outletId.value : this.outletId,
      outletName: data.outletName.present
          ? data.outletName.value
          : this.outletName,
      outletTimezone: data.outletTimezone.present
          ? data.outletTimezone.value
          : this.outletTimezone,
      counterId: data.counterId.present ? data.counterId.value : this.counterId,
      counterName: data.counterName.present
          ? data.counterName.value
          : this.counterName,
      counterNumber: data.counterNumber.present
          ? data.counterNumber.value
          : this.counterNumber,
      lastOrderNumber: data.lastOrderNumber.present
          ? data.lastOrderNumber.value
          : this.lastOrderNumber,
      receiptBaseUrl: data.receiptBaseUrl.present
          ? data.receiptBaseUrl.value
          : this.receiptBaseUrl,
      businessDayId: data.businessDayId.present
          ? data.businessDayId.value
          : this.businessDayId,
      businessDate: data.businessDate.present
          ? data.businessDate.value
          : this.businessDate,
      businessDayStatus: data.businessDayStatus.present
          ? data.businessDayStatus.value
          : this.businessDayStatus,
      staffEtag: data.staffEtag.present ? data.staffEtag.value : this.staffEtag,
      taxInvoices: data.taxInvoices.present
          ? data.taxInvoices.value
          : this.taxInvoices,
      members: data.members.present ? data.members.value : this.members,
      pairedAt: data.pairedAt.present ? data.pairedAt.value : this.pairedAt,
    );
  }

  @override
  String toString() {
    return (StringBuffer('PairedDevice(')
          ..write('id: $id, ')
          ..write('name: $name, ')
          ..write('tenantId: $tenantId, ')
          ..write('lastSequence: $lastSequence, ')
          ..write('outletId: $outletId, ')
          ..write('outletName: $outletName, ')
          ..write('outletTimezone: $outletTimezone, ')
          ..write('counterId: $counterId, ')
          ..write('counterName: $counterName, ')
          ..write('counterNumber: $counterNumber, ')
          ..write('lastOrderNumber: $lastOrderNumber, ')
          ..write('receiptBaseUrl: $receiptBaseUrl, ')
          ..write('businessDayId: $businessDayId, ')
          ..write('businessDate: $businessDate, ')
          ..write('businessDayStatus: $businessDayStatus, ')
          ..write('staffEtag: $staffEtag, ')
          ..write('taxInvoices: $taxInvoices, ')
          ..write('members: $members, ')
          ..write('pairedAt: $pairedAt')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    name,
    tenantId,
    lastSequence,
    outletId,
    outletName,
    outletTimezone,
    counterId,
    counterName,
    counterNumber,
    lastOrderNumber,
    receiptBaseUrl,
    businessDayId,
    businessDate,
    businessDayStatus,
    staffEtag,
    taxInvoices,
    members,
    pairedAt,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.PairedDevice &&
          other.id == this.id &&
          other.name == this.name &&
          other.tenantId == this.tenantId &&
          other.lastSequence == this.lastSequence &&
          other.outletId == this.outletId &&
          other.outletName == this.outletName &&
          other.outletTimezone == this.outletTimezone &&
          other.counterId == this.counterId &&
          other.counterName == this.counterName &&
          other.counterNumber == this.counterNumber &&
          other.lastOrderNumber == this.lastOrderNumber &&
          other.receiptBaseUrl == this.receiptBaseUrl &&
          other.businessDayId == this.businessDayId &&
          other.businessDate == this.businessDate &&
          other.businessDayStatus == this.businessDayStatus &&
          other.staffEtag == this.staffEtag &&
          other.taxInvoices == this.taxInvoices &&
          other.members == this.members &&
          other.pairedAt == this.pairedAt);
}

class DevicesCompanion extends i0.UpdateCompanion<i1.PairedDevice> {
  final i0.Value<String> id;
  final i0.Value<String> name;
  final i0.Value<int> tenantId;
  final i0.Value<int> lastSequence;
  final i0.Value<String> outletId;
  final i0.Value<String> outletName;
  final i0.Value<String> outletTimezone;
  final i0.Value<String> counterId;
  final i0.Value<String> counterName;
  final i0.Value<int> counterNumber;
  final i0.Value<int> lastOrderNumber;
  final i0.Value<String> receiptBaseUrl;
  final i0.Value<String?> businessDayId;
  final i0.Value<String?> businessDate;
  final i0.Value<String?> businessDayStatus;
  final i0.Value<String?> staffEtag;
  final i0.Value<bool> taxInvoices;
  final i0.Value<bool> members;
  final i0.Value<DateTime> pairedAt;
  final i0.Value<int> rowid;
  const DevicesCompanion({
    this.id = const i0.Value.absent(),
    this.name = const i0.Value.absent(),
    this.tenantId = const i0.Value.absent(),
    this.lastSequence = const i0.Value.absent(),
    this.outletId = const i0.Value.absent(),
    this.outletName = const i0.Value.absent(),
    this.outletTimezone = const i0.Value.absent(),
    this.counterId = const i0.Value.absent(),
    this.counterName = const i0.Value.absent(),
    this.counterNumber = const i0.Value.absent(),
    this.lastOrderNumber = const i0.Value.absent(),
    this.receiptBaseUrl = const i0.Value.absent(),
    this.businessDayId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.businessDayStatus = const i0.Value.absent(),
    this.staffEtag = const i0.Value.absent(),
    this.taxInvoices = const i0.Value.absent(),
    this.members = const i0.Value.absent(),
    this.pairedAt = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  DevicesCompanion.insert({
    required String id,
    required String name,
    required int tenantId,
    required int lastSequence,
    required String outletId,
    required String outletName,
    required String outletTimezone,
    required String counterId,
    required String counterName,
    required int counterNumber,
    required int lastOrderNumber,
    required String receiptBaseUrl,
    this.businessDayId = const i0.Value.absent(),
    this.businessDate = const i0.Value.absent(),
    this.businessDayStatus = const i0.Value.absent(),
    this.staffEtag = const i0.Value.absent(),
    this.taxInvoices = const i0.Value.absent(),
    this.members = const i0.Value.absent(),
    required DateTime pairedAt,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       name = i0.Value(name),
       tenantId = i0.Value(tenantId),
       lastSequence = i0.Value(lastSequence),
       outletId = i0.Value(outletId),
       outletName = i0.Value(outletName),
       outletTimezone = i0.Value(outletTimezone),
       counterId = i0.Value(counterId),
       counterName = i0.Value(counterName),
       counterNumber = i0.Value(counterNumber),
       lastOrderNumber = i0.Value(lastOrderNumber),
       receiptBaseUrl = i0.Value(receiptBaseUrl),
       pairedAt = i0.Value(pairedAt);
  static i0.Insertable<i1.PairedDevice> custom({
    i0.Expression<String>? id,
    i0.Expression<String>? name,
    i0.Expression<int>? tenantId,
    i0.Expression<int>? lastSequence,
    i0.Expression<String>? outletId,
    i0.Expression<String>? outletName,
    i0.Expression<String>? outletTimezone,
    i0.Expression<String>? counterId,
    i0.Expression<String>? counterName,
    i0.Expression<int>? counterNumber,
    i0.Expression<int>? lastOrderNumber,
    i0.Expression<String>? receiptBaseUrl,
    i0.Expression<String>? businessDayId,
    i0.Expression<String>? businessDate,
    i0.Expression<String>? businessDayStatus,
    i0.Expression<String>? staffEtag,
    i0.Expression<bool>? taxInvoices,
    i0.Expression<bool>? members,
    i0.Expression<DateTime>? pairedAt,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (name != null) 'name': name,
      if (tenantId != null) 'tenant_id': tenantId,
      if (lastSequence != null) 'last_sequence': lastSequence,
      if (outletId != null) 'outlet_id': outletId,
      if (outletName != null) 'outlet_name': outletName,
      if (outletTimezone != null) 'outlet_timezone': outletTimezone,
      if (counterId != null) 'counter_id': counterId,
      if (counterName != null) 'counter_name': counterName,
      if (counterNumber != null) 'counter_number': counterNumber,
      if (lastOrderNumber != null) 'last_order_number': lastOrderNumber,
      if (receiptBaseUrl != null) 'receipt_base_url': receiptBaseUrl,
      if (businessDayId != null) 'business_day_id': businessDayId,
      if (businessDate != null) 'business_date': businessDate,
      if (businessDayStatus != null) 'business_day_status': businessDayStatus,
      if (staffEtag != null) 'staff_etag': staffEtag,
      if (taxInvoices != null) 'tax_invoices': taxInvoices,
      if (members != null) 'members': members,
      if (pairedAt != null) 'paired_at': pairedAt,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.DevicesCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<String>? name,
    i0.Value<int>? tenantId,
    i0.Value<int>? lastSequence,
    i0.Value<String>? outletId,
    i0.Value<String>? outletName,
    i0.Value<String>? outletTimezone,
    i0.Value<String>? counterId,
    i0.Value<String>? counterName,
    i0.Value<int>? counterNumber,
    i0.Value<int>? lastOrderNumber,
    i0.Value<String>? receiptBaseUrl,
    i0.Value<String?>? businessDayId,
    i0.Value<String?>? businessDate,
    i0.Value<String?>? businessDayStatus,
    i0.Value<String?>? staffEtag,
    i0.Value<bool>? taxInvoices,
    i0.Value<bool>? members,
    i0.Value<DateTime>? pairedAt,
    i0.Value<int>? rowid,
  }) {
    return i1.DevicesCompanion(
      id: id ?? this.id,
      name: name ?? this.name,
      tenantId: tenantId ?? this.tenantId,
      lastSequence: lastSequence ?? this.lastSequence,
      outletId: outletId ?? this.outletId,
      outletName: outletName ?? this.outletName,
      outletTimezone: outletTimezone ?? this.outletTimezone,
      counterId: counterId ?? this.counterId,
      counterName: counterName ?? this.counterName,
      counterNumber: counterNumber ?? this.counterNumber,
      lastOrderNumber: lastOrderNumber ?? this.lastOrderNumber,
      receiptBaseUrl: receiptBaseUrl ?? this.receiptBaseUrl,
      businessDayId: businessDayId ?? this.businessDayId,
      businessDate: businessDate ?? this.businessDate,
      businessDayStatus: businessDayStatus ?? this.businessDayStatus,
      staffEtag: staffEtag ?? this.staffEtag,
      taxInvoices: taxInvoices ?? this.taxInvoices,
      members: members ?? this.members,
      pairedAt: pairedAt ?? this.pairedAt,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (name.present) {
      map['name'] = i0.Variable<String>(name.value);
    }
    if (tenantId.present) {
      map['tenant_id'] = i0.Variable<int>(tenantId.value);
    }
    if (lastSequence.present) {
      map['last_sequence'] = i0.Variable<int>(lastSequence.value);
    }
    if (outletId.present) {
      map['outlet_id'] = i0.Variable<String>(outletId.value);
    }
    if (outletName.present) {
      map['outlet_name'] = i0.Variable<String>(outletName.value);
    }
    if (outletTimezone.present) {
      map['outlet_timezone'] = i0.Variable<String>(outletTimezone.value);
    }
    if (counterId.present) {
      map['counter_id'] = i0.Variable<String>(counterId.value);
    }
    if (counterName.present) {
      map['counter_name'] = i0.Variable<String>(counterName.value);
    }
    if (counterNumber.present) {
      map['counter_number'] = i0.Variable<int>(counterNumber.value);
    }
    if (lastOrderNumber.present) {
      map['last_order_number'] = i0.Variable<int>(lastOrderNumber.value);
    }
    if (receiptBaseUrl.present) {
      map['receipt_base_url'] = i0.Variable<String>(receiptBaseUrl.value);
    }
    if (businessDayId.present) {
      map['business_day_id'] = i0.Variable<String>(businessDayId.value);
    }
    if (businessDate.present) {
      map['business_date'] = i0.Variable<String>(businessDate.value);
    }
    if (businessDayStatus.present) {
      map['business_day_status'] = i0.Variable<String>(businessDayStatus.value);
    }
    if (staffEtag.present) {
      map['staff_etag'] = i0.Variable<String>(staffEtag.value);
    }
    if (taxInvoices.present) {
      map['tax_invoices'] = i0.Variable<bool>(taxInvoices.value);
    }
    if (members.present) {
      map['members'] = i0.Variable<bool>(members.value);
    }
    if (pairedAt.present) {
      map['paired_at'] = i0.Variable<DateTime>(pairedAt.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('DevicesCompanion(')
          ..write('id: $id, ')
          ..write('name: $name, ')
          ..write('tenantId: $tenantId, ')
          ..write('lastSequence: $lastSequence, ')
          ..write('outletId: $outletId, ')
          ..write('outletName: $outletName, ')
          ..write('outletTimezone: $outletTimezone, ')
          ..write('counterId: $counterId, ')
          ..write('counterName: $counterName, ')
          ..write('counterNumber: $counterNumber, ')
          ..write('lastOrderNumber: $lastOrderNumber, ')
          ..write('receiptBaseUrl: $receiptBaseUrl, ')
          ..write('businessDayId: $businessDayId, ')
          ..write('businessDate: $businessDate, ')
          ..write('businessDayStatus: $businessDayStatus, ')
          ..write('staffEtag: $staffEtag, ')
          ..write('taxInvoices: $taxInvoices, ')
          ..write('members: $members, ')
          ..write('pairedAt: $pairedAt, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}

class $StaffMembersTable extends i2.StaffMembers
    with i0.TableInfo<$StaffMembersTable, i1.StaffMember> {
  @override
  final i0.GeneratedDatabase attachedDatabase;
  final String? _alias;
  $StaffMembersTable(this.attachedDatabase, [this._alias]);
  static const i0.VerificationMeta _idMeta = const i0.VerificationMeta('id');
  @override
  late final i0.GeneratedColumn<String> id = i0.GeneratedColumn<String>(
    'id',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _codeMeta = const i0.VerificationMeta(
    'code',
  );
  @override
  late final i0.GeneratedColumn<String> code = i0.GeneratedColumn<String>(
    'code',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _nameMeta = const i0.VerificationMeta(
    'name',
  );
  @override
  late final i0.GeneratedColumn<String> name = i0.GeneratedColumn<String>(
    'name',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _shortNameMeta = const i0.VerificationMeta(
    'shortName',
  );
  @override
  late final i0.GeneratedColumn<String> shortName = i0.GeneratedColumn<String>(
    'short_name',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _roleMeta = const i0.VerificationMeta(
    'role',
  );
  @override
  late final i0.GeneratedColumn<String> role = i0.GeneratedColumn<String>(
    'role',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  @override
  late final i0.GeneratedColumnWithTypeConverter<List<String>, String>
  permissions = i0.GeneratedColumn<String>(
    'permissions',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  ).withConverter<List<String>>(i1.$StaffMembersTable.$converterpermissions);
  static const i0.VerificationMeta _pinHashMeta = const i0.VerificationMeta(
    'pinHash',
  );
  @override
  late final i0.GeneratedColumn<String> pinHash = i0.GeneratedColumn<String>(
    'pin_hash',
    aliasedName,
    false,
    type: i0.DriftSqlType.string,
    requiredDuringInsert: true,
  );
  static const i0.VerificationMeta _pinChangedAtMeta =
      const i0.VerificationMeta('pinChangedAt');
  @override
  late final i0.GeneratedColumn<DateTime> pinChangedAt =
      i0.GeneratedColumn<DateTime>(
        'pin_changed_at',
        aliasedName,
        false,
        type: i0.DriftSqlType.dateTime,
        requiredDuringInsert: true,
      );
  static const i0.VerificationMeta _positionMeta = const i0.VerificationMeta(
    'position',
  );
  @override
  late final i0.GeneratedColumn<int> position = i0.GeneratedColumn<int>(
    'position',
    aliasedName,
    false,
    type: i0.DriftSqlType.int,
    requiredDuringInsert: true,
  );
  @override
  List<i0.GeneratedColumn> get $columns => [
    id,
    code,
    name,
    shortName,
    role,
    permissions,
    pinHash,
    pinChangedAt,
    position,
  ];
  @override
  String get aliasedName => _alias ?? actualTableName;
  @override
  String get actualTableName => $name;
  static const String $name = 'staff';
  @override
  i0.VerificationContext validateIntegrity(
    i0.Insertable<i1.StaffMember> instance, {
    bool isInserting = false,
  }) {
    final context = i0.VerificationContext();
    final data = instance.toColumns(true);
    if (data.containsKey('id')) {
      context.handle(_idMeta, id.isAcceptableOrUnknown(data['id']!, _idMeta));
    } else if (isInserting) {
      context.missing(_idMeta);
    }
    if (data.containsKey('code')) {
      context.handle(
        _codeMeta,
        code.isAcceptableOrUnknown(data['code']!, _codeMeta),
      );
    } else if (isInserting) {
      context.missing(_codeMeta);
    }
    if (data.containsKey('name')) {
      context.handle(
        _nameMeta,
        name.isAcceptableOrUnknown(data['name']!, _nameMeta),
      );
    } else if (isInserting) {
      context.missing(_nameMeta);
    }
    if (data.containsKey('short_name')) {
      context.handle(
        _shortNameMeta,
        shortName.isAcceptableOrUnknown(data['short_name']!, _shortNameMeta),
      );
    } else if (isInserting) {
      context.missing(_shortNameMeta);
    }
    if (data.containsKey('role')) {
      context.handle(
        _roleMeta,
        role.isAcceptableOrUnknown(data['role']!, _roleMeta),
      );
    } else if (isInserting) {
      context.missing(_roleMeta);
    }
    if (data.containsKey('pin_hash')) {
      context.handle(
        _pinHashMeta,
        pinHash.isAcceptableOrUnknown(data['pin_hash']!, _pinHashMeta),
      );
    } else if (isInserting) {
      context.missing(_pinHashMeta);
    }
    if (data.containsKey('pin_changed_at')) {
      context.handle(
        _pinChangedAtMeta,
        pinChangedAt.isAcceptableOrUnknown(
          data['pin_changed_at']!,
          _pinChangedAtMeta,
        ),
      );
    } else if (isInserting) {
      context.missing(_pinChangedAtMeta);
    }
    if (data.containsKey('position')) {
      context.handle(
        _positionMeta,
        position.isAcceptableOrUnknown(data['position']!, _positionMeta),
      );
    } else if (isInserting) {
      context.missing(_positionMeta);
    }
    return context;
  }

  @override
  Set<i0.GeneratedColumn> get $primaryKey => {id};
  @override
  i1.StaffMember map(Map<String, dynamic> data, {String? tablePrefix}) {
    final effectivePrefix = tablePrefix != null ? '$tablePrefix.' : '';
    return i1.StaffMember(
      id: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}id'],
      )!,
      code: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}code'],
      )!,
      name: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}name'],
      )!,
      shortName: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}short_name'],
      )!,
      role: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}role'],
      )!,
      permissions: i1.$StaffMembersTable.$converterpermissions.fromSql(
        attachedDatabase.typeMapping.read(
          i0.DriftSqlType.string,
          data['${effectivePrefix}permissions'],
        )!,
      ),
      pinHash: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.string,
        data['${effectivePrefix}pin_hash'],
      )!,
      pinChangedAt: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.dateTime,
        data['${effectivePrefix}pin_changed_at'],
      )!,
      position: attachedDatabase.typeMapping.read(
        i0.DriftSqlType.int,
        data['${effectivePrefix}position'],
      )!,
    );
  }

  @override
  $StaffMembersTable createAlias(String alias) {
    return $StaffMembersTable(attachedDatabase, alias);
  }

  static i0.TypeConverter<List<String>, String> $converterpermissions =
      const i2.StringListConverter();
}

class StaffMember extends i0.DataClass
    implements i0.Insertable<i1.StaffMember> {
  final String id;
  final String code;
  final String name;
  final String shortName;

  /// The role's wire value (`cashier`, `outlet_manager`, …), kept as sent so
  /// a role a newer backend adds survives until the app knows it.
  final String role;

  /// The permissions' wire values, as a JSON array.
  final List<String> permissions;
  final String pinHash;
  final DateTime pinChangedAt;

  /// The list's order (by name, then ID, as the backend sends it).
  final int position;
  const StaffMember({
    required this.id,
    required this.code,
    required this.name,
    required this.shortName,
    required this.role,
    required this.permissions,
    required this.pinHash,
    required this.pinChangedAt,
    required this.position,
  });
  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    map['id'] = i0.Variable<String>(id);
    map['code'] = i0.Variable<String>(code);
    map['name'] = i0.Variable<String>(name);
    map['short_name'] = i0.Variable<String>(shortName);
    map['role'] = i0.Variable<String>(role);
    {
      map['permissions'] = i0.Variable<String>(
        i1.$StaffMembersTable.$converterpermissions.toSql(permissions),
      );
    }
    map['pin_hash'] = i0.Variable<String>(pinHash);
    map['pin_changed_at'] = i0.Variable<DateTime>(pinChangedAt);
    map['position'] = i0.Variable<int>(position);
    return map;
  }

  i1.StaffMembersCompanion toCompanion(bool nullToAbsent) {
    return i1.StaffMembersCompanion(
      id: i0.Value(id),
      code: i0.Value(code),
      name: i0.Value(name),
      shortName: i0.Value(shortName),
      role: i0.Value(role),
      permissions: i0.Value(permissions),
      pinHash: i0.Value(pinHash),
      pinChangedAt: i0.Value(pinChangedAt),
      position: i0.Value(position),
    );
  }

  factory StaffMember.fromJson(
    Map<String, dynamic> json, {
    i0.ValueSerializer? serializer,
  }) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return StaffMember(
      id: serializer.fromJson<String>(json['id']),
      code: serializer.fromJson<String>(json['code']),
      name: serializer.fromJson<String>(json['name']),
      shortName: serializer.fromJson<String>(json['shortName']),
      role: serializer.fromJson<String>(json['role']),
      permissions: serializer.fromJson<List<String>>(json['permissions']),
      pinHash: serializer.fromJson<String>(json['pinHash']),
      pinChangedAt: serializer.fromJson<DateTime>(json['pinChangedAt']),
      position: serializer.fromJson<int>(json['position']),
    );
  }
  @override
  Map<String, dynamic> toJson({i0.ValueSerializer? serializer}) {
    serializer ??= i0.driftRuntimeOptions.defaultSerializer;
    return <String, dynamic>{
      'id': serializer.toJson<String>(id),
      'code': serializer.toJson<String>(code),
      'name': serializer.toJson<String>(name),
      'shortName': serializer.toJson<String>(shortName),
      'role': serializer.toJson<String>(role),
      'permissions': serializer.toJson<List<String>>(permissions),
      'pinHash': serializer.toJson<String>(pinHash),
      'pinChangedAt': serializer.toJson<DateTime>(pinChangedAt),
      'position': serializer.toJson<int>(position),
    };
  }

  i1.StaffMember copyWith({
    String? id,
    String? code,
    String? name,
    String? shortName,
    String? role,
    List<String>? permissions,
    String? pinHash,
    DateTime? pinChangedAt,
    int? position,
  }) => i1.StaffMember(
    id: id ?? this.id,
    code: code ?? this.code,
    name: name ?? this.name,
    shortName: shortName ?? this.shortName,
    role: role ?? this.role,
    permissions: permissions ?? this.permissions,
    pinHash: pinHash ?? this.pinHash,
    pinChangedAt: pinChangedAt ?? this.pinChangedAt,
    position: position ?? this.position,
  );
  StaffMember copyWithCompanion(i1.StaffMembersCompanion data) {
    return StaffMember(
      id: data.id.present ? data.id.value : this.id,
      code: data.code.present ? data.code.value : this.code,
      name: data.name.present ? data.name.value : this.name,
      shortName: data.shortName.present ? data.shortName.value : this.shortName,
      role: data.role.present ? data.role.value : this.role,
      permissions: data.permissions.present
          ? data.permissions.value
          : this.permissions,
      pinHash: data.pinHash.present ? data.pinHash.value : this.pinHash,
      pinChangedAt: data.pinChangedAt.present
          ? data.pinChangedAt.value
          : this.pinChangedAt,
      position: data.position.present ? data.position.value : this.position,
    );
  }

  @override
  String toString() {
    return (StringBuffer('StaffMember(')
          ..write('id: $id, ')
          ..write('code: $code, ')
          ..write('name: $name, ')
          ..write('shortName: $shortName, ')
          ..write('role: $role, ')
          ..write('permissions: $permissions, ')
          ..write('pinHash: $pinHash, ')
          ..write('pinChangedAt: $pinChangedAt, ')
          ..write('position: $position')
          ..write(')'))
        .toString();
  }

  @override
  int get hashCode => Object.hash(
    id,
    code,
    name,
    shortName,
    role,
    permissions,
    pinHash,
    pinChangedAt,
    position,
  );
  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      (other is i1.StaffMember &&
          other.id == this.id &&
          other.code == this.code &&
          other.name == this.name &&
          other.shortName == this.shortName &&
          other.role == this.role &&
          other.permissions == this.permissions &&
          other.pinHash == this.pinHash &&
          other.pinChangedAt == this.pinChangedAt &&
          other.position == this.position);
}

class StaffMembersCompanion extends i0.UpdateCompanion<i1.StaffMember> {
  final i0.Value<String> id;
  final i0.Value<String> code;
  final i0.Value<String> name;
  final i0.Value<String> shortName;
  final i0.Value<String> role;
  final i0.Value<List<String>> permissions;
  final i0.Value<String> pinHash;
  final i0.Value<DateTime> pinChangedAt;
  final i0.Value<int> position;
  final i0.Value<int> rowid;
  const StaffMembersCompanion({
    this.id = const i0.Value.absent(),
    this.code = const i0.Value.absent(),
    this.name = const i0.Value.absent(),
    this.shortName = const i0.Value.absent(),
    this.role = const i0.Value.absent(),
    this.permissions = const i0.Value.absent(),
    this.pinHash = const i0.Value.absent(),
    this.pinChangedAt = const i0.Value.absent(),
    this.position = const i0.Value.absent(),
    this.rowid = const i0.Value.absent(),
  });
  StaffMembersCompanion.insert({
    required String id,
    required String code,
    required String name,
    required String shortName,
    required String role,
    required List<String> permissions,
    required String pinHash,
    required DateTime pinChangedAt,
    required int position,
    this.rowid = const i0.Value.absent(),
  }) : id = i0.Value(id),
       code = i0.Value(code),
       name = i0.Value(name),
       shortName = i0.Value(shortName),
       role = i0.Value(role),
       permissions = i0.Value(permissions),
       pinHash = i0.Value(pinHash),
       pinChangedAt = i0.Value(pinChangedAt),
       position = i0.Value(position);
  static i0.Insertable<i1.StaffMember> custom({
    i0.Expression<String>? id,
    i0.Expression<String>? code,
    i0.Expression<String>? name,
    i0.Expression<String>? shortName,
    i0.Expression<String>? role,
    i0.Expression<String>? permissions,
    i0.Expression<String>? pinHash,
    i0.Expression<DateTime>? pinChangedAt,
    i0.Expression<int>? position,
    i0.Expression<int>? rowid,
  }) {
    return i0.RawValuesInsertable({
      if (id != null) 'id': id,
      if (code != null) 'code': code,
      if (name != null) 'name': name,
      if (shortName != null) 'short_name': shortName,
      if (role != null) 'role': role,
      if (permissions != null) 'permissions': permissions,
      if (pinHash != null) 'pin_hash': pinHash,
      if (pinChangedAt != null) 'pin_changed_at': pinChangedAt,
      if (position != null) 'position': position,
      if (rowid != null) 'rowid': rowid,
    });
  }

  i1.StaffMembersCompanion copyWith({
    i0.Value<String>? id,
    i0.Value<String>? code,
    i0.Value<String>? name,
    i0.Value<String>? shortName,
    i0.Value<String>? role,
    i0.Value<List<String>>? permissions,
    i0.Value<String>? pinHash,
    i0.Value<DateTime>? pinChangedAt,
    i0.Value<int>? position,
    i0.Value<int>? rowid,
  }) {
    return i1.StaffMembersCompanion(
      id: id ?? this.id,
      code: code ?? this.code,
      name: name ?? this.name,
      shortName: shortName ?? this.shortName,
      role: role ?? this.role,
      permissions: permissions ?? this.permissions,
      pinHash: pinHash ?? this.pinHash,
      pinChangedAt: pinChangedAt ?? this.pinChangedAt,
      position: position ?? this.position,
      rowid: rowid ?? this.rowid,
    );
  }

  @override
  Map<String, i0.Expression> toColumns(bool nullToAbsent) {
    final map = <String, i0.Expression>{};
    if (id.present) {
      map['id'] = i0.Variable<String>(id.value);
    }
    if (code.present) {
      map['code'] = i0.Variable<String>(code.value);
    }
    if (name.present) {
      map['name'] = i0.Variable<String>(name.value);
    }
    if (shortName.present) {
      map['short_name'] = i0.Variable<String>(shortName.value);
    }
    if (role.present) {
      map['role'] = i0.Variable<String>(role.value);
    }
    if (permissions.present) {
      map['permissions'] = i0.Variable<String>(
        i1.$StaffMembersTable.$converterpermissions.toSql(permissions.value),
      );
    }
    if (pinHash.present) {
      map['pin_hash'] = i0.Variable<String>(pinHash.value);
    }
    if (pinChangedAt.present) {
      map['pin_changed_at'] = i0.Variable<DateTime>(pinChangedAt.value);
    }
    if (position.present) {
      map['position'] = i0.Variable<int>(position.value);
    }
    if (rowid.present) {
      map['rowid'] = i0.Variable<int>(rowid.value);
    }
    return map;
  }

  @override
  String toString() {
    return (StringBuffer('StaffMembersCompanion(')
          ..write('id: $id, ')
          ..write('code: $code, ')
          ..write('name: $name, ')
          ..write('shortName: $shortName, ')
          ..write('role: $role, ')
          ..write('permissions: $permissions, ')
          ..write('pinHash: $pinHash, ')
          ..write('pinChangedAt: $pinChangedAt, ')
          ..write('position: $position, ')
          ..write('rowid: $rowid')
          ..write(')'))
        .toString();
  }
}
