import 'package:meta/meta.dart';
import 'package:pos_rules/src/bill/bill.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/split/split_error.dart';

/// A check's share of one line, by [weight] against the line's other shares.
/// A whole line on one check is one share; a line shared by two checks equally
/// is two shares of weight 1. Weights are whole numbers, so a client shares
/// units by counting them: of a 2× line, unit 1 to check A and unit 2 shared
/// by A and B is A 3, B 1.
@immutable
final class LineShare {
  const new({required this.lineId, required this.checkId, this.weight = 1});

  final String lineId;
  final String checkId;
  final int weight;
}

/// A check's share of one bill line: its part of the line's gross, discount
/// and net.
@immutable
final class CheckLine {
  const new({
    required this.lineId,
    required this.gross,
    required this.discount,
    required this.net,
  });

  final String lineId;
  final Money gross;
  final Money discount;
  final Money net;
}

/// One check of a bill split by item, with its own discount share, service
/// charge and tax.
@immutable
final class Check {
  new({
    required this.id,
    required List<CheckLine> lines,
    required this.gross,
    required this.discount,
    required this.net,
    required this.serviceCharge,
    required this.tax,
    required this.total,
  }) : lines = List.unmodifiable(lines);

  final String id;
  final List<CheckLine> lines;
  final Money gross;
  final Money discount;
  final Money net;
  final Money serviceCharge;
  final Money tax;
  final Money total;

  /// This check's total rounded to 5 sen, for when it is paid in cash.
  RoundedCash get cash => CashRounding.toFiveSen(total);
}

/// Splits a bill three ways: equally, by amount, or by item into checks.
/// Every split adds up to exactly what it splits. Each part paid in cash is
/// rounded to 5 sen on its own ([CashRounding]), when it is paid.
///
/// Each method throws an [InvalidSplit] for a split it refuses.
abstract final class SplitCalculator {
  static const int minParts = 2;

  static const int maxEqualParts = 6;

  /// [parts] equal parts of [total]: each the even share rounded down to the
  /// sen, the last taking the sen left. Also an [InvalidAmount] for a negative
  /// total.
  static List<Money> equally(Money total, int parts) {
    if (parts < minParts || parts > maxEqualParts) {
      throw InvalidSplit(
        SplitError.partsOutOfRange,
        'Split equally takes $minParts to $maxEqualParts parts, got $parts.',
      );
    }
    total.checkNotNegative('A total to split');

    // The total is zero or more here, so `~/` rounds down as PHP's `intdiv`.
    final each = Money.sen(total.sen ~/ parts);
    return [
      for (var part = 1; part < parts; part++) each,
      total - each * (parts - 1),
    ];
  }

  /// The parts typed by amount, once they are checked: each above zero,
  /// together exactly the total.
  static List<Money> byAmount(Money total, List<Money> amounts) {
    if (amounts.length < minParts) {
      throw InvalidSplit(
        SplitError.partsOutOfRange,
        'A split by amount has at least $minParts parts, '
        'got ${amounts.length}.',
      );
    }

    for (final amount in amounts) {
      if (!amount.isPositive) {
        throw InvalidSplit(
          SplitError.amountNotPositive,
          'Each part is more than zero, got $amount.',
        );
      }
    }

    final sum = Money.sum(amounts);
    if (sum != total) {
      throw InvalidSplit(
        SplitError.amountsMismatch,
        'The parts add up to $sum, not the total of $total.',
      );
    }

    return List.unmodifiable(amounts);
  }

  /// [bill] split into the checks [checkIds] (in the order they are shown) by
  /// [shares] of its lines. Each line's discount and net go to its checks by
  /// their shares' weights (largest remainder), so an item discount follows
  /// its item and a bill discount is shared in proportion to each check's
  /// subtotal. The bill's service charge is then shared by each check's
  /// service-charged net, and its tax by each check's taxed net plus its
  /// service charge, again by largest remainder: each check's charge and tax
  /// are within a sen of its own rate times its own base, and the checks add
  /// up to the bill's service charge, tax and total exactly.
  static List<Check> byItem(
    Bill bill,
    List<String> checkIds,
    List<LineShare> shares,
  ) {
    final weights = _weightsByLine(bill, checkIds, shares);
    final count = checkIds.length;

    final lines = [for (var c = 0; c < count; c++) <CheckLine>[]];
    final gross = List.filled(count, Money.zero);
    final discount = List.filled(count, Money.zero);
    final net = List.filled(count, Money.zero);
    final serviceChargeBase = List.filled(count, Money.zero);
    final taxBase = List.filled(count, Money.zero);

    for (final line in bill.lines) {
      final lineWeights = weights[line.lineId]!;
      final discounts = line.discount.allocate(lineWeights);
      final nets = line.net.allocate(lineWeights);

      for (var c = 0; c < count; c++) {
        if (lineWeights[c] == 0) continue;

        final share = CheckLine(
          lineId: line.lineId,
          gross: discounts[c] + nets[c],
          discount: discounts[c],
          net: nets[c],
        );
        lines[c].add(share);
        gross[c] += share.gross;
        discount[c] += share.discount;
        net[c] += share.net;
        if (line.serviceCharged) serviceChargeBase[c] += share.net;
        if (line.taxed) taxBase[c] += share.net;
      }
    }

    final serviceCharges = bill.serviceCharge.allocate([
      for (final base in serviceChargeBase) base.sen,
    ]);
    final taxes = bill.tax.allocate([
      for (var c = 0; c < count; c++) (taxBase[c] + serviceCharges[c]).sen,
    ]);

    return [
      for (var c = 0; c < count; c++)
        Check(
          id: checkIds[c],
          lines: lines[c],
          gross: gross[c],
          discount: discount[c],
          net: net[c],
          serviceCharge: serviceCharges[c],
          tax: taxes[c],
          total: net[c] + serviceCharges[c] + taxes[c],
        ),
    ];
  }

  /// Each bill line's weights by check (one per check, in the checks' order,
  /// zero where it has no share), once the shares are checked.
  static Map<String, List<int>> _weightsByLine(
    Bill bill,
    List<String> checkIds,
    List<LineShare> shares,
  ) {
    if (checkIds.length < minParts) {
      throw InvalidSplit(
        SplitError.partsOutOfRange,
        'A split by item has at least $minParts checks, '
        'got ${checkIds.length}.',
      );
    }
    if (checkIds.toSet().length != checkIds.length) {
      throw const InvalidSplit(
        SplitError.duplicateCheck,
        'Each check is named once.',
      );
    }

    final checkIndex = {
      for (var c = 0; c < checkIds.length; c++) checkIds[c]: c,
    };
    final weights = {
      for (final line in bill.lines)
        line.lineId: List.filled(checkIds.length, 0),
    };
    final held = List.filled(checkIds.length, 0);

    for (final share in shares) {
      final lineWeights = weights[share.lineId];
      if (lineWeights == null) {
        throw InvalidSplit(
          SplitError.unknownLine,
          'Line ${share.lineId} is not on the bill.',
        );
      }
      final c = checkIndex[share.checkId];
      if (c == null) {
        throw InvalidSplit(
          SplitError.unknownCheck,
          "Check ${share.checkId} is not one of this split's checks.",
        );
      }
      if (share.weight < 1) {
        throw InvalidSplit(
          SplitError.invalidShareWeight,
          "A share's weight is at least 1, got ${share.weight}.",
        );
      }

      lineWeights[c] += share.weight;
      held[c]++;
    }

    for (final MapEntry(key: lineId, value: lineWeights) in weights.entries) {
      if (lineWeights.every((weight) => weight == 0)) {
        throw InvalidSplit(
          SplitError.lineNotOnACheck,
          'Line $lineId is on no check.',
        );
      }
    }
    for (var c = 0; c < checkIds.length; c++) {
      if (held[c] == 0) {
        throw InvalidSplit(
          SplitError.emptyCheck,
          'Check ${checkIds[c]} holds no line.',
        );
      }
    }

    return weights;
  }
}
