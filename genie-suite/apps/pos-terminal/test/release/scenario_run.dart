import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/sync/domain/local_context.dart';

import '../helpers/catalog_fixtures.dart';

const scenarioBusinessDate = '2026-12-10';
final scenarioInstant = DateTime.utc(2026, 12, 10, 6, 30);

const scenarioOutletId = '0193a000-0000-7000-8000-000000000001';
const scenarioCounterId = '0193a000-0000-7000-8000-000000000011';
const scenarioDeviceId = '0193a000-0000-7000-8000-000000000021';

const _entityPrefix = '0193b000-0000-7000-8000-';
const _commandPrefix = '0193d000-0000-7000-8000-';

enum IdKind {
  order('a0'),
  line('b0'),
  round('c0'),
  payment('d0'),
  refund('e0'),
  split('e1'),
  part('e2'),
  taxInvoice('e3'),
  drawer('f0'),
  clock('f1'),
  training('f2');

  const IdKind(this.code);

  final String code;
}

final class ScenarioRun {
  const ScenarioRun({
    required this.name,
    required this.description,
    required this.commands,
    required this.flags,
  });

  final String name;
  final String description;
  final List<Map<String, Object?>> commands;
  final List<String> flags;
}

final class RunBuilder {
  RunBuilder(this.number, this.name, this.description, {Catalog? catalog})
    : catalog = catalog ?? hungryHouseCatalog() {
    _context = ReducerContext(
      terminal: const Terminal(
        deviceId: scenarioDeviceId,
        outletId: scenarioOutletId,
        counterId: scenarioCounterId,
        counterNumber: 1,
      ),
      taxInvoicesOffered: true,
      membersOffered: true,
      settings: this.catalog.outletSettings('Asia/Kuala_Lumpur'),
      items: this.catalog.reducerItems(),
      discounts: this.catalog.reducerDiscounts(),
      tenderOptions: this.catalog.reducerTenderOptions(),
      tables: this.catalog.reducerTables(),
      staff: [
        SyncStaffMember(id: cashierId, role: Role.cashier),
        SyncStaffMember(id: managerId, role: Role.outletManager),
      ],
    );
  }

  final int number;
  final String name;
  final String description;
  final Catalog catalog;

  late ReducerContext _context;
  final _records = <RecordRef, RecordDocument>{};
  final _commands = <Map<String, Object?>>[];
  final _ids = <IdKind, int>{};
  var _sequence = 0;
  var _tokens = 0;

  String id(IdKind kind) {
    final n = _ids[kind] = (_ids[kind] ?? 0) + 1;
    final run = number.toString().padLeft(2, '0');
    return '$_entityPrefix${'0' * 4}$run${kind.code}${n.toString().padLeft(4, '0')}';
  }

  String receiptToken() {
    final run = number.toRadixString(16).padLeft(4, '0');
    final n = (++_tokens).toRadixString(16).padLeft(4, '0');
    return '6f1c2a9d0b7e4c3f8a5d1e2b$run$n';
  }

  OrderDocument order(String orderId) =>
      _records[RecordRef(RecordType.order, orderId)]! as OrderDocument;

  List<RecordDocument> send(
    List<SyncCommand> commands, {
    String staff = cashierId,
    CommandApproval? approval,
  }) {
    final answers = <RecordDocument>[];
    for (final command in commands) {
      final envelope = CommandEnvelope.of(
        command,
        commandId:
            '$_commandPrefix${(number * 1000 + (++_sequence)).toString().padLeft(12, '0')}',
        sequence: _sequence,
        occurredAt: scenarioInstant,
        staffId: staff,
        approval: approval,
      );
      final named = recordsOf(envelope, outletId: scenarioOutletId);
      if (command is OrdersMerged) {
        final [target, source] = named;
        final (into, from) = SyncReducers.applyMerge(
          _records[target] as OrderDocument?,
          _records[source] as OrderDocument?,
          envelope,
          _context,
        );
        _records[target] = into;
        _records[source] = from;
        _context = contextWith(contextWith(_context, into), from);
        answers.add(into);
      } else {
        final ref = named.first;
        final document = SyncReducers.apply(_records[ref], envelope, _context);
        _records[ref] = document;
        _context = contextWith(_context, document);
        for (final also in recordsAlsoChanged(envelope, document)) {
          final more = SyncReducers.apply(_records[also], envelope, _context);
          _records[also] = more;
          _context = contextWith(_context, more);
        }
        answers.add(document);
      }
      _commands.add(envelope.toJson());
    }
    return answers;
  }

  ScenarioRun finish() => ScenarioRun(
    name: name,
    description: description,
    commands: List.unmodifiable(_commands),
    flags: <String>{
      for (final record in _records.values)
        for (final flag in record.flags) flag.code,
    }.toList()..sort(),
  );
}
