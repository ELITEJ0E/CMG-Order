import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';

/// One unit of a line: a line of 2 has units 0 and 1, each ticked and moved
/// on its own.
typedef UnitId = ({String lineId, int unit});

/// A unit on a check: `gross` is its price, or this check's share of it
/// when `sharers` checks share it.
typedef CheckRow = ({OrderLine line, int unit, int sharers, Money gross});

/// A check as it stands while items are moved: its `rows` (a shared unit
/// counts as one of its `units`) and what it would pay, with the service
/// charge and tax in that.
typedef CheckPreview = ({
  int units,
  Money amount,
  Money serviceCharge,
  Money tax,
  List<CheckRow> rows,
});

/// What a check pays.
typedef _Figures = ({Money amount, Money serviceCharge, Money tax});

/// Why the checks cannot be sent yet.
@immutable
sealed class CheckBlock {
  const new();
}

/// [count] units are on no check.
final class UnitsFree extends CheckBlock {
  const new(this.count);

  final int count;

  @override
  bool operator ==(Object other) => other is UnitsFree && other.count == count;

  @override
  int get hashCode => count.hashCode;
}

/// Fewer than 2 checks hold something.
final class OneCheck extends CheckBlock {
  const new();
}

/// [check] would pay RM 0.00, only free items on it: no split takes a part
/// of nothing.
final class NothingToPay extends CheckBlock {
  const new(this.check);

  final int check;

  @override
  bool operator ==(Object other) =>
      other is NothingToPay && other.check == check;

  @override
  int get hashCode => check.hashCode;
}

/// [check] has more lines than a split can send ([CheckDraft.maxLines]).
final class TooManyLines extends CheckBlock {
  const new(this.check);

  final int check;

  @override
  bool operator ==(Object other) =>
      other is TooManyLines && other.check == check;

  @override
  int get hashCode => check.hashCode;
}

/// A line called [name] is shared more finely than its weights can say
/// ([CheckDraft.maxWeight]): hundreds of it, a few of them shared by
/// different numbers of checks.
final class TooFinelyShared extends CheckBlock {
  const new(this.name);

  final String name;

  @override
  bool operator ==(Object other) =>
      other is TooFinelyShared && other.name == name;

  @override
  int get hashCode => name.hashCode;
}

/// The checks of a split by item while the cashier sets them up, in units.
/// The units turn into the contract's whole-number weights only when the
/// split is sent ([toParts]). Checks are numbered from 0.
@immutable
final class CheckDraft {
  const new({this.count = minChecks, this.on = const {}});

  /// The checks of [order]'s stored split, for changing it. Weights don't say
  /// which unit was shared: each check gets its whole units first, and the
  /// units left are shared by the checks owed a fraction. A line that does
  /// not come back with the same weights is on no check.
  factory fromSplit(OrderDocument order) {
    final parts = order.split?.parts ?? const <SplitPart>[];
    final on = <UnitId, Set<int>>{};
    for (final line in _linesOf(order)) {
      final stored = _reduced({
        for (final (check, part) in parts.indexed)
          for (final share in part.lines)
            if (share.lineId == line.id) check: share.weight,
      });
      final total = stored.values.fold(0, (sum, weight) => sum + weight);
      if (total == 0) continue;

      final units = <Set<int>>[];
      final partial = <int>{};
      for (final MapEntry(key: check, value: weight) in stored.entries) {
        final share = line.quantity * weight;
        units.addAll([
          for (var i = 0; i < share ~/ total; i++) {check},
        ]);
        if (share % total != 0) partial.add(check);
      }
      while (units.length < line.quantity) {
        units.add(partial);
      }
      if (!mapEquals(_weigh(units), stored)) continue;
      for (final (unit, checks) in units.indexed) {
        on[(lineId: line.id, unit: unit)] = Set.unmodifiable(checks);
      }
    }
    return CheckDraft(
      count: parts.length < minChecks ? minChecks : parts.length,
      on: Map.unmodifiable(on),
    );
  }

  static const int minChecks = SplitCalculator.minParts;
  static const int maxChecks = 6;

  /// `SplitSet`'s limits: a check's lines, and a line's weight on a check.
  static const int maxLines = OrderLimits.maxLineIds;
  static const int maxWeight = OrderLimits.maxSplitWeight;

  /// How many checks there are, the empty ones included.
  final int count;

  /// The checks each unit is on; a unit on none is not here.
  final Map<UnitId, Set<int>> on;

  /// The units on no check, in the ticket's order.
  List<UnitId> free(OrderDocument order) => [
    for (final (_, unit) in _unitsOf(order))
      if (!on.containsKey(unit)) unit,
  ];

  /// [units] whole on [check], off any other.
  CheckDraft assign(Iterable<UnitId> units, int check) => _put(units, {check});

  /// [units] shared equally by [checks], 2 or more.
  CheckDraft share(Iterable<UnitId> units, Set<int> checks) {
    assert(checks.length >= 2, 'A shared item is on 2 checks or more.');
    return _put(units, checks);
  }

  /// [unit] off [check]: its other sharers keep it, and without one it is on
  /// no check again.
  CheckDraft takeOff(UnitId unit, int check) {
    final left = {...?on[unit]}..remove(check);
    return _with(
      on: left.isEmpty
          ? ({...on}..remove(unit))
          : {...on, unit: Set.unmodifiable(left)},
    );
  }

  /// One more check, up to [maxChecks].
  CheckDraft add() => count < maxChecks ? _with(count: count + 1) : this;

  /// Drops [check], an empty one past the second; those after it move up.
  CheckDraft remove(int check) {
    if (check < minChecks || check >= count || filled.contains(check)) {
      return this;
    }
    return _with(
      count: count - 1,
      on: {
        for (final MapEntry(key: unit, value: checks) in on.entries)
          unit: Set.unmodifiable({
            for (final each in checks)
              if (each > check) each - 1 else each,
          }),
      },
    );
  }

  /// Without the units no longer on [order].
  CheckDraft prune(OrderDocument order) {
    final units = {for (final (_, unit) in _unitsOf(order)) unit};
    return _with(
      on: {
        for (final MapEntry(key: unit, value: checks) in on.entries)
          if (units.contains(unit)) unit: checks,
      },
    );
  }

  /// The checks holding something, in order: the ones that are sent.
  List<int> get filled =>
      {for (final checks in on.values) ...checks}.toList()..sort();

  /// Why the split can't be sent; null when it can: every item is on a
  /// check, 2 checks or more hold something, none is over `SplitSet`'s limits,
  /// and each has something to pay.
  CheckBlock? whyNot(OrderDocument order, Charges charges) {
    final free = this.free(order).length;
    if (free > 0) return UnitsFree(free);
    final filled = this.filled;
    if (filled.length < minChecks) return const OneCheck();
    if (_overLimit(order) case final over?) return over;
    final figures = _figures(order, charges);
    for (final check in filled) {
      if (!figures[check]!.amount.isPositive) return NothingToPay(check);
    }
    return null;
  }

  /// Which of `SplitSet`'s limits the checks are over; null when none.
  CheckBlock? _overLimit(OrderDocument order) {
    final weights = _weights(order);
    for (final check in filled) {
      final lines = weights.values.where((by) => by.containsKey(check)).length;
      if (lines > maxLines) return TooManyLines(check);
    }
    for (final line in _linesOf(order)) {
      if (weights[line.id]!.values.any((weight) => weight > maxWeight)) {
        return TooFinelyShared(line.name);
      }
    }
    return null;
  }

  /// The most any of [sharers] checks pays of [units], each one's price
  /// shared equally: the last sharer takes the sen left, so the rows add up.
  static Money largestShare(Iterable<Money> units, int sharers) => Money.sum(
    units.map((price) => price - _evenShare(price, sharers) * (sharers - 1)),
  );

  static Money _evenShare(Money price, int sharers) =>
      Money.sen(price.sen ~/ sharers);

  /// Each check as it stands, by the calculator that works out the split
  /// sent, so an amount never changes at Continue.
  List<CheckPreview> preview(OrderDocument order, Charges charges) {
    final rows = [for (var check = 0; check < count; check++) <CheckRow>[]];
    for (final (line, unit) in _unitsOf(order)) {
      final sharers = [...?on[unit]]..sort();
      if (sharers.isEmpty) continue;
      for (final check in sharers) {
        rows[check].add((
          line: line,
          unit: unit.unit,
          sharers: sharers.length,
          gross: check == sharers.last
              ? largestShare([line.unitPrice], sharers.length)
              : _evenShare(line.unitPrice, sharers.length),
        ));
      }
    }
    final figures = _figures(order, charges);
    return [
      for (final (check, held) in rows.indexed)
        (
          units: held.length,
          amount: figures[check]?.amount ?? Money.zero,
          serviceCharge: figures[check]?.serviceCharge ?? Money.zero,
          tax: figures[check]?.tax ?? Money.zero,
          rows: List.unmodifiable(held),
        ),
    ];
  }

  /// The parts to send: a check holding something each, in order, named by
  /// [newId], with its own bill. Only when [whyNot] is null: the calculator
  /// throws an [InvalidSplit] otherwise.
  List<SplitPart> toParts(
    OrderDocument order,
    Charges charges,
    String Function() newId,
  ) {
    final weights = _weights(order);
    final filled = this.filled;
    final checks = _split(order, charges, weights, filled, newId);
    return [
      for (final (index, check) in checks.indexed)
        SplitPart(
          id: check.id,
          amount: check.total,
          lines: [
            for (final line in check.lines)
              SplitPartLine(
                lineId: line.lineId,
                weight: weights[line.lineId]![filled[index]]!,
                gross: line.gross,
                discount: line.discount,
                net: line.net,
              ),
          ],
          bill: BillTotals(
            gross: check.gross,
            discount: check.discount,
            net: check.net,
            serviceCharge: check.serviceCharge,
            tax: check.tax,
            total: check.total,
          ),
        ),
    ];
  }

  /// The check the calculator is given the free units on while there are
  /// any: it refuses a line on no check.
  static const _spare = -1;

  /// What each filled check pays now.
  Map<int, _Figures> _figures(OrderDocument order, Charges charges) {
    final filled = this.filled;
    if (filled.isEmpty) return const {};
    final weights = _weights(order, free: _spare);
    final checks = [...filled, if (free(order).isNotEmpty) _spare];
    // One check with everything on it: the calculator takes 2 or more.
    if (checks.length == 1) {
      final bill = order.bill;
      return {
        checks.single: (
          amount: bill.total,
          serviceCharge: bill.serviceCharge,
          tax: bill.tax,
        ),
      };
    }
    final split = _split(order, charges, weights, checks, null);
    return {
      for (final (index, check) in checks.indexed)
        if (check != _spare)
          check: (
            amount: split[index].total,
            serviceCharge: split[index].serviceCharge,
            tax: split[index].tax,
          ),
    };
  }

  static List<Check> _split(
    OrderDocument order,
    Charges charges,
    Map<String, Map<int, int>> weights,
    List<int> checks,
    String Function()? newId,
  ) {
    final ids = {for (final check in checks) check: newId?.call() ?? '$check'};
    return SplitCalculator.byItem(
      order.billAt(charges),
      [...ids.values],
      [
        for (final MapEntry(key: lineId, value: byCheck) in weights.entries)
          for (final MapEntry(key: check, value: weight) in byCheck.entries)
            LineShare(lineId: lineId, checkId: ids[check]!, weight: weight),
      ],
    );
  }

  /// Each line's weights by check; with [free], its units on no check count
  /// as on that one.
  Map<String, Map<int, int>> _weights(OrderDocument order, {int? free}) {
    final units = <String, List<Set<int>>>{};
    for (final (line, unit) in _unitsOf(order)) {
      final checks = on[unit] ?? {?free};
      (units[line.id] ??= []).add(checks);
    }
    return units.map((lineId, checks) => MapEntry(lineId, _weigh(checks)));
  }

  /// The weights of a line whose [units] are each on the given checks: over
  /// its units, the least common multiple of their sharers ÷ each one's
  /// sharers, reduced. A whole line on one check is 1; of 2 units, one on A
  /// and one shared by A and B is A 3, B 1.
  static Map<int, int> _weigh(List<Set<int>> units) {
    final held = [
      for (final checks in units)
        if (checks.isNotEmpty) checks,
    ];
    final multiple = held.fold(
      1,
      (multiple, checks) =>
          multiple * checks.length ~/ multiple.gcd(checks.length),
    );
    final weights = <int, int>{};
    for (final checks in held) {
      for (final check in checks) {
        weights[check] = (weights[check] ?? 0) + multiple ~/ checks.length;
      }
    }
    return _reduced(weights);
  }

  static Map<int, int> _reduced(Map<int, int> weights) {
    final divisor = weights.values.fold(0, (a, b) => a.gcd(b));
    return divisor <= 1
        ? weights
        : weights.map((check, weight) => MapEntry(check, weight ~/ divisor));
  }

  static Iterable<OrderLine> _linesOf(OrderDocument order) =>
      order.lines.where((line) => line.status.isCharged);

  static Iterable<(OrderLine, UnitId)> _unitsOf(OrderDocument order) sync* {
    for (final line in _linesOf(order)) {
      for (var unit = 0; unit < line.quantity; unit++) {
        yield (line, (lineId: line.id, unit: unit));
      }
    }
  }

  CheckDraft _put(Iterable<UnitId> units, Set<int> checks) {
    assert(
      checks.every((check) => check >= 0 && check < count),
      'A check this split does not have.',
    );
    final placed = Set<int>.unmodifiable(checks);
    return _with(on: {...on, for (final unit in units) unit: placed});
  }

  CheckDraft _with({int? count, Map<UnitId, Set<int>>? on}) => CheckDraft(
    count: count ?? this.count,
    on: on == null ? this.on : Map.unmodifiable(on),
  );
}
