import 'package:meta/meta.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/value_enum.dart';

/// One choice in a modifier group, at its [price] on top of the item's. One
/// that [takesQuantity] can be chosen more than once (2× Truffle Mayo); the
/// group's min and max count the quantities.
@immutable
final class ModifierOption {
  /// An [InvalidAmount] when [price] is negative.
  new({required this.id, required this.price, this.takesQuantity = false}) {
    price.checkNotNegative('An option price');
  }

  final String id;
  final Money price;
  final bool takesQuantity;
}

/// A modifier group as an item offers it: how many choices it takes ([min]
/// and [max], counting quantities) and whether the item requires it. The
/// item's link can make an optional group required, so a required group with
/// min 0 still needs one choice.
@immutable
final class ModifierGroup {
  /// An [InvalidModifierGroup] unless 0 <= [min] <= [max] and [max] >= 1. An
  /// option id listed twice keeps its first place and its last definition.
  new({
    required this.id,
    required this.min,
    required this.max,
    required this.isRequired,
    required List<ModifierOption> options,
  }) : options = Map.unmodifiable({
         for (final option in options) option.id: option,
       }) {
    if (min < 0 || max < 1 || min > max) {
      throw InvalidModifierGroup(id, min, max);
    }
  }

  final String id;
  final int min;
  final int max;
  final bool isRequired;

  /// The options by id, in the group's order.
  final Map<String, ModifierOption> options;

  /// The fewest choices the group takes: its min, or one when the item
  /// requires it.
  int get minimum => isRequired && min < 1 ? 1 : min;

  ModifierOption? option(String id) => options[id];
}

/// An option the cashier chose for a line, by its group and id, and how many
/// of it.
@immutable
final class SelectedOption {
  /// An [InvalidQuantity] when [quantity] is below 1.
  new({required this.groupId, required this.optionId, this.quantity = 1}) {
    if (quantity < 1) throw InvalidQuantity('An option quantity', quantity);
  }

  final String groupId;
  final String optionId;
  final int quantity;

  @override
  bool operator ==(Object other) =>
      other is SelectedOption &&
      other.groupId == groupId &&
      other.optionId == optionId &&
      other.quantity == quantity;

  @override
  int get hashCode => Object.hash(groupId, optionId, quantity);

  @override
  String toString() => 'SelectedOption($groupId, $optionId, $quantity)';
}

/// What can be wrong with a selection.
enum ModifierViolationCode implements ValueEnum {
  /// A group the item requires has nothing chosen.
  requiredGroupMissing('required_group_missing'),

  /// A group has some choices, but fewer than its minimum.
  underMin('under_min'),

  /// A group has more choices (quantities counted) than its max.
  overMax('over_max'),

  /// The item offers no such group.
  unknownGroup('unknown_group'),

  /// The group has no such option.
  unknownOption('unknown_option'),

  /// An option chosen more than once does not take a quantity.
  quantityNotAllowed('quantity_not_allowed');

  new(this.value);

  @override
  final String value;
}

/// One thing wrong with a selection, by group (and option, when one option is
/// the problem).
@immutable
final class ModifierViolation {
  const new(this.code, this.groupId, [this.optionId]);

  final ModifierViolationCode code;
  final String groupId;
  final String? optionId;

  @override
  bool operator ==(Object other) =>
      other is ModifierViolation &&
      other.code == code &&
      other.groupId == groupId &&
      other.optionId == optionId;

  @override
  int get hashCode => Object.hash(code, groupId, optionId);

  @override
  String toString() =>
      'ModifierViolation(${code.value}, $groupId'
      '${optionId == null ? '' : ', $optionId'})';
}

/// The options chosen for one line. An option listed twice counts as its
/// quantities added, as the prototype's stepper stores a quantity as repeats.
@immutable
final class ModifierSelection {
  new([List<SelectedOption> options = const []])
    : options = List.unmodifiable(options);

  final List<SelectedOption> options;

  /// What is wrong with this selection for an item offering [groups]: first
  /// each unknown or over-counted option, in the order chosen, then each group
  /// short of its minimum or over its max, in the groups' order. Empty when
  /// valid.
  List<ModifierViolation> validate(List<ModifierGroup> groups) {
    final byId = {for (final group in groups) group.id: group};
    final violations = <ModifierViolation>[];
    final counted = <String, int>{};

    for (final MapEntry(key: groupId, value: chosen) in quantities.entries) {
      final group = byId[groupId];
      for (final MapEntry(key: optionId, value: quantity) in chosen.entries) {
        if (group == null) {
          violations.add(
            ModifierViolation(
              ModifierViolationCode.unknownGroup,
              groupId,
              optionId,
            ),
          );
          continue;
        }

        final option = group.option(optionId);
        if (option == null) {
          violations.add(
            ModifierViolation(
              ModifierViolationCode.unknownOption,
              group.id,
              optionId,
            ),
          );
          continue;
        }

        if (quantity > 1 && !option.takesQuantity) {
          violations.add(
            ModifierViolation(
              ModifierViolationCode.quantityNotAllowed,
              group.id,
              optionId,
            ),
          );
        }

        counted[group.id] = (counted[group.id] ?? 0) + quantity;
      }
    }

    for (final group in groups) {
      final count = counted[group.id] ?? 0;
      if (count == 0 && group.minimum > 0) {
        violations.add(
          ModifierViolation(
            ModifierViolationCode.requiredGroupMissing,
            group.id,
          ),
        );
      } else if (count < group.minimum) {
        violations.add(
          ModifierViolation(ModifierViolationCode.underMin, group.id),
        );
      }

      if (count > group.max) {
        violations.add(
          ModifierViolation(ModifierViolationCode.overMax, group.id),
        );
      }
    }

    return violations;
  }

  /// A line's unit price: [itemPrice] plus each chosen option's price times
  /// its quantity. An [InvalidModifierSelection] when the selection is not
  /// valid for [groups]; then an [InvalidAmount] when [itemPrice] is negative.
  Money unitPrice(Money itemPrice, List<ModifierGroup> groups) {
    final violations = validate(groups);
    if (violations.isNotEmpty) throw InvalidModifierSelection(violations);

    itemPrice.checkNotNegative('An item price');

    final byId = {for (final group in groups) group.id: group};
    var price = itemPrice;
    for (final MapEntry(key: groupId, value: chosen) in quantities.entries) {
      for (final MapEntry(key: optionId, value: quantity) in chosen.entries) {
        price += byId[groupId]!.option(optionId)!.price * quantity;
      }
    }
    return price;
  }

  /// Quantities by group and option, repeats added, in the order first chosen.
  Map<String, Map<String, int>> get quantities {
    final quantities = <String, Map<String, int>>{};
    for (final option in options) {
      final chosen = quantities.putIfAbsent(option.groupId, () => {});
      chosen[option.optionId] =
          (chosen[option.optionId] ?? 0) + option.quantity;
    }
    return quantities;
  }
}
