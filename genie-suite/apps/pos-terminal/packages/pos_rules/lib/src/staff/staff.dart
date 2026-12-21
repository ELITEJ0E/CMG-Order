import 'package:bcrypt/bcrypt.dart';
import 'package:meta/meta.dart';
import 'package:pos_rules/src/rule_violation.dart';
import 'package:pos_rules/src/staff/pin_error.dart';
import 'package:pos_rules/src/value_enum.dart';

/// What a cashier needs a manager's PIN for: every action the prototype sends
/// through its approval dialog. A role that can do one does it on its own and
/// approves it for others ([Role.can]). Whether the action also needs a
/// reason is the action's own rule.
enum Permission implements ValueEnum {
  /// Void a line already sent to the kitchen. An unsent line is deleted
  /// freely.
  voidSentLine('void_sent_line'),

  /// Void an unpaid order from the order history.
  voidUnpaidOrder('void_unpaid_order'),

  /// Refund a paid order, or one paid part of a split.
  refund('refund'),

  /// Change a line on an order with a part already paid.
  changePartPaidOrder('change_part_paid_order'),

  /// Open the cash drawer with no sale.
  openDrawer('open_drawer'),

  /// Take cash out of the drawer.
  cashPickup('cash_pickup'),

  /// Add float to the drawer.
  addFloat('add_float'),

  /// Count and close the drawer; a variance also needs a reason.
  closeDrawer('close_drawer'),

  /// Apply a discount the catalogue marks as needing a manager.
  applyManagerDiscount('apply_manager_discount'),

  /// Give a staff member their staff meal.
  staffMeal('staff_meal'),

  /// Issue a full tax invoice.
  issueTaxInvoice('issue_tax_invoice'),

  /// Turn training mode on. Ending it needs no one.
  startTrainingMode('start_training_mode'),

  /// Open Counter & modes (the prototype's Manager tools).
  openCounterSettings('open_counter_settings'),

  /// Edit the floor plan.
  editFloorPlan('edit_floor_plan'),

  /// Open the business day once the last one is closed.
  openBusinessDay('open_business_day'),

  /// Close a business day: today's, or an overdue one from Lock.
  closeBusinessDay('close_business_day');

  new(this.value);

  @override
  final String value;
}

/// A POS staff member's role. The managers can do every gated action and
/// approve it for others; everyone else needs a manager's PIN for every
/// [Permission].
enum Role implements ValueEnum {
  cashier('cashier'),
  kitchenCrew('kitchen_crew'),
  assistantManager('assistant_manager'),
  outletManager('outlet_manager');

  new(this.value);

  @override
  final String value;

  /// Whether the role may do [permission] on its own, and approve it for
  /// someone else.
  ///
  /// No role is split finer than manager or not yet; the backend's rule takes
  /// the permission too, so the call sites stay right when one is.
  bool can(Permission permission) => isManager;

  /// Whether the role approves gated actions.
  bool get isManager => switch (this) {
    assistantManager || outletManager => true,
    cashier || kitchenCrew => false,
  };

  /// Every permission the role has, in [Permission]'s order.
  List<Permission> get permissions =>
      Permission.values.where(can).toList(growable: false);
}

/// A staff member's PIN: exactly 6 ASCII digits, neither one digit six times
/// nor a straight run up or down (no wrapping past 9). It signs a staff member
/// in on a paired device and attributes what they do there; the device token
/// is the real credential (ADR-050).
@immutable
final class Pin {
  const new _(this.digits);

  /// [pin] as a PIN, or an [InvalidPin] saying which rule it breaks.
  factory parse(String pin) {
    final error = validate(pin);
    if (error != null) throw InvalidPin(error);
    return Pin._(pin);
  }

  static const int length = 6;

  static final RegExp _sixDigits = RegExp(r'^[0-9]{6}$');

  /// The rule [pin] breaks, or null when it is a valid PIN: for a PIN pad
  /// that checks as the staff member types.
  static PinError? validate(String pin) {
    if (!_sixDigits.hasMatch(pin)) return PinError.notSixDigits;

    final steps = {
      for (var i = 0; i < length - 1; i++)
        pin.codeUnitAt(i + 1) - pin.codeUnitAt(i),
    };
    if (steps.length == 1) {
      return switch (steps.single) {
        0 => PinError.allSameDigit,
        1 || -1 => PinError.sequential,
        _ => null,
      };
    }
    return null;
  }

  final String digits;

  @override
  bool operator ==(Object other) => other is Pin && other.digits == digits;

  @override
  int get hashCode => digits.hashCode;

  /// Never the digits.
  @override
  String toString() => 'Pin(******)';
}

/// A PIN's hash, as the backend stores and serves it (`GET staff`'s
/// `pin_hash`): bcrypt at cost [cost] in the [prefix] form.
abstract final class PinHash {
  static const int cost = 10;

  static const String prefix = r'$2b$';

  /// Whether [pin] (anything typed) matches [hash]. Never throws: a hash that
  /// is not a bcrypt hash (`$2a$`, `$2b$` or `$2y$`, cost 4 to 31) matches
  /// nothing, as with `password_verify`.
  ///
  /// Only six ASCII digits are hashed: anything else cannot be the PIN of a
  /// hash the backend made (it hashes valid PINs only), so it is refused at
  /// once rather than after a bcrypt round. That also steps around the two
  /// places the bcrypt package and PHP's `password_verify` differ, both
  /// outside PINs: past 72 bytes (the package throws, PHP truncates) and at a
  /// NUL character (PHP stops there).
  ///
  /// A check costs a bcrypt at cost 10 (tens of milliseconds to a few hundred
  /// on a tablet): call it off the UI isolate.
  static bool check(String pin, String hash) {
    if (!Pin._sixDigits.hasMatch(pin) || !_bcrypt.hasMatch(hash)) {
      return false;
    }
    return BCrypt.checkpw(pin, hash);
  }

  /// A bcrypt hash the package reads without throwing: version, cost 4 to 31
  /// (what it and PHP accept), then 22 characters of salt and 31 of hash.
  static final RegExp _bcrypt = RegExp(
    r'^\$2[aby]\$(0[4-9]|[12][0-9]|3[01])\$[./A-Za-z0-9]{53}$',
  );
}
