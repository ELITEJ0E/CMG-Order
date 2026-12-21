import 'package:flutter/foundation.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:terminal_api/terminal_api.dart' as api;

/// What the item options sheet is building: an item's options, its
/// quantity and its note, before it goes on the ticket (or, editing, before
/// it replaces a line). Immutable: each change answers a new draft.
///
/// The rules are `pos_rules`' ([ModifierSelection.validate] and
/// [ModifierSelection.unitPrice]); the draft adds how the sheet changes a
/// pick (the prototype's `pick-opt` and `opt-step`).
@immutable
class ItemOptionsDraft {
  const new _({
    required this.item,
    required this.groups,
    required this._picked,
    required this.quantity,
    required this.note,
    required this.atTable,
    required this.takeaway,
    this.lineId,
  });

  /// A new line of [item]: each link's defaults picked, quantity 1. On a
  /// table's ticket when [atTable].
  factory forNew(
    Catalog catalog,
    api.CatalogItemResource item, {
    bool atTable = false,
  }) {
    final groups = _groupsOf(catalog, item, atTable: atTable);
    final picked = <String, Map<String, int>>{};
    for (final link in item.modifierGroups) {
      final group = groups.where((g) => g.id == link.modifierGroupId);
      if (group.isEmpty) continue;
      for (final chosen in link.defaults) {
        if (group.first.option(chosen.optionId) == null) continue;
        picked.putIfAbsent(link.modifierGroupId, () => {})[chosen.optionId] =
            chosen.quantity;
      }
    }
    return ItemOptionsDraft._(
      item: item,
      groups: groups,
      picked: picked,
      quantity: 1,
      note: '',
      atTable: atTable,
      takeaway: false,
    );
  }

  /// [line] as it is, to edit it: its own options, quantity, note and
  /// serving option. The item is the catalogue's now; null when the
  /// catalogue no longer has it. On a table's ticket when [atTable].
  static ItemOptionsDraft? forLine(
    Catalog catalog,
    OrderLine line, {
    bool atTable = false,
  }) {
    final item = catalog.item(line.itemId);
    if (item == null) return null;
    final picked = <String, Map<String, int>>{};
    for (final option in line.options) {
      final chosen = picked.putIfAbsent(option.groupId, () => {});
      chosen[option.optionId] =
          (chosen[option.optionId] ?? 0) + option.quantity;
    }
    return ItemOptionsDraft._(
      item: item,
      groups: _groupsOf(catalog, item, atTable: atTable),
      picked: picked,
      quantity: line.quantity,
      note: line.note,
      atTable: atTable,
      takeaway: line.takeaway,
      lineId: line.id,
    );
  }

  /// The longest item note the sheet takes (the prototype's; the contract
  /// allows 200).
  static const maxNote = 100;
  static const maxQuantity = 999;

  final api.CatalogItemResource item;

  /// The item's groups as the sheet lists them: the required ones first,
  /// then by the group's slot, then in the item's own order (`ordered50`).
  final List<OptionGroup> groups;
  final Map<String, Map<String, int>> _picked;
  final int quantity;
  final String note;

  /// Whether the line is on a table's ticket: the sheet then offers the
  /// serving option and leaves out the takeaway-only groups.
  final bool atTable;

  /// The line's serving option at a table: to go, or dine-in. A takeaway
  /// order's line carries it unchanged.
  final bool takeaway;

  /// The line this draft edits; null for a new line.
  final String? lineId;

  bool get isEdit => lineId != null;

  /// How many of [optionId] are picked in [groupId].
  int count(String groupId, String optionId) =>
      _picked[groupId]?[optionId] ?? 0;

  /// How many options are picked in [groupId], counting quantities.
  int pickedIn(String groupId) =>
      _picked[groupId]?.values.fold<int>(0, (sum, n) => sum + n) ?? 0;

  /// [group] with its picks, as the sheet's heading shows it.
  GroupProgress progress(OptionGroup group) =>
      GroupProgress(group, pickedIn(group.id));

  /// Whether [optionId] can take one more: a single-choice group always
  /// (the pick replaces), a picked option or a group with room left.
  bool canAdd(String groupId, String optionId) {
    final group = _group(groupId);
    if (group == null) return false;
    if (group.max == 1) return true;
    return pickedIn(groupId) < group.max;
  }

  /// A tap on a single-choice option ([OptionGroup.max] is 1): it replaces
  /// the group's pick. Tapping the picked option again clears it, only when
  /// the group is optional.
  ItemOptionsDraft pick(String groupId, String optionId) {
    final group = _group(groupId);
    if (group == null || group.option(optionId) == null) return this;
    if (count(groupId, optionId) > 0) {
      return group.minimum == 0 ? _with(groupId, const {}) : this;
    }
    return _with(groupId, {optionId: 1});
  }

  /// A tap on an option of a group that takes more than one, without
  /// `takes_quantity`: picks it (while the group has room) or unpicks it.
  ItemOptionsDraft toggle(String groupId, String optionId) {
    if (count(groupId, optionId) > 0) return _set(groupId, optionId, 0);
    if (!canAdd(groupId, optionId)) return this;
    return _set(groupId, optionId, 1);
  }

  /// One more ([delta] 1) or one fewer (-1) of a `takes_quantity` option, as
  /// far as 0 and what the group has left.
  ItemOptionsDraft step(String groupId, String optionId, int delta) {
    final now = count(groupId, optionId);
    if (delta > 0 && !canAdd(groupId, optionId)) return this;
    final next = now + delta;
    return next < 0 ? this : _set(groupId, optionId, next);
  }

  /// The tap the sheet makes on [optionId]'s tile: [pick] in a
  /// single-choice group, [step] up on a `takes_quantity` option, else
  /// [toggle].
  ItemOptionsDraft tap(String groupId, String optionId) {
    final group = _group(groupId);
    final option = group?.option(optionId);
    if (group == null || option == null) return this;
    if (group.max == 1) return pick(groupId, optionId);
    if (option.takesQuantity) {
      return count(groupId, optionId) == 0 ? step(groupId, optionId, 1) : this;
    }
    return toggle(groupId, optionId);
  }

  ItemOptionsDraft withQuantity(int quantity) =>
      _copy(quantity: quantity.clamp(1, maxQuantity));

  ItemOptionsDraft withNote(String note) =>
      _copy(note: note.length > maxNote ? note.substring(0, maxNote) : note);

  ItemOptionsDraft withTakeaway({required bool takeaway}) =>
      _copy(takeaway: takeaway);

  /// The picks as the rules read them.
  ModifierSelection get selection => ModifierSelection([
    for (final group in groups)
      for (final option in group.resource.options)
        if (count(group.id, option.id) case final n when n > 0)
          SelectedOption(groupId: group.id, optionId: option.id, quantity: n),
  ]);

  List<ModifierGroup> get _rules => [for (final group in groups) group.rule];

  /// What breaks the item's rules: a group short of its minimum, mostly.
  List<ModifierViolation> get violations => selection.validate(_rules);

  /// The groups still short of their minimum, in the sheet's order.
  List<GroupProgress> get short => [
    for (final group in groups)
      if (progress(group) case final p when p.shortBy > 0) p,
  ];

  bool get canCommit => violations.isEmpty;

  /// One of the item with its options: the item's price and each picked
  /// option's price times its count. While a group is short the rules
  /// refuse a price, and this is the same sum of what is picked (the
  /// commit button shows it, disabled).
  Money get unitPrice {
    if (canCommit) {
      return selection.unitPrice(Money.sen(item.price), _rules);
    }
    return Money.sum([
      Money.sen(item.price),
      for (final option in soldOptions()) option.charge,
    ]);
  }

  Money get lineTotal => unitPrice * quantity;

  /// The note as a line carries it: trimmed.
  String get lineNote => note.trim();

  /// The picks as a line sells them, with the catalogue's names and prices,
  /// in the sheet's order.
  List<SoldOption> soldOptions() => [
    for (final group in groups)
      for (final option in group.resource.options)
        if (count(group.id, option.id) case final n when n > 0)
          SoldOption(
            groupId: group.id,
            optionId: option.id,
            name: option.name,
            price: Money.sen(option.price),
            quantity: n,
          ),
  ];

  OptionGroup? _group(String id) {
    for (final group in groups) {
      if (group.id == id) return group;
    }
    return null;
  }

  ItemOptionsDraft _set(String groupId, String optionId, int count) {
    final chosen = {...?_picked[groupId]};
    if (count == 0) {
      chosen.remove(optionId);
    } else {
      chosen[optionId] = count;
    }
    return _with(groupId, chosen);
  }

  ItemOptionsDraft _with(String groupId, Map<String, int> chosen) =>
      _copy(picked: {..._picked, groupId: chosen});

  ItemOptionsDraft _copy({
    Map<String, Map<String, int>>? picked,
    int? quantity,
    String? note,
    bool? takeaway,
  }) => ItemOptionsDraft._(
    item: item,
    groups: groups,
    picked: picked ?? _picked,
    quantity: quantity ?? this.quantity,
    note: note ?? this.note,
    atTable: atTable,
    takeaway: takeaway ?? this.takeaway,
    lineId: lineId,
  );

  /// [item]'s groups in the sheet's order. At a table without the
  /// takeaway-only ones (Packaging), whatever the line's serving option
  /// (slice T9d call 3).
  static List<OptionGroup> _groupsOf(
    Catalog catalog,
    api.CatalogItemResource item, {
    required bool atTable,
  }) {
    final rules = {
      for (final rule in catalog.modifierGroups(item)) rule.id: rule,
    };
    final groups = [
      for (final (index, link) in item.modifierGroups.indexed)
        if ((
              catalog.modifierGroup(link.modifierGroupId),
              rules[link.modifierGroupId],
            )
            case (final resource?, final rule?)
            when !(atTable && resource.takeawayOnly))
          OptionGroup._(resource: resource, rule: rule, position: index),
    ];
    int rank(OptionGroup group) => group.minimum > 0 ? 0 : 1;
    int compare(OptionGroup a, OptionGroup b) {
      final byRank = rank(a).compareTo(rank(b));
      if (byRank != 0) return byRank;
      final bySlot = a.resource.slot.compareTo(b.resource.slot);
      return bySlot != 0 ? bySlot : a.position.compareTo(b.position);
    }

    return groups..sort(compare);
  }
}

/// One of an item's modifier groups: the catalogue's resource (names,
/// prices, slot) and the rule `pos_rules` checks.
@immutable
class OptionGroup {
  const new _({
    required this.resource,
    required this.rule,
    required this.position,
  });

  final api.CatalogModifierGroupResource resource;
  final ModifierGroup rule;

  /// Its place in the item's own order.
  final int position;

  String get id => resource.id;
  int get max => rule.max;

  /// How many picks it needs, counting the item's `required`.
  int get minimum => rule.minimum;

  api.CatalogModifierOptionResource? option(String id) {
    for (final option in resource.options) {
      if (option.id == id) return option;
    }
    return null;
  }
}

/// A group with how many picks it has.
@immutable
class GroupProgress {
  const new(this.group, this.picked);

  final OptionGroup group;
  final int picked;

  int get minimum => group.minimum;
  int get max => group.max;
  bool get isRequired => minimum > 0;

  /// Required and met (the green "1 of 1 complete").
  bool get complete => isRequired && picked >= minimum;

  /// How many more picks it needs.
  int get shortBy => picked < minimum ? minimum - picked : 0;
}

/// The English warning for a short group, as the prototype's `why50`:
/// "Choose 1 doneness", "Choose 2 more drinks". The group's name lowered;
/// a name that starts with a number ("4 drinks included") gives its noun
/// ("drinks", "drink" for one). Other languages use a neutral pattern of
/// their own.
String chooseMoreEnglish(
  String groupName, {
  required int minimum,
  required int picked,
}) {
  final raw = groupName.toLowerCase();
  final counted = RegExp(r'^\d+\s+(.+?)(?:\s+included)?$').firstMatch(raw);
  final noun = counted?.group(1) ?? raw;
  final one = counted != null ? noun.replaceFirst(RegExp(r's$'), '') : noun;
  final many = noun.endsWith('s') ? noun : '${noun}s';
  final short = minimum - picked;
  return picked > 0
      ? 'Choose $short more ${short > 1 ? many : one}'
      : 'Choose $minimum ${minimum > 1 ? many : one}';
}
