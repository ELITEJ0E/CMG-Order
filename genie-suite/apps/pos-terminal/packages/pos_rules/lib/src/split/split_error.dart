import 'package:pos_rules/src/value_enum.dart';

/// Why a split was refused; each value is the code `InvalidSplit` carries.
enum SplitError implements ValueEnum {
  /// Split equally takes 2 to 6 parts; by amount and by item, at least 2.
  partsOutOfRange('split_parts_out_of_range'),

  /// A part by amount is zero or less.
  amountNotPositive('split_amount_not_positive'),

  /// The parts by amount do not add up to the total.
  amountsMismatch('split_amounts_mismatch'),

  /// The same check is named twice.
  duplicateCheck('duplicate_check'),

  /// A share names a check the split does not have.
  unknownCheck('unknown_check'),

  /// A share names a line that is not on the bill.
  unknownLine('unknown_line'),

  /// A share's weight is below 1.
  invalidShareWeight('invalid_share_weight'),

  /// A line on the bill is on no check.
  lineNotOnACheck('line_not_on_a_check'),

  /// A check holds no line.
  emptyCheck('empty_check');

  new(this.value);

  @override
  final String value;
}
