import 'dart:convert';
import 'dart:io';

import 'package:pos_rules/pos_rules.dart';
import 'package:test/test.dart';

typedef Json = Map<String, Object?>;

/// The backend's sync contracts (`apps/pos/resources/contracts/sync`), read
/// in place: never copied, as a copy drifts. `dart test` runs from the
/// package's folder, so the path is relative to it. `POS_CONTRACTS` names
/// another `contracts` folder (a checkout of a given commit, say).
final Directory syncDirectory = Directory(
  '${Platform.environment['POS_CONTRACTS'] ?? _inPlace}/sync',
);

const String _inPlace = '../../../pos/resources/contracts';

/// Every file of `sync/cases`, which the README lists, as the backend's
/// `SyncCases::FILES`.
const List<String> caseFileNames = [
  'open',
  'lines',
  'status',
  'flags',
  'envelope',
  'discounts',
  'payments',
  'complete',
  'refunds',
  'tables',
  'rounds',
  'merge',
  'split',
  'kitchen',
  'day',
  'drawer',
  'clock',
  'members',
  'training',
  'tax-invoices',
  'training-mode',
  'tender-options',
];

/// The case files this slice runs; a case in them is skipped only when a
/// command of it is in [deferredCommands].
const List<String> runFiles = [
  'open',
  'lines',
  'status',
  'flags',
  'envelope',
  'discounts',
  'payments',
  'complete',
  'day',
  // B7's drawers and clock entries, with B8's cash refunds.
  'drawer',
  'clock',
  // B15's sessions and B15r's mode refusals; practice orders' own rules and
  // cases are the tablet's (test/practice, T16).
  'training',
  'training-mode',
  // B14a's request on the order (the invoice itself is the server's).
  'tax-invoices',
  // B4b's providers against the catalogue's tender options.
  'tender-options',
  // B8's refunds (its voids are in status.json).
  'refunds',
  // B9's tables, kitchen rounds and merges (T9a).
  'tables',
  'rounds',
  'merge',
  // B10's split bills (T10a).
  'split',
  // B11's members (T11).
  'members',
  // B12a's kitchen moves (T15a).
  'kitchen',
];

/// The case files a later slice runs, with the slice: its commands are not
/// applied here yet (none now).
const Map<String, String> deferredFiles = {};

/// The command types the app does not apply yet, with the slice that ports
/// their reducers (none now).
const Map<String, String> deferredCommands = {};

/// The records whose reducers a later slice ports, with the slice (none
/// now: every record's reducer is here).
const Map<RecordType, String> deferredRecords = {};

/// One case of a file, with the file's record and the file's context with
/// the case's keys in place of its own.
final class SyncCase {
  const new({
    required this.file,
    required this.name,
    required this.record,
    required this.isMerge,
    required this.context,
    required this.state,
    required this.commands,
    required this.expected,
    required this.error,
    required this.problems,
    this.practice = false,
  });

  final String file;
  final String name;
  final RecordType record;

  /// A case of the `order_merge` record (`merge.json`): its `state` and
  /// `expected` are `{into, from}`, each an order or null.
  final bool isMerge;

  /// A practice order's case (`test/practice/cases`), applied as the
  /// tablet's practice store applies it ([ReducerContext.practice]).
  final bool practice;
  final Json context;
  final Json? state;
  final List<Json> commands;
  final Json? expected;
  final String? error;
  final List<String>? problems;

  /// The slice that applies a command of the case, when this one cannot yet:
  /// a record in [deferredRecords] is that slice's, whichever command changes
  /// it.
  String? get deferredTo {
    if (deferredRecords[record] case final slice?) return slice;
    for (final command in commands) {
      final slice = deferredCommands[command['type']];
      if (slice != null) return slice;
    }
    return null;
  }
}

/// The raw JSON of `cases/<file>.json`, or of the file in [folder].
Json readCaseFile(String file, {Directory? folder}) => jsonDecode(
  File('${folder?.path ?? '${syncDirectory.path}/cases'}/$file.json')
      .readAsStringSync(),
) as Json;

/// The cases of `cases/<file>.json`, checked to be well formed as the README
/// says: unique names, a state and commands, and an expected record or an
/// error (with problems only for an error).
List<SyncCase> readCases(
  String file, {
  Directory? folder,
  bool practice = false,
}) {
  final fixture = readCaseFile(file, folder: folder);
  final recordName = fixture['record'] as String? ?? 'order';
  final isMerge = recordName == 'order_merge';
  final record = RecordType.values.byValue(isMerge ? 'order' : recordName);
  final context = fixture['context']! as Json;
  final names = <String>{};

  return [
    for (final raw in (fixture['cases']! as List<Object?>).cast<Json>())
      () {
        final name = raw['name']! as String;
        if (!names.add(name)) {
          throw FormatException('$file names "$name" twice.');
        }
        if (raw.containsKey('expected') == raw.containsKey('error')) {
          throw FormatException('$file: "$name" needs expected or error.');
        }
        return SyncCase(
          file: file,
          name: name,
          record: record,
          isMerge: isMerge,
          practice: practice,
          context: {...context, ...?(raw['context'] as Json?)},
          state: raw['state'] as Json?,
          commands: (raw['commands']! as List<Object?>).cast<Json>(),
          expected: raw['expected'] as Json?,
          error: raw['error'] as String?,
          problems: (raw['problems'] as List<Object?>?)?.cast<String>(),
        );
      }(),
  ];
}

/// The tablet's own cases of practice orders (T16), which the server never
/// sees.
final Directory practiceDirectory = Directory('test/practice/cases');

/// The practice files whose cases are orders' (`receipts.json` waits for the
/// receipt document, T12).
const List<String> practiceFiles = ['orders', 'merge'];

List<SyncCase> readPracticeCases(String file) =>
    readCases(file, folder: practiceDirectory, practice: true);

/// One `test` per case of [file], each named after its case; a case with a
/// deferred command is skipped, naming its slice. With [folder] and
/// [practice], the tablet's own practice cases.
void testCases(String file, {Directory? folder, bool practice = false}) {
  group('$file.json', () {
    for (final syncCase in readCases(
      file,
      folder: folder,
      practice: practice,
    )) {
      final slice = syncCase.deferredTo;
      test(
        syncCase.name,
        () => checkCase(syncCase),
        skip: slice == null ? false : 'applied from $slice',
      );
    }
  });
}

/// Runs [syncCase] as the backend's `ReducerCasesTest` does: an error case's
/// earlier commands apply and its last is refused with the code (and, for a
/// malformed one, the problems' paths); any other case answers the expected
/// record, which reads back to the same JSON.
void checkCase(SyncCase syncCase) {
  if (syncCase.isMerge) return _checkMergeCase(syncCase);

  if (syncCase.error case final error?) {
    run(syncCase, syncCase.commands.sublist(0, syncCase.commands.length - 1));

    try {
      run(syncCase, syncCase.commands);
    } on CommandRejected catch (rejected) {
      expect(rejected.code, error, reason: rejected.message);
      if (syncCase.problems case final problems?) {
        expect(rejected.problems.keys, unorderedEquals(problems));
      }
      return;
    }
    fail('The last command was applied, not refused with $error.');
  }

  final document = run(syncCase, syncCase.commands)?.toJson();
  expect(document, syncCase.expected);
  expect(
    RecordDocument.fromJson(syncCase.record, syncCase.expected).toJson(),
    document,
    reason: 'the expected record reads back as the same JSON',
  );
}

/// The case's record after [commands], each through the envelope and
/// [SyncReducers.apply] as the engine applies them.
RecordDocument? run(SyncCase syncCase, List<Json> commands) {
  final context = contextOf(syncCase.context, practice: syncCase.practice);
  var record = syncCase.state == null
      ? null
      : RecordDocument.fromJson(syncCase.record, syncCase.state);

  for (final command in commands) {
    record = SyncReducers.apply(
      record,
      CommandEnvelope.fromJson(command),
      context,
    );
  }
  return record;
}

/// An `order_merge` case (`merge.json`), as the backend's `SyncCases::run`:
/// its `state` and `expected` are `{into, from}` (either side may be null),
/// and its one command, an `OrdersMerged`, goes through
/// [SyncReducers.applyMerge]; the answer is compared side by side, and each
/// side of the expected pair reads back to the same JSON.
void _checkMergeCase(SyncCase syncCase) {
  expect(syncCase.commands, hasLength(1), reason: 'a merge case holds one');
  final envelope = CommandEnvelope.fromJson(syncCase.commands.single);
  expect(envelope.type, OrdersMerged.typeName);

  final context = contextOf(syncCase.context, practice: syncCase.practice);
  final state = syncCase.state!;

  (OrderDocument, OrderDocument) merge() => SyncReducers.applyMerge(
    mergeSide(state, 'into'),
    mergeSide(state, 'from'),
    envelope,
    context,
  );

  if (syncCase.error case final error?) {
    try {
      merge();
    } on CommandRejected catch (rejected) {
      expect(rejected.code, error, reason: rejected.message);
      if (syncCase.problems case final problems?) {
        expect(rejected.problems.keys, unorderedEquals(problems));
      }
      return;
    }
    fail('The merge was applied, not refused with $error.');
  }

  final (into, from) = merge();
  final document = {'into': into.toJson(), 'from': from.toJson()};
  final expected = syncCase.expected;
  expect(document, expected);
  expect(
    {
      'into': mergeSide(expected, 'into')?.toJson(),
      'from': mergeSide(expected, 'from')?.toJson(),
    },
    document,
    reason: 'the expected pair reads back as the same JSON',
  );
}

/// One side of an `order_merge` case's pair (`into` or `from`), null when
/// the pair has none.
OrderDocument? mergeSide(Json? pair, String key) => switch (pair?[key]) {
  null => null,
  final Object? order => OrderDocument.fromJson(order! as Json),
};

/// A case's `context` (the README's "Shared cases") as the reducers read it.
/// With [practice], the context's orders are the practice ones alone
/// (`orders[].training_session_id`), as the tablet's practice store has them.
ReducerContext contextOf(Json context, {bool practice = false}) {
  final terminal = context['terminal']! as Json;
  final settings = context['settings'] as Json?;
  final groups = {
    for (final group in _list(context['modifier_groups']))
      group['id']! as String: group,
  };

  ModifierGroup groupOf(Json link) {
    final id = link['modifier_group_id']! as String;
    final group =
        groups[id] ??
        (throw StateError("The case's context has no modifier group $id."));
    return ModifierGroup(
      id: id,
      min: group['min']! as int,
      max: group['max']! as int,
      isRequired: link['required']! as bool,
      options: [
        for (final option in _list(group['options']))
          ModifierOption(
            id: option['id']! as String,
            price: Money.sen(option['price']! as int),
            takesQuantity: option['takes_quantity']! as bool,
          ),
      ],
    );
  }

  return ReducerContext(
    practice: practice,
    membersOffered: context['cdp'] == true,
    taxInvoicesOffered: context['tax_invoices'] == true,
    terminal: Terminal(
      deviceId: terminal['device_id']! as String,
      outletId: terminal['outlet_id']! as String,
      counterId: terminal['counter_id']! as String,
      counterNumber: terminal['counter_number']! as int,
      trainingSessionId: terminal['training_session_id'] as String?,
    ),
    settings: settings == null
        ? null
        : OutletSettings(
            charges: Charges(
              serviceChargeRate: Rate.basisPoints(
                settings['service_charge_bp']! as int,
              ),
              serviceChargeOnTakeaway:
                  settings['service_charge_on_takeaway']! as bool,
              taxRate: Rate.basisPoints(settings['tax_bp']! as int),
              taxOnTakeaway: settings['tax_on_takeaway']! as bool,
            ),
            orderNumberPrefix: settings['order_number_prefix']! as String,
            // The backend's CaseContext reads each key when a reducer asks;
            // a case that leaves out one its commands never read (open.json's
            // prefix case) gets these.
            cashRounding: settings['cash_rounding'] as bool? ?? false,
            timezone: settings['timezone'] as String? ?? 'UTC',
          ),
    items: [
      for (final item in _list(context['items']))
        CatalogItem(
          id: item['id']! as String,
          price: Money.sen(item['price']! as int),
          modifierGroups: [
            for (final link in _list(item['modifier_groups'])) groupOf(link),
          ],
          active: item['active']! as bool,
          available: item['available']! as bool,
        ),
    ],
    discounts: [
      for (final discount in _list(context['discounts']))
        CatalogDiscount(
          id: discount['id']! as String,
          terms: DiscountTerms(
            level: DiscountLevel.values.byValue(discount['level']! as String),
            rate: switch (discount['percent_bp']) {
              final int rate => Rate.basisPoints(rate),
              _ => null,
            },
            amount: _money(discount['amount']),
            cap: _money(discount['cap']),
            categoryId: discount['category_id'] as String?,
          ),
          requiresPermission: switch (discount['requires_permission']) {
            final String permission => Permission.values.byValue(permission),
            _ => null,
          },
          days: [...?(discount['days'] as List<Object?>?)?.cast<int>()],
          active: discount['active']! as bool,
        ),
    ],
    tenderOptions: [
      for (final option in _list(context['tender_options']))
        CatalogTenderOption(
          code: option['code']! as String,
          tender: Tender.values.byValue(option['tender']! as String),
          name: option['name']! as String,
          active: option['active']! as bool,
          // At the device's outlet; true when the case leaves it out.
          offered: option['offered'] as bool? ?? true,
        ),
    ],
    staff: [
      for (final staff in _list(context['staff']))
        SyncStaffMember(
          id: staff['id']! as String,
          role: Role.values.byValue(staff['role']! as String),
          active: staff['active']! as bool,
          worksAtOutlet: staff['works_at_outlet']! as bool,
        ),
    ],
    orders: [
      for (final order in _list(context['orders']))
        if (!practice || order['training_session_id'] != null)
          OutletOrder(
            id: order['id']! as String,
            counterId: order['counter_id']! as String,
            businessDate: order['business_date']! as String,
            number: order['number']! as int,
            receiptToken: order['receipt_token'] as String?,
            paymentReceiptTokens: [
              ...?(order['payment_receipt_tokens'] as List<Object?>?)
                  ?.cast<String>(),
            ],
            tableId: order['table_id'] as String?,
            status: OrderStatus.values.byValue(
              order['status'] as String? ?? 'open',
            ),
          ),
    ],
    tables: [
      for (final table in _list(context['tables']))
        FloorTable(
          id: table['id']! as String,
          name: table['name']! as String,
          seats: table['seats']! as int,
          active: table['active']! as bool,
        ),
    ],
    businessDays: [
      for (final day in _list(context['business_days']))
        OutletBusinessDay(
          day['business_date']! as String,
          BusinessDayStatus.values.byValue(day['status']! as String),
        ),
    ],
    drawers: [
      for (final drawer in _list(context['drawers']))
        OutletDrawer(
          id: drawer['id']! as String,
          counterId: drawer['counter_id']! as String,
          status: DrawerStatus.values.byValue(drawer['status']! as String),
        ),
    ],
    clockEntries: [
      for (final entry in _list(context['clock_entries']))
        OutletClockEntry(
          id: entry['id']! as String,
          staffId: entry['staff_id']! as String,
          clockedOut: entry['clocked_out']! as bool,
        ),
    ],
  );
}

List<Json> _list(Object? value) =>
    value == null ? const [] : (value as List<Object?>).cast<Json>();

Money? _money(Object? sen) => sen == null ? null : Money.sen(sen as int);
