import 'dart:math';
import 'dart:ui';

import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_fixtures.dart';

/// The floor plan's draft (slice T9g): each edit, its refusals, Undo, and
/// what Save sends.
void main() {
  const square = api.TableShapeValue.square;
  const circle = api.TableShapeValue.circle;
  const long = api.TableShapeValue.long;

  final catalog = floorCatalog();
  final hall = catalog.areas.first.id;
  final outdoor = catalog.areas[1].id;
  const id = tableIdOf;

  FloorDraft open({Set<String> locked = const {}, String? area}) =>
      FloorDraft.fromCatalog(
        catalog.areas,
        areaId: area ?? hall,
        locked: locked.map(id).toSet(),
      );

  FloorDraft picked(String name, {FloorDraft? of}) =>
      (of ?? open()).pickOne(id(name)).draft;

  group('fromCatalog', () {
    test("the catalogue's areas and tables in order, nothing picked", () {
      final draft = open(locked: {'T3'});
      expect(draft.areas.map((a) => a.name), [
        'Main Hall',
        'Outdoor',
        'Private Room',
      ]);
      expect(draft.areas.first.key, hall);
      expect(draft.shown.map((t) => t.name), [
        for (var i = 1; i <= 12; i++) 'T$i',
      ]);
      expect(
        draft.table(id('T5'))!.rect,
        const Rect.fromLTWH(672, 48, 136, 136),
      );
      expect(draft.isLocked(id('T3')), isTrue);
      expect(draft.isLocked(id('T5')), isFalse);
      expect(draft.pick, const NoPick());
      expect(draft.canUndo, isFalse);
      expect(draft.changed, isFalse);
      expect(draft.problems(), isEmpty);
    });

    test('an area not in the catalogue opens the first', () {
      expect(open(area: 'gone').area, hall);
      expect(open(area: outdoor).area, outdoor);
    });
  });

  group('adding', () {
    test('a tap: the clear spot nearest, named and picked (b14)', () {
      final (:draft, :outcome) = open().addNear(circle, 532.4, 318.3);
      final added = draft.one!;
      expect(outcome, const TableAdded('T13'));
      expect((added.name, added.seats, added.x, added.y), ('T13', 4, 312, 384));
      expect(added.id, isNull);
      expect(added.areaKey, hall);
      expect(draft.canUndo, isTrue);
      expect(draft.changed, isTrue);
    });

    test('each shape brings its seats', () {
      expect(open().addNear(square, 500, 600).draft.one!.seats, 2);
      expect(open().addNear(long, 500, 600).draft.one!.seats, 6);
    });

    test('a drop lands where it is, or is refused', () {
      final dropped = open().dropAt(long, 360, 408);
      expect(dropped.outcome, const TableAdded('T13'));
      expect(dropped.draft.one!.rect, const Rect.fromLTWH(360, 408, 176, 104));
      final draft = open();
      for (final (x, y) in [(672, 48), (0, 408), (1440, 408)]) {
        final refused = draft.dropAt(long, x, y);
        expect(refused.outcome, const DropOverlaps());
        expect(refused.draft, same(draft));
      }
    });

    test('no room left', () {
      var draft = open();
      while (true) {
        final next = draft.addNear(square, 800, 550);
        if (next.outcome is NoRoom) {
          expect(next.draft, same(draft));
          break;
        }
        draft = next.draft;
      }
      expect(draft.shown.length, greaterThan(40));
      expect(draft.problems(), isEmpty);
      expect(draft.pickMany([id('T1')]).duplicate().outcome, const NoRoom());
    });
  });

  group('nextName', () {
    test('one more than the highest, deleted tables counted', () {
      expect(open().nextName(), 'T13');
      expect(picked('T12').delete().draft.nextName(), 'T13');
    });

    test('past a table renamed to it, whatever its case', () {
      expect(picked('T1').rename('t13').draft.nextName(), 'T14');
    });
  });

  group('picking', () {
    test('a locked table is refused and the pick stays', () {
      final draft = picked('T5', of: open(locked: {'T3'}));
      final tapped = draft.pickOne(id('T3'));
      expect(tapped.outcome, const TableLocked('T3'));
      expect(tapped.draft.pick, OnePick(id('T5')));
    });

    test('a box leaves locked ones out: none, one or a group', () {
      final draft = open(locked: {'T12'});
      FloorPick pick(List<String> names) => draft.pickMany(names.map(id)).pick;
      expect(pick(['T12']), const NoPick());
      expect(pick(['T12', 'T11']), OnePick(id('T11')));
      expect(
        pick(['T5', 'T10', 'T11', 'T12']),
        GroupPick([id('T5'), id('T10'), id('T11')]),
      );
      expect(picked('T5').clearPick().pick, const NoPick());
      expect(draft.pickMany(['T5'].map(id)).canUndo, isFalse);
    });

    test('a table that gets an order is let go', () {
      final draft = open().pickMany(['T5', 'T10'].map(id));
      expect(draft.withLocked({id('T5')}).pick, OnePick(id('T10')));
      expect(draft.withLocked({id('T5'), id('T10')}).pick, const NoPick());
    });
  });

  group('moveBy', () {
    test('one table, and it is picked', () {
      final (:draft, :outcome) = open().moveBy([id('T5')], 0, 336);
      expect(outcome, isNull);
      expect(draft.one!.rect.topLeft, const Offset(672, 384));
      expect(draft.canUndo, isTrue);
    });

    test('a group keeps its shape and stays picked', () {
      final keys = ['T10', 'T11'].map(id).toList();
      final draft = open().pickMany(keys).moveBy(keys, 24, 360).draft;
      expect(draft.table(id('T10'))!.rect.topLeft, const Offset(864, 408));
      expect(draft.table(id('T11'))!.rect.topLeft, const Offset(696, 576));
      expect(draft.pick, GroupPick(keys));
    });

    test('a group may pass over its own tables', () {
      // T11 lands where T5 was.
      final keys = ['T5', 'T11'].map(id).toList();
      final result = open().moveBy(keys, 0, 24);
      expect(result.outcome, isNull);
      expect(result.draft.problems(), isEmpty);
    });

    test('refused over another table, or off the board', () {
      final draft = open();
      final over = draft.moveBy([id('T5')], -168, 0);
      expect(over.outcome, const WouldOverlap('T5'));
      expect(over.draft, same(draft));
      expect(
        draft.moveBy(['T1', 'T7'].map(id), -48, 0).outcome,
        const WouldOverlap(null),
      );
    });

    test('nowhere is no step; a locked table stays', () {
      expect(open().moveBy([id('T5')], 0, 0).draft.canUndo, isFalse);
      expect(
        open(locked: {'T5'}).moveBy([id('T5')], 0, 336).draft.canUndo,
        isFalse,
      );
    });
  });

  group('setSeats', () {
    test('1 to 20', () {
      final draft = picked('T5');
      expect(draft.setSeats(5).draft.one!.seats, 5);
      expect(draft.setSeats(0).draft.one!.seats, 1);
      expect(draft.setSeats(21).draft.one!.seats, 20);
      expect(draft.setSeats(4).draft.canUndo, isFalse);
    });

    test("Back Office's 24 only goes down", () {
      final big = hungryHouseCatalog(
        change: (json) {
          final area = (json['areas']! as List).first as Map;
          ((area['tables'] as List)[4] as Map)['seats'] = 24;
        },
      );
      final draft = FloorDraft.fromCatalog(
        big.areas,
        areaId: hall,
        locked: const {},
      ).pickOne(id('T5')).draft;
      expect(draft.setSeats(25).draft.one!.seats, 24);
      expect(draft.setSeats(23).draft.one!.seats, 23);
      expect(
        draft.setSeats(23).draft.setSeats(24).draft.one!.seats,
        23,
        reason: 'above 20 the count only goes down',
      );
    });
  });

  group('shape and turn', () {
    test('a new shape keeps the middle as near as the grid lets it', () {
      final long5 = picked('T11').setShape(square);
      expect(long5.outcome, isNull);
      // Circle 672, 216: its middle less half a Square, 688, 232.
      expect(long5.draft.one!.rect.topLeft, const Offset(696, 240));
      expect(long5.draft.one!.seats, 4);
      expect(picked('T5').setShape(circle).draft.canUndo, isFalse);
    });

    test('T10 turned (b15), and turned is for Long only', () {
      final turned = picked('T10').turn();
      expect(turned.outcome, isNull);
      expect(turned.draft.one!.rect, const Rect.fromLTWH(888, 24, 104, 176));
      expect(turned.draft.one!.turned, isTrue);
      expect(turned.draft.setShape(square).draft.one!.turned, isFalse);
      expect(picked('T5').turn().draft.canUndo, isFalse);
    });

    test('no room', () {
      // A board full of Squares but for the Long table's own row.
      final full = FloorDraft.fromCatalog(
        [
          api.CatalogAreaResource.fromJson({
            'id': 'a',
            'name': 'A',
            'tables': [
              for (var y = 24, n = 0; y + 104 <= 1076; y += 120)
                for (var x = 24; x + 176 <= 1576; x += 192)
                  {
                    'id': 't${n++}',
                    'name': 'T$n',
                    'seats': 6,
                    'shape': 'long',
                    'x': x,
                    'y': y,
                    'rotation': 0,
                  },
            ],
          }),
        ],
        areaId: 'a',
        locked: const {},
      ).pickOne('t9').draft;
      expect(full.turn().outcome, const NoRoomToTurn('T10'));
      expect(full.setShape(circle).outcome, const NoRoomForShape());
      expect(full.setShape(circle).draft, same(full));
    });
  });

  group('rename', () {
    test('1 to 4 letters or numbers, spaces round it dropped', () {
      expect(picked('T5').rename(' T55 ').draft.one!.name, 'T55');
      for (final bad in ['', 'ABCDE', 'T-5', 'T 5']) {
        expect(picked('T5').rename(bad).outcome, const NameInvalid());
      }
      expect(picked('T5').rename('T5').draft.canUndo, isFalse);
    });

    test("no other table's name, whatever its case, in any area", () {
      expect(picked('T4').rename('t5').outcome, const NameTaken('t5'));
      expect(picked('T4').rename('O1').outcome, const NameTaken('O1'));
      expect(picked('T5').rename('t5').draft.one!.name, 't5');
    });

    test("a saved table can't take a deleted one's name, a new one can", () {
      final gone = picked('T12').delete().draft;
      expect(
        picked('T5', of: gone).rename('T12').outcome,
        const NameTaken('T12'),
      );
      final added = gone.addNear(square, 500, 600).draft;
      final renamed = added.rename('T12');
      expect(renamed.outcome, isNull);
      expect(renamed.draft.problems(), isEmpty);
    });

    test("a table whose saved name another saved one took can't go", () {
      final swapped = picked(
        'T5',
        of: picked('T3').rename('T33').draft,
      ).rename('T3').draft;
      expect(swapped.problems(), isEmpty);
      final refused = swapped.pickOne(id('T3')).draft.delete();
      expect(refused.outcome, const SavedNameReused('T33', 'T3'));
      // Both at once is fine.
      expect(
        swapped.pickMany(['T3', 'T5'].map(id)).delete().draft.problems(),
        isEmpty,
      );
    });
  });

  group('duplicate', () {
    test('one, to its right or as near as it fits', () {
      final (:draft, :outcome) = picked('T5').duplicate();
      expect(outcome, const Duplicated('T5', 'T13'));
      final copy = draft.one!;
      expect((copy.name, copy.seats, copy.shape), ('T13', 4, circle));
      expect(copy.id, isNull);
      expect(draft.problems(), isEmpty);
    });

    test('several, in one step', () {
      final (:draft, :outcome) = open()
          .pickMany(['T5', 'T10'].map(id))
          .duplicate();
      expect(outcome, const DuplicatedMany(2));
      expect(draft.pickedTables.map((t) => t.name), ['T13', 'T14']);
      expect(draft.undo().draft.changed, isFalse);
    });

    test('a turned Long stays turned', () {
      final draft = picked('T10').turn().draft.duplicate().draft;
      expect(draft.one!.turned, isTrue);
    });
  });

  group('delete', () {
    test("one, and the toast's Undo brings it back in its place", () {
      final (:draft, :outcome) = picked('T5').delete();
      expect(outcome, isA<Deleted>().having((d) => d.name, 'name', 'T5'));
      expect(draft.table(id('T5')), isNull);
      expect(draft.pick, const NoPick());
      final back = draft.undoStep((outcome! as Deletion).step);
      expect(back.changed, isFalse);
      expect(back.pick, OnePick(id('T5')));
      expect(back.tables, open().tables);
    });

    test("the toast's Undo does nothing after another edit, even one taken "
        'back and made again', () {
      final (:draft, :outcome) = picked('T5').delete();
      final step = (outcome! as Deletion).step;
      final later = draft.addNear(square, 500, 600).draft;
      expect(later.undoStep(step), same(later));
      final again = picked('T4', of: draft.undo().draft).delete().draft;
      expect(again.undoStep(step), same(again));
    });

    test('several', () {
      final result = open().pickMany(['T5', 'T10', 'T11'].map(id)).delete();
      expect(
        result.outcome,
        isA<DeletedMany>().having((d) => d.count, 'count', 3),
      );
    });
  });

  group('undo', () {
    test('the floor, the area and the pick as they were', () {
      final draft = picked('T5')
          .setSeats(5)
          .draft
          .clearPick()
          .selectArea(outdoor)
          .addNear(square, 500, 600)
          .draft;
      final once = draft.undo().draft;
      expect((once.area, once.pick), (outdoor, const NoPick()));
      final twice = once.undo().draft;
      expect((twice.area, twice.pick), (hall, OnePick(id('T5'))));
      expect(twice.one!.seats, 4);
      expect(twice.changed, isFalse);
      expect(twice.undo().outcome, const NothingToUndo());
    });

    test('60 steps are kept', () {
      var draft = picked('T5');
      for (var i = 0; i < 61; i++) {
        draft = draft.setSeats(i.isEven ? 5 : 6).draft;
      }
      var steps = 0;
      while (draft.canUndo) {
        draft = draft.undo().draft;
        steps++;
      }
      expect(steps, FloorDraft.maxSteps);
      expect(draft.one!.seats, 5, reason: 'the first step was dropped');
    });

    test('a table that got an order since is not picked again', () {
      final draft = picked('T5').setSeats(5).draft.withLocked({id('T5')});
      expect(draft.undo().draft.pick, const NoPick());
    });
  });

  group('areas', () {
    test('switching lets a group go, and one table of another area', () {
      final group = open().pickMany(['T5', 'T10'].map(id));
      expect(group.selectArea(hall).pick, const NoPick());
      expect(picked('T5').selectArea(hall).pick, OnePick(id('T5')));
      expect(picked('T5').selectArea(outdoor).pick, const NoPick());
      expect(picked('T5').selectArea(outdoor).canUndo, isFalse);
      expect(picked('T5').selectArea('gone').area, hall);
    });

    test('a new area is last, on screen, and one step', () {
      final draft = picked('T5').addArea(' Terrace ');
      expect(draft.areas.last.name, 'Terrace');
      expect(draft.areas.last.id, isNull);
      expect((draft.area, draft.pick), (draft.areas.last.key, const NoPick()));
      expect(draft.hasAreaNamed('terrace '), isTrue);
      expect(open().hasAreaNamed('Terrace'), isFalse);
      expect(draft.changed, isTrue);
      final back = draft.undo().draft;
      expect((back.area, back.changed), (hall, false));
    });

    test('with none, no table can be added; with one, it is saved in it', () {
      final none = FloorDraft.fromCatalog(
        const [],
        areaId: '',
        locked: const {},
      );
      final tapped = none.addNear(circle, 800, 500);
      final dropped = none.dropAt(square, 48, 48);
      expect(tapped.outcome, const NoAreaYet());
      expect(dropped.outcome, const NoAreaYet());
      expect(tapped.draft, same(none));
      expect(dropped.draft, same(none));

      final (:draft, :outcome) = none.addArea('Terrace').dropAt(square, 48, 48);
      expect(outcome, const TableAdded('T1'));
      expect(draft.problems(), isEmpty);
      final area = draft.toSave(staffId: 'me', floorVersion: 'v1').areas.single;
      expect((area.name, area.tables.single.name), ('Terrace', 'T1'));
      // Undone back to no area, it is refused again.
      expect(
        draft.undo().draft.undo().draft.dropAt(square, 48, 48).outcome,
        const NoAreaYet(),
      );
    });

    test('there is room for 50', () {
      var draft = open();
      while (draft.areas.length < 49) {
        draft = draft.addArea('Area ${draft.areas.length}');
      }
      expect(draft.areasFull, isFalse);
      draft = draft.addArea('The 50th');
      expect(draft.areasFull, isTrue);
      expect(draft.problems(), isEmpty);
    });
  });

  test('toSave: areas in order, new tables last and without an ID', () {
    final draft = picked('T10')
        .turn()
        .draft
        .addArea('Terrace')
        .dropAt(long, 48, 48)
        .draft
        .selectArea(hall)
        .dropAt(square, 48, 600)
        .draft;
    final save = draft.toSave(staffId: 'me', floorVersion: 'v1');
    expect(
      (save.staffId, save.approverId, save.floorVersion),
      ('me', null, 'v1'),
    );
    expect(save.areas.map((a) => (a.id == null, a.name)), [
      (false, 'Main Hall'),
      (false, 'Outdoor'),
      (false, 'Private Room'),
      (true, 'Terrace'),
    ]);
    final main = save.areas.first.tables;
    expect(main.length, 13);
    expect((main.last.id, main.last.name), (null, 'T14'));
    expect((main[9].name, main[9].rotation), ('T10', 90));
    expect((main[4].id, main[4].rotation), (id('T5'), 0));
    expect(save.areas.last.tables.single.name, 'T13');
    expect(
      draft
          .toSave(staffId: 'me', approverId: 'boss', floorVersion: 'v1')
          .approverId,
      'boss',
    );
  });

  group("a sent floor is the server's", () {
    List<api.CatalogAreaResource> floor([
      void Function(List<Map<String, Object?>> areas)? change,
    ]) => hungryHouseCatalog(
      change: (json) {
        prototypeT9(json);
        final areas = (json['areas']! as List<Object?>)
            .cast<Map<String, Object?>>();
        json['areas'] = areas;
        change?.call(areas);
      },
    ).areas;

    List<Map<String, Object?>> tables(Map<String, Object?> area) =>
        (area['tables']! as List<Object?>).cast<Map<String, Object?>>();

    Map<String, Object?> json(
      String id,
      String name, {
      String shape = 'long',
    }) => {
      'id': '0193b000-0000-7000-8000-00000000d00$id',
      'name': name,
      'seats': 6,
      'shape': shape,
      'x': 48,
      'y': 600,
      'rotation': 0,
    };

    final opened = open().toSave(staffId: 'me', floorVersion: 'v1');
    final added = open()
        .dropAt(long, 48, 600)
        .draft
        .toSave(staffId: 'me', floorVersion: 'v1');

    test('the same, with or without the IDs the server gave', () {
      expect(opened.isFloor(floor()), isTrue);
      expect(
        added.isFloor(
          floor((areas) => (areas[0]['tables']! as List).add(json('1', 'T13'))),
        ),
        isTrue,
      );
    });

    for (final (what, change)
        in <(String, void Function(List<Map<String, Object?>> areas))>[
          (
            'a table more',
            (a) => (a[0]['tables']! as List).add(json('1', 'T13')),
          ),
          ('a table less', (a) => (a[0]['tables']! as List).removeLast()),
          ('an area less', (a) => a.removeLast()),
          ('the areas in another order', (a) => a.insert(0, a.removeLast())),
          ('an area renamed', (a) => a[1]['name'] = 'Garden'),
          ('an area remade', (a) => a[1]['id'] = json('1', '')['id']),
          (
            'the tables in another order',
            (a) => (a[0]['tables']! as List).insert(0, tables(a[0]).last),
          ),
          ('a table renamed', (a) => tables(a[0])[2]['name'] = 'X3'),
          (
            'a table remade',
            (a) => tables(a[0])[2]['id'] = json('1', '')['id'],
          ),
          ('other seats', (a) => tables(a[0])[2]['seats'] = 9),
          ('another shape', (a) => tables(a[0])[2]['shape'] = 'hexagon'),
          ('another x', (a) => tables(a[0])[2]['x'] = 24),
          ('another y', (a) => tables(a[0])[2]['y'] = 24),
          ('turned', (a) => tables(a[0])[2]['rotation'] = 90),
        ]) {
      test('not with $what', () {
        expect(opened.isFloor(floor(change)), isFalse);
      });
    }
  });

  test('2000 random edits never break a rule nor touch a locked table', () {
    final random = Random(7);
    const locked = ['T3', 'T6', 'T12'];
    var draft = open(locked: locked.toSet());
    final kept = {for (final name in locked) name: draft.table(id(name))};
    const names = ['T3', 'a1', 'A1', 'T13', 't5', 'ZZZZ', 'TOOLONG', '', 'T5'];
    final seen = <Type>{};

    void take(DraftResult result) {
      draft = result.draft;
      seen.add(result.outcome.runtimeType);
    }

    api.TableShapeValue shape() =>
        api.TableShapeValue.values[random.nextInt(3)];
    double x() => random.nextDouble() * 1700 - 50;
    double y() => random.nextDouble() * 1200 - 50;

    for (var i = 0; i < 2000; i++) {
      final shown = draft.shown;
      final some = shown.isEmpty ? null : shown[random.nextInt(shown.length)];
      switch (random.nextInt(15)) {
        case 0:
          take(draft.addNear(shape(), x(), y()));
        case 1:
          take(draft.dropAt(shape(), x(), y()));
        case 2 || 3 when some != null:
          take(draft.pickOne(some.key));
        case 4:
          draft = draft.pickMany([
            for (final table in shown)
              if (random.nextInt(4) == 0) table.key,
          ]);
        case 5 || 6:
          take(
            draft.moveBy(
              draft.pick.keys,
              random.nextInt(600) - 300,
              random.nextInt(600) - 300,
            ),
          );
        case 7 when some != null:
          take(draft.moveBy([some.key], random.nextInt(400) - 200, 24));
        case 8:
          take(draft.setShape(shape()));
        case 9:
          take(draft.turn());
        case 10:
          take(draft.setSeats(random.nextInt(24)));
        case 11:
          take(draft.rename(names[random.nextInt(names.length)]));
        case 12:
          take(draft.duplicate());
        case 13:
          take(draft.delete());
        case 14:
          random.nextBool()
              ? take(draft.undo())
              : draft = draft.selectArea(
                  draft.areas[random.nextInt(draft.areas.length)].key,
                );
        default:
      }
      expect(draft.problems(), isEmpty, reason: 'edit $i');
      for (final MapEntry(:key, :value) in kept.entries) {
        expect(draft.table(id(key)), value, reason: 'edit $i');
      }
      expect(draft.pickedTables.any((t) => draft.isLocked(t.key)), isFalse);
    }
    expect(
      seen,
      containsAll(<Type>[
        TableAdded,
        DropOverlaps,
        TableLocked,
        WouldOverlap,
        NameInvalid,
        NameTaken,
        Duplicated,
        DuplicatedMany,
        Deleted,
        DeletedMany,
      ]),
      reason: 'the run reaches every kind of edit',
    );
  });
}
