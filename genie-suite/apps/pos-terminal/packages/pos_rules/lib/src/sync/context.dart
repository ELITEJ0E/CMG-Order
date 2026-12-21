import 'package:meta/meta.dart';
import 'package:pos_rules/src/bill/bill.dart';
import 'package:pos_rules/src/menu/modifiers.dart';
import 'package:pos_rules/src/money/money.dart';
import 'package:pos_rules/src/staff/staff.dart';
import 'package:pos_rules/src/status.dart';
import 'package:pos_rules/src/sync/documents/documents.dart';

/// What the reducers read besides the record and the command: the sending
/// device, the outlet's settings and catalogue, its staff, and what they need
/// of the outlet's other records. The keys of the sync README's "Shared
/// cases" (`terminal`, `settings`, `items` with their `modifier_groups`,
/// `discounts`, `tender_options`, `staff`, `orders`, `tables`,
/// `business_days`, `drawers`, `clock_entries`, `cdp`, `tax_invoices`), as
/// plain data: the app loads it
/// before it applies a command, and the reducers read it synchronously.
///
/// The backend answers the same questions from its database
/// (`App\Sync\DatabaseContext`), the shared cases from their `context`.
@immutable
final class ReducerContext {
  new({
    required this.terminal,
    this.settings,
    List<CatalogItem> items = const [],
    List<CatalogDiscount> discounts = const [],
    List<CatalogTenderOption> tenderOptions = const [],
    List<SyncStaffMember> staff = const [],
    List<OutletOrder> orders = const [],
    List<FloorTable> tables = const [],
    List<OutletBusinessDay> businessDays = const [],
    List<OutletDrawer> drawers = const [],
    List<OutletClockEntry> clockEntries = const [],
    this.membersOffered = false,
    this.taxInvoicesOffered = false,
    this.practice = false,
  }) : items = List.unmodifiable(items),
       discounts = List.unmodifiable(discounts),
       tenderOptions = List.unmodifiable(tenderOptions),
       staff = List.unmodifiable(staff),
       orders = List.unmodifiable(orders),
       tables = List.unmodifiable(tables),
       businessDays = List.unmodifiable(businessDays),
       drawers = List.unmodifiable(drawers),
       clockEntries = List.unmodifiable(clockEntries);

  /// Whether the Tenant has the CDP (the cases' `cdp`): member commands are
  /// refused without it (`members_not_offered`).
  final bool membersOffered;

  /// Whether the outlet issues full tax invoices: it has a supplier with
  /// e-invoicing on (B14a; `GET /device`'s `tax_invoices`, the cases'
  /// `tax_invoices`). `TaxInvoiceRequested` is refused without it
  /// (`tax_invoices_not_offered`).
  final bool taxInvoicesOffered;

  /// Whether the commands are practice (T16): applied by the tablet's
  /// practice store to its own orders, never sent. The order reducer then
  /// takes only orders of the terminal's open training session. False on
  /// the server, in the outbox and in the folds, which refuse them.
  final bool practice;

  /// The device sending the commands.
  final Terminal terminal;

  /// The outlet's settings: the order reducer needs them, the business day's
  /// does not.
  final OutletSettings? settings;

  /// The server's catalogue now, active or not, each item with its modifier
  /// groups.
  final List<CatalogItem> items;
  final List<CatalogDiscount> discounts;

  /// The Tenant's tender options (card types and e-wallets), active or not,
  /// each with whether the device's outlet offers it (B4b).
  final List<CatalogTenderOption> tenderOptions;

  /// The Tenant's staff, active or not.
  final List<SyncStaffMember> staff;

  /// The numbers the counter's other orders have on each business day, and
  /// the receipt tokens other orders have.
  final List<OutletOrder> orders;

  /// The outlet's floor: its tables, active or not.
  final List<FloorTable> tables;

  /// The outlet's business days; a date not listed was never opened.
  final List<OutletBusinessDay> businessDays;

  /// The outlet's drawer sessions, for a counter's open one.
  final List<OutletDrawer> drawers;

  /// The outlet's clock entries, for a staff member's open one.
  final List<OutletClockEntry> clockEntries;

  /// This context with what is given in place of its own.
  ReducerContext copyWith({
    Terminal? terminal,
    List<OutletOrder>? orders,
    List<OutletBusinessDay>? businessDays,
    List<OutletDrawer>? drawers,
    List<OutletClockEntry>? clockEntries,
  }) => ReducerContext(
    terminal: terminal ?? this.terminal,
    settings: settings,
    items: items,
    discounts: discounts,
    tenderOptions: tenderOptions,
    staff: staff,
    orders: orders ?? this.orders,
    tables: tables,
    businessDays: businessDays ?? this.businessDays,
    drawers: drawers ?? this.drawers,
    clockEntries: clockEntries ?? this.clockEntries,
    membersOffered: membersOffered,
    taxInvoicesOffered: taxInvoicesOffered,
    practice: practice,
  );

  /// [settings], which the order reducer needs: a [StateError] without them.
  OutletSettings get outletSettings =>
      settings ??
      (throw StateError("The order reducer needs the outlet's settings."));

  /// The Tenant's staff member with the ID, active or not.
  SyncStaffMember? staffMember(String id) =>
      _first(staff, (each) => each.id == id);

  /// The Tenant's item with the ID, active or not.
  CatalogItem? item(String id) => _first(items, (item) => item.id == id);

  /// The Tenant's discount with the ID, active or not.
  CatalogDiscount? discount(String id) =>
      _first(discounts, (discount) => discount.id == id);

  /// The Tenant's tender option with the [code] (a payment's `provider`),
  /// active or not, with whether the outlet offers it.
  CatalogTenderOption? tenderOption(String code) =>
      _first(tenderOptions, (option) => option.code == code);

  /// The ID of another order of the counter and business day with the
  /// number, if any.
  String? orderNumbered(
    String counterId,
    String businessDate,
    int number,
    String exceptOrderId,
  ) => _first(
    orders,
    (order) =>
        order.counterId == counterId &&
        order.businessDate == businessDate &&
        order.number == number &&
        order.id != exceptOrderId,
  )?.id;

  /// Whether another order or one of its payments has the e-receipt token.
  bool receiptTokenTaken(String token, String exceptOrderId) => orders.any(
    (order) =>
        order.id != exceptOrderId &&
        (order.receiptToken == token ||
            order.paymentReceiptTokens.contains(token)),
  );

  /// The outlet's table with the ID, active or not.
  FloorTable? table(String id) => _first(tables, (table) => table.id == id);

  /// The ID of another open order on the table, if any (two devices can seat
  /// one table offline: both are kept).
  String? tableTaken(String tableId, String exceptOrderId) => _first(
    orders,
    (order) =>
        order.tableId == tableId &&
        order.status == OrderStatus.open &&
        order.id != exceptOrderId,
  )?.id;

  /// Whether the outlet's business day of the date is closed; false while
  /// open or not opened.
  bool dayClosed(String businessDate) =>
      _first(businessDays, (day) => day.businessDate == businessDate)?.status ==
      BusinessDayStatus.closed;

  /// The latest business date before [businessDate] whose day the outlet has
  /// open, if any.
  String? openDayBefore(String businessDate) {
    String? latest;
    for (final day in businessDays) {
      if (day.status == BusinessDayStatus.open &&
          day.businessDate.compareTo(businessDate) < 0 &&
          (latest == null || day.businessDate.compareTo(latest) > 0)) {
        latest = day.businessDate;
      }
    }
    return latest;
  }

  /// The ID of the counter's open drawer session, if any.
  String? openDrawer(String counterId) => _first(
    drawers,
    (drawer) =>
        drawer.counterId == counterId && drawer.status == DrawerStatus.open,
  )?.id;

  /// The ID of the staff member's open clock entry at the outlet, other than
  /// [exceptId], if any.
  String? openClockEntry(String staffId, String exceptId) => _first(
    clockEntries,
    (entry) =>
        entry.staffId == staffId && !entry.clockedOut && entry.id != exceptId,
  )?.id;

  static T? _first<T>(List<T> list, bool Function(T each) test) {
    for (final each in list) {
      if (test(each)) return each;
    }
    return null;
  }
}

/// The device a command comes from: itself, its outlet, the counter it is
/// paired to (whose number is in its order numbers), and its open training
/// session, if any (B15): commands are applied in the device's sequence
/// order, so this is the device's own mode at each command.
@immutable
final class Terminal {
  const new({
    required this.deviceId,
    required this.outletId,
    required this.counterId,
    required this.counterNumber,
    this.trainingSessionId,
  });

  final String deviceId;
  final String outletId;
  final String counterId;
  final int counterNumber;

  /// The device's open training session (the cases'
  /// `terminal.training_session_id`); null when it is not in training mode.
  final String? trainingSessionId;

  /// Whether the device is in training mode.
  bool get inTraining => trainingSessionId != null;

  /// This terminal in the mode of [trainingSessionId] (null: not training).
  Terminal inSession(String? trainingSessionId) => Terminal(
    deviceId: deviceId,
    outletId: outletId,
    counterId: counterId,
    counterNumber: counterNumber,
    trainingSessionId: trainingSessionId,
  );
}

/// A card type or e-wallet the Tenant offers as a tile (B4b): its [code], a
/// payment's `provider`; its [tender] (card or e-wallet); its [name], what
/// the till showed; whether it is still in use ([active]); and whether the
/// device's outlet offers it ([offered]).
@immutable
final class CatalogTenderOption {
  const new({
    required this.code,
    required this.tender,
    required this.name,
    this.active = true,
    this.offered = true,
  });

  /// The longest name, as the backend's `CatalogTenderOption::MAX_NAME`.
  static const int maxName = 50;

  final String code;
  final Tender tender;
  final String name;
  final bool active;
  final bool offered;
}

/// The outlet's settings the reducers read: its charges, its order number
/// prefix, whether cash rounds to 5 sen, and its time zone (IANA, as
/// `Asia/Kuala_Lumpur`: a discount's days are the outlet's).
@immutable
final class OutletSettings {
  const new({
    required this.charges,
    required this.orderNumberPrefix,
    required this.cashRounding,
    required this.timezone,
  });

  final Charges charges;

  /// "T" of T1-0421.
  final String orderNumberPrefix;
  final bool cashRounding;
  final String timezone;
}

/// An item as the server's catalogue has it now, to check a line sold from a
/// device's copy: its price, whether it is still on the menu ([active]) and on
/// the POS at the outlet ([available]), and its modifier groups as it offers
/// them (each with its active options, and whether the item requires it).
@immutable
final class CatalogItem {
  new({
    required this.id,
    required this.price,
    List<ModifierGroup> modifierGroups = const [],
    this.active = true,
    this.available = true,
  }) : modifierGroups = List.unmodifiable(modifierGroups);

  final String id;
  final Money price;
  final List<ModifierGroup> modifierGroups;
  final bool active;
  final bool available;

  /// The catalogue's price of the option in the item's group; null when the
  /// item has no such group or the group no such option. The first group with
  /// the ID answers, as the backend's `CatalogItem::optionPrice`.
  Money? optionPrice(String groupId, String optionId) {
    for (final group in modifierGroups) {
      if (group.id == groupId) return group.option(optionId)?.price;
    }
    return null;
  }
}

/// A discount as the server's catalogue has it now, to check one a device
/// applied from its copy: its terms, the permission it needs a manager's
/// approval for, the days it is offered on (ISO 1–7; empty for every day),
/// and whether it is still active.
@immutable
final class CatalogDiscount {
  new({
    required this.id,
    required this.terms,
    this.requiresPermission,
    List<int> days = const [],
    this.active = true,
  }) : days = List.unmodifiable(days);

  final String id;
  final DiscountTerms terms;
  final Permission? requiresPermission;
  final List<int> days;
  final bool active;

  /// Whether it is offered on [day] (ISO 1–7, the outlet's day).
  bool isOfferedOn(int day) => days.isEmpty || days.contains(day);
}

/// A staff member as a command's checks need them: their role (for
/// approvals), whether they are still active, and whether they work at the
/// device's outlet.
@immutable
final class SyncStaffMember {
  const new({
    required this.id,
    required this.role,
    this.active = true,
    this.worksAtOutlet = true,
  });

  final String id;
  final Role role;
  final bool active;
  final bool worksAtOutlet;
}

/// Another order of the outlet, for its number and its receipt token.
@immutable
final class OutletOrder {
  const new({
    required this.id,
    required this.counterId,
    required this.businessDate,
    required this.number,
    this.receiptToken,
    this.paymentReceiptTokens = const [],
    this.tableId,
    this.status = OrderStatus.open,
  });

  final String id;
  final String counterId;
  final String businessDate;
  final int number;
  final String? receiptToken;

  /// The e-receipt tokens its payments have (B10).
  final List<String> paymentReceiptTokens;

  /// The table it is at, if any, and its status (for the tables it holds).
  final String? tableId;
  final OrderStatus status;
}

/// A table of the outlet's floor (B9), as the reducers see it.
@immutable
final class FloorTable {
  const new({
    required this.id,
    required this.name,
    required this.seats,
    required this.active,
  });

  final String id;
  final String name;
  final int seats;
  final bool active;
}

/// One of the outlet's business days: its date and whether it is open or
/// closed.
@immutable
final class OutletBusinessDay {
  const new(this.businessDate, this.status);

  final String businessDate;
  final BusinessDayStatus status;
}

/// One of the outlet's drawer sessions: its counter and whether it is open.
@immutable
final class OutletDrawer {
  const new({required this.id, required this.counterId, required this.status});

  final String id;
  final String counterId;
  final DrawerStatus status;
}

/// One of the outlet's clock entries: whose, and whether it is closed.
@immutable
final class OutletClockEntry {
  const new({
    required this.id,
    required this.staffId,
    required this.clockedOut,
  });

  final String id;
  final String staffId;
  final bool clockedOut;
}
