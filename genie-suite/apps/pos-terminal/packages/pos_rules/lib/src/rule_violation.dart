import 'package:pos_rules/src/menu/modifiers.dart';
import 'package:pos_rules/src/split/split_error.dart';
import 'package:pos_rules/src/staff/pin_error.dart';
import 'package:pos_rules/src/value_enum.dart';

/// A broken POS rule. Each kind has a stable snake_case [code]: the backend's
/// `App\Domain\RuleViolation::errorCode()`, the APIs' problem codes and the
/// `error` of the shared rule cases, so the app and the server refuse the same
/// input with the same code.
///
/// Sealed: a `switch` over a violation names every kind there is.
sealed class RuleViolation implements Exception {
  const new(this.message);

  /// What went wrong, in English, for logs and developers (not for the screen:
  /// the app words each [code] itself).
  final String message;

  /// The stable code (the README of the shared cases lists them all).
  String get code;

  @override
  String toString() => 'RuleViolation($code): $message';
}

/// A line or option quantity below 1.
final class InvalidQuantity extends RuleViolation {
  new(String what, int quantity) : super('$what is at least 1, got $quantity.');

  @override
  String get code => 'invalid_quantity';
}

/// An amount that must not be negative (a price, a discount, a cap, a total to
/// split) was.
final class InvalidAmount extends RuleViolation {
  new(String what, int sen) : super('$what cannot be negative, got $sen sen.');

  @override
  String get code => 'invalid_amount';
}

/// A rate outside 0–10000 basis points.
final class InvalidRate extends RuleViolation {
  new(int basisPoints)
    : super(
        'A rate is 0 to 10000 basis points (0 to 100 %), got $basisPoints.',
      );

  @override
  String get code => 'invalid_rate';
}

/// Allocating over no weights, a negative weight, or only zero weights.
final class InvalidAllocation extends RuleViolation {
  const new noWeights()
    : super('An amount is allocated over at least one weight.');

  new negativeWeight(int weight)
    : super('Allocation weights cannot be negative, got $weight.');

  new allWeightsZero(int sen)
    : super('$sen sen cannot be allocated when every weight is zero.');

  @override
  String get code => 'invalid_allocation';
}

/// A modifier group whose own limits cannot be met (catalogue data, not a
/// cashier's choice): min above max, or max below 1.
final class InvalidModifierGroup extends RuleViolation {
  new(String groupId, int min, int max)
    : super(
        'Modifier group $groupId needs 0 <= min <= max and max >= 1, '
        'got min $min, max $max.',
      );

  @override
  String get code => 'invalid_modifier_group';
}

/// A selection priced before it was valid. [violations] says what is wrong,
/// to show field by field.
final class InvalidModifierSelection extends RuleViolation {
  new(List<ModifierViolation> violations)
    : violations = List.unmodifiable(violations),
      super(
        'The options chosen are not valid: '
        '${violations.map((v) => '${v.code.value} (${v.groupId})').join(', ')}'
        '.',
      );

  final List<ModifierViolation> violations;

  @override
  String get code => 'invalid_modifier_selection';
}

/// Merging lines that are not the same unsent line.
final class LinesCannotMerge extends RuleViolation {
  new({required String intoLineId, required String otherLineId})
    : super(
        'Line $otherLineId cannot merge into line $intoLineId: only unsent '
        'lines that are the same merge.',
      );

  @override
  String get code => 'lines_cannot_merge';
}

/// A second bill discount on one order.
final class TooManyBillDiscounts extends RuleViolation {
  new(List<String> discountIds)
    : super('An order takes one bill discount, got ${discountIds.join(', ')}.');

  @override
  String get code => 'one_bill_discount_per_order';
}

/// The same discount twice on one order.
final class DiscountAppliedTwice extends RuleViolation {
  new(String discountId)
    : super('Discount $discountId is applied to the order once.');

  @override
  String get code => 'discount_applied_twice';
}

/// An item discount pinned to a line of another category.
final class DiscountNotEligible extends RuleViolation {
  new({
    required String discountId,
    required String? discountCategoryId,
    required String lineId,
    required String lineCategoryId,
  }) : super(
         'Discount $discountId is for category $discountCategoryId; '
         'line $lineId is $lineCategoryId.',
       );

  @override
  String get code => 'discount_not_eligible';
}

/// A split the rules refuse; [error] says why, and is the [code].
final class InvalidSplit extends RuleViolation {
  const new(this.error, super.message);

  final SplitError error;

  @override
  String get code => error.value;
}

/// A move a status machine does not allow (staying put included).
final class IllegalTransition extends RuleViolation {
  new(this.from, this.to)
    : super('Cannot go from ${from.value} to ${to.value}.');

  final ValueEnum from;
  final ValueEnum to;

  @override
  String get code => 'illegal_transition';
}

/// A PIN the rules refuse; [error] says why, and is the [code].
final class InvalidPin extends RuleViolation {
  new(this.error) : super(error.message);

  final PinError error;

  @override
  String get code => error.value;
}
