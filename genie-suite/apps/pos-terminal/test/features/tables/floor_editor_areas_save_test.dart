import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart'
    show CircularProgressIndicator, TextField;
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/database/app_database.dart';
import 'package:pos_terminal/core/network/api_failure.dart';
import 'package:pos_terminal/core/widgets/pos_button.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/shell/ui/top_bar.dart';
import 'package:pos_terminal/features/staff/domain/signed_in_staff.dart';
import 'package:pos_terminal/features/staff/ui/manager_approval.dart';
import 'package:pos_terminal/features/tables/data/floor_repository.dart';
import 'package:pos_terminal/features/tables/domain/floor_board.dart';
import 'package:pos_terminal/features/tables/domain/floor_draft.dart';
import 'package:pos_terminal/features/tables/domain/floor_editor.dart';
import 'package:pos_terminal/features/tables/ui/add_area_dialog.dart';
import 'package:pos_terminal/features/tables/ui/editor_table_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_edit_bar.dart';
import 'package:pos_terminal/features/tables/ui/floor_tile.dart';
import 'package:pos_terminal/features/tables/ui/floor_viewport.dart';
import 'package:terminal_api/terminal_api.dart' as api;

import '../../helpers/catalog_fixtures.dart';
import '../../helpers/floor_editor_screen.dart';
import '../../helpers/floor_fixtures.dart';
import '../../helpers/order_screen.dart';
import '../../helpers/pump_app.dart';
import '../../helpers/staff_fixtures.dart';

/// The floor plan editor's areas, Save layout and leaving (slice T9h), on
/// b12's floor: T1, T2, T5, T10 and T11 free, the rest seated.
void main() {
  final areas = floorCatalog().areas;
  final [mainHall, outdoor, privateRoom] = [for (final area in areas) area.id];

  String location(ProviderContainer container) =>
      container.read(routerProvider).state.uri.path;

  bool editing(ProviderContainer container) =>
      location(container) == '/tables/edit';

  Future<void> tap(WidgetTester tester, Finder finder) async {
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  FloorEditBar bar(WidgetTester tester) =>
      tester.widget<FloorEditBar>(find.byType(FloorEditBar));

  List<String> tabs(WidgetTester tester) => [
    for (final area in bar(tester).areas) area.name,
  ];

  String tabOn(WidgetTester tester) =>
      bar(tester).areas
          .singleWhere((area) => area.key == bar(tester).current)
          .name;

  final dialog = find.byType(AddAreaDialog);

  Finder inDialog(String text) =>
      find.descendant(of: dialog, matching: find.text(text));

  bool addOn(WidgetTester tester) =>
      tester
          .widget<PosButton>(
            find.ancestor(
              of: inDialog('Add area').last,
              matching: find.byType(PosButton),
            ),
          )
          .onPressed !=
      null;

  Future<void> openAddArea(WidgetTester tester) =>
      tap(tester, find.text('Area'));

  Future<void> typeArea(WidgetTester tester, String name) async {
    await tester.enterText(
      find.descendant(of: dialog, matching: find.byType(TextField)),
      name,
    );
    await tester.pumpAndSettle();
  }

  Future<void> addArea(WidgetTester tester, [String name = 'Terrace']) async {
    await openAddArea(tester);
    await typeArea(tester, name);
    await tap(tester, inDialog('Add area').last);
  }

  Future<void> moveT5(WidgetTester tester) async {
    final from = tester.getCenter(tileFinder('T5'));
    final gesture = await dragTo(
      tester,
      from,
      from + const Offset(0, 336) * editorView(tester).zoom,
    );
    await gesture.up();
    await tester.pumpAndSettle();
  }

  ToastMessage? toast(ProviderContainer container) =>
      container.read(toastsProvider);

  /// Taps Save layout and waits until the server has answered: the editor
  /// is closed, or can be used again.
  Future<void> save(WidgetTester tester, ProviderContainer container) async {
    await tester.tap(find.text('Save layout'));
    await tester.pump();
    await pumpUntil(
      tester,
      () =>
          !editing(container) ||
          find.byType(FloorEditBar).evaluate().isNotEmpty &&
              !bar(tester).saving,
    );
  }

  group('areas', () {
    testWidgets('a tab shows its area, at the view it was left at', (
      tester,
    ) async {
      final container = await pumpFloorEditor(tester);
      await tap(tester, tileFinder('T5'));
      await tap(tester, find.bySemanticsLabel('Zoom in'));
      final left = editorView(tester);
      expect(left.percent, isNot(93));

      await tap(tester, find.text('Outdoor'));
      expect(tabOn(tester), 'Outdoor');
      for (final name in ['O1', 'O2', 'O3', 'O4']) {
        expect(tileFinder(name), findsOne);
      }
      expect(tileFinder('T5'), findsNothing);
      expect(draftOf(container).pick, isA<NoPick>());

      await tap(tester, find.text('Main Hall'));
      expect(editorView(tester), left);
      expect(draftOf(container).pick, isA<NoPick>());
      expect(bar(tester).canUndo, isFalse);
    });

    testWidgets('Add area: a new empty area at 100 %, and Undo', (
      tester,
    ) async {
      await pumpFloorEditor(tester);
      await openAddArea(tester);
      expect(inDialog('Area name'), findsOne);
      expect(inDialog('Your area name'), findsOne);
      expect(tester.testTextInput.isVisible, isFalse);
      expect(addOn(tester), isFalse);
      await typeArea(tester, '   ');
      expect(addOn(tester), isFalse);
      await typeArea(tester, ' Terrace ');
      expect(addOn(tester), isTrue);

      await tap(tester, inDialog('Add area').last);
      expect(dialog, findsNothing);
      expect(tabs(tester), ['Main Hall', 'Outdoor', 'Private Room', 'Terrace']);
      expect(tabOn(tester), 'Terrace');
      expect(find.byType(EditorTableTile), findsNothing);
      expect(find.text('100%'), findsOne);
      // The board's top left corner.
      expect(editorView(tester).toScreen(Offset.zero), Offset.zero);
      expect(bar(tester).canUndo, isTrue);

      await tap(tester, find.text('Undo'));
      expect(tabs(tester), ['Main Hall', 'Outdoor', 'Private Room']);
      expect(tabOn(tester), 'Main Hall');
      expect(tileFinder('T1'), findsOne);
    });

    testWidgets('the keyboard adds it too', (tester) async {
      await pumpFloorEditor(tester);
      await openAddArea(tester);
      await typeArea(tester, 'Terrace');
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
      expect(tabOn(tester), 'Terrace');
    });

    for (final (name, close) in [
      ('Cancel', (WidgetTester tester) => tester.tap(inDialog('Cancel'))),
      (
        'a tap beside it',
        (WidgetTester tester) => tester.tapAt(const Offset(100, 700)),
      ),
      (
        "Android's back",
        (WidgetTester tester) => tester.binding.handlePopRoute(),
      ),
    ]) {
      testWidgets('$name closes the dialog and adds nothing', (tester) async {
        final container = await pumpFloorEditor(tester);
        await openAddArea(tester);
        await typeArea(tester, 'Terrace');
        await close(tester);
        await tester.pumpAndSettle();
        expect(dialog, findsNothing);
        expect(editing(container), isTrue);
        expect(tabs(tester), hasLength(3));
        expect(bar(tester).canUndo, isFalse);
      });
    }

    testWidgets("another area's name is refused, the dialog stays", (
      tester,
    ) async {
      final container = await pumpFloorEditor(tester);
      await openAddArea(tester);
      await typeArea(tester, 'main hall');
      await tap(tester, inDialog('Add area').last);
      expect(find.text('main hall is already an area name'), findsOne);
      expect(toast(container)!.tone, ToastTone.neutral);
      expect(dialog, findsOne);
      expect(tabs(tester), hasLength(3));
    });

    testWidgets('typing, clearing and typing again throws nothing', (
      tester,
    ) async {
      await pumpFloorEditor(tester);
      await openAddArea(tester);
      final field = find.descendant(
        of: dialog,
        matching: find.byType(TextField),
      );
      for (final text in ['Pat', '', 'Bar', '', 'Deck']) {
        await tester.enterText(field, text);
        for (var i = 0; i < 12; i++) {
          await tester.pump(const Duration(milliseconds: 16));
          expect(tester.takeException(), isNull);
        }
      }
      await tester.pumpAndSettle();
      await tap(tester, inDialog('Add area').last);
      expect(tabs(tester).last, 'Deck');
    });

    for (final keyboard in [0.0, 350.0, 400.0]) {
      for (final byDone in [false, true]) {
        testWidgets(
          'a refusal by ${byDone ? 'Done' : 'the button'}, keyboard '
          '${keyboard.round()}: the field keeps focus, the toast covers '
          'neither it nor the buttons',
          (tester) async {
            await pumpFloorEditor(tester);
            await openAddArea(tester);
            tester.view.viewInsets = FakeViewPadding(bottom: keyboard);
            await typeArea(tester, 'main hall');
            final field = find.descendant(
              of: dialog,
              matching: find.byType(TextField),
            );
            if (byDone) {
              await tester.showKeyboard(field);
              await tester.testTextInput.receiveAction(TextInputAction.done);
              await tester.pump();
            } else {
              await tap(tester, inDialog('Add area').last);
            }
            await tester.pumpAndSettle();
            expect(find.byType(PosToast), findsOne);
            expect(
              tester
                  .widget<EditableText>(
                    find.descendant(
                      of: field,
                      matching: find.byType(EditableText),
                    ),
                  )
                  .focusNode
                  .hasFocus,
              isTrue,
            );
            final toast = tester.getRect(find.byType(PosToast));
            expect(toast.bottom, lessThanOrEqualTo(800 - keyboard));
            expect(toast.top, greaterThanOrEqualTo(0));
            expect(toast.overlaps(tester.getRect(field)), isFalse);
            for (final button in find
                .descendant(of: dialog, matching: find.byType(PosButton))
                .evaluate()) {
              expect(
                toast.overlaps(tester.getRect(find.byWidget(button.widget))),
                isFalse,
              );
            }
          },
        );
      }
    }

    testWidgets('a refusal sits over the keyboard', (tester) async {
      await pumpFloorEditor(tester);
      await openAddArea(tester);
      tester.view.viewInsets = const FakeViewPadding(bottom: 320);
      await typeArea(tester, 'Outdoor');
      await tap(tester, inDialog('Add area').last);
      expect(
        tester.getRect(find.byType(PosToast)).bottom,
        lessThanOrEqualTo(800 - 320),
      );
    });

    testWidgets('a name has at most 50 characters', (tester) async {
      await pumpFloorEditor(tester);
      await addArea(tester, 'T' * 51);
      expect(tabs(tester).last, 'T' * 50);
    });

    testWidgets('a 51st is refused before its name is asked', (tester) async {
      final container = await pumpFloorEditor(
        tester,
        catalog: hungryHouseCatalog(
          change: (json) {
            final areas = json['areas']! as List<Object?>;
            while (areas.length < 50) {
              final n = areas.length;
              areas.add({
                'id': '0193b000-0000-7000-8000-00000000c0$n',
                'name': 'Area $n',
                'tables': <Object?>[],
              });
            }
          },
        ),
      );
      await tester.ensureVisible(find.text('Area'));
      await tester.pumpAndSettle();
      await openAddArea(tester);
      expect(dialog, findsNothing);
      expect(find.text('A floor plan can have up to 50 areas'), findsOne);
      expect(toast(container)!.tone, ToastTone.neutral);
      expect(draftOf(container).areas, hasLength(50));
    });

    testWidgets('a floor with none takes no table until one is added', (
      tester,
    ) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        catalog: hungryHouseCatalog(change: (json) => json['areas'] = []),
        seated: const [],
        overrides: server.overrides,
      );
      const says = 'Add an area first, then its tables';

      await tap(tester, stampFinder('Circle'));
      expect(find.text(says), findsOne);
      expect(toast(container)!.tone, ToastTone.neutral);
      expect(draftOf(container, areaId: '').tables, isEmpty);

      container.read(toastsProvider.notifier).dismiss();
      await tester.pumpAndSettle();
      final drag = await dragTo(
        tester,
        tester.getCenter(stampFinder('Long')),
        tester.getCenter(find.byType(FloorViewport)),
      );
      await drag.up();
      await tester.pumpAndSettle();
      expect(find.text(says), findsOne);
      expect(draftOf(container, areaId: '').tables, isEmpty);

      await addArea(tester);
      await tap(tester, stampFinder('Circle'));
      expect(find.text('T1 added'), findsOne);
      await save(tester, container);
      final sent = server.saves.single.areas.single;
      expect((sent.name, sent.tables.single.name), ('Terrace', 'T1'));
      expect(find.text('Floor plan saved'), findsOne);
      expect(find.byType(FloorTile), findsOne);
    });

    testWidgets('the tabs scroll to a new area out of sight', (tester) async {
      await pumpFloorEditor(tester);
      for (final name in ['Rooftop Terrace', 'Garden', 'Wine Cellar']) {
        await addArea(tester, name);
      }
      final tab = tester.getRect(find.text('Wine Cellar'));
      final undo = tester.getRect(find.text('Undo'));
      expect(tab.right, lessThan(undo.left - 32));
      expect(find.text('Wine Cellar').hitTestable(), findsOne);
    });
  });

  group('Save layout', () {
    testWidgets('sends the whole floor, then the floor shows it', (
      tester,
    ) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await moveT5(tester);
      final t5 = draftOf(container).tables.singleWhere((t) => t.name == 'T5');
      await addArea(tester);
      await save(tester, container);

      final sent = server.saves.single;
      expect(sent.staffId, aisyah.id);
      expect(sent.approverId, faizal.id);
      expect(sent.floorVersion, floorCatalog().floorVersion);
      expect(
        [for (final area in sent.areas) (area.id, area.name)],
        [
          (mainHall, 'Main Hall'),
          (outdoor, 'Outdoor'),
          (privateRoom, 'Private Room'),
          (null, 'Terrace'),
        ],
      );
      expect(sent.areas.last.tables, isEmpty);
      expect(
        [
          for (final area in sent.areas)
            for (final table in area.tables) table.id,
        ],
        [
          for (final area in areas)
            for (final table in area.tables) table.id,
        ],
      );
      final moved = sent.areas.first.tables.singleWhere((t) => t.id == t5.id);
      expect((moved.x, moved.y), (t5.x, t5.y));
      expect(
        t5.y,
        isNot(areas.first.tables.singleWhere((t) => t.id == t5.id).y),
      );

      expect(location(container), '/tables');
      expect(find.byType(TopBar), findsOne);
      expect(find.text('Floor plan saved'), findsOne);
      expect(toast(container)!.tone, ToastTone.success);
      // On the new area, by the ID the server gave it.
      final saved = container.read(catalogProvider).value!;
      expect(saved.areas.last.name, 'Terrace');
      expect(container.read(floorAreaProvider), saved.areas.last.id);
      expect(find.byType(FloorTile), findsNothing);
    });

    testWidgets('the floor opens at the Fit of what was saved', (tester) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await tap(tester, find.text('Discard'));
      FloorViewport floor() =>
          tester.widget<FloorViewport>(find.byType(FloorViewport));
      final before = floor().controller.fitView;
      await tap(tester, find.bySemanticsLabel('Zoom in'));
      expect(floor().controller.view, isNot(before));

      openEditor(container, areaId: mainHall);
      await tester.pumpAndSettle();
      // Away from the others, so the floor fits otherwise.
      container
          .read(floorEditorProvider(editorStart(mainHall)).notifier)
          .edit((draft) => draft.dropAt(api.TableShapeValue.square, 1400, 900));
      await tester.pumpAndSettle();
      await save(tester, container);
      expect(location(container), '/tables');
      expect(find.byType(FloorTile), findsNWidgets(13));
      final view = floor().controller;
      expect(view.fitView, isNot(before));
      expect(view.view, view.fitView);
      expect(find.text('${view.view.percent}%'), findsOne);
    });

    testWidgets('a manager needs no approval named', (tester) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        staff: faizal,
        overrides: server.overrides,
      );
      await addArea(tester);
      await save(tester, container);
      expect(server.saves.single.staffId, faizal.id);
      expect(server.saves.single.approverId, isNull);
    });

    testWidgets('the floor it was drawn on is named, not the newest', (
      tester,
    ) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      final json = floorCatalog().resource.toJson()
        ..['version'] = 'polled'
        ..['floor_version'] = 'polled-floor';
      await pumpUntilDone(
        tester,
        storeCatalog(container.read(appDatabaseProvider), json),
      );
      await pumpUntil(
        tester,
        () => container.read(catalogProvider).value?.version == 'polled',
      );
      expect(tabOn(tester), 'Terrace');
      await save(tester, container);
      expect(server.saves.single.floorVersion, floorCatalog().floorVersion);
    });

    for (final undone in [false, true]) {
      testWidgets(
        undone
            ? 'a change undone: it only closes'
            : 'nothing changed: it only closes',
        (tester) async {
          final server = FakeFloorServer();
          final container = await pumpFloorEditor(
            tester,
            overrides: server.overrides,
          );
          if (undone) {
            await addArea(tester);
            await tap(tester, find.text('Undo'));
          }
          await tap(tester, find.text('Outdoor'));
          await save(tester, container);
          expect(location(container), '/tables');
          expect(container.read(floorAreaProvider), outdoor);
          expect(server.saves, isEmpty);
          expect(toast(container), isNull);
        },
      );
    }

    testWidgets('while it runs, nothing else does', (tester) async {
      final server = FakeFloorServer()..hold = Completer<void>();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      await tester.tap(find.text('Save layout'));
      await tester.pump();
      // The spinner never settles.
      Future<void> tapNow(Finder finder) async {
        await tester.tap(finder, warnIfMissed: false);
        await tester.pump(const Duration(milliseconds: 300));
      }

      expect(find.text('Saving…'), findsOne);
      expect(find.byType(CircularProgressIndicator), findsOne);
      await tapNow(find.text('Saving…'));
      await tapNow(find.text('Discard'));
      await tapNow(find.text('Undo'));
      await tapNow(find.text('Main Hall'));
      await tapNow(find.text('Area'));
      await tapNow(stampFinder('Circle'));
      await tester.binding.handlePopRoute();
      await tester.pump(const Duration(milliseconds: 300));
      expect(editing(container), isTrue);
      expect(dialog, findsNothing);
      expect(tabOn(tester), 'Terrace');
      expect(draftOf(container).shown, isEmpty);
      expect(server.saves, hasLength(1));

      server.hold!.complete();
      await pumpUntil(tester, () => !editing(container));
      expect(find.text('Floor plan saved'), findsOne);
      expect(server.saves, hasLength(1));
    });
  });

  group('a save that fails', () {
    Future<(FakeFloorServer, ProviderContainer)> fail(
      WidgetTester tester,
      FloorSaveFailure failure, {
      required String says,
      bool stays = true,
    }) async {
      final server = FakeFloorServer()..failures.add(failure);
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      await save(tester, container);
      expect(find.text(says), findsOne);
      expect(toast(container)!.tone, ToastTone.failure);
      expect(server.saves, hasLength(1));
      expect(editing(container), stays);
      if (stays) {
        expect(tabOn(tester), 'Terrace');
        expect(find.text('Save layout'), findsOne);
        expect(bar(tester).saving, isFalse);
      }
      return (server, container);
    }

    testWidgets('offline: the draft stays and can be saved again', (
      tester,
    ) async {
      final (server, container) = await fail(
        tester,
        const FloorOffline(),
        says: 'Saving the floor plan needs a connection.',
      );
      await save(tester, container);
      expect(server.saves, hasLength(2));
      expect(location(container), '/tables');
      expect(find.text('Floor plan saved'), findsOne);
    });

    testWidgets('changed in Back Office: the editor closes on the new floor', (
      tester,
    ) async {
      final server = FakeFloorServer()
        ..failures.add(const FloorChanged())
        ..backOffice = hungryHouseCatalog(
          change: (json) {
            prototypeT9(json);
            json['version'] = 'back-office';
            json['floor_version'] = 'back-office-floor';
            final outdoor =
                (json['areas']! as List<Object?>)[1]! as Map<String, Object?>;
            (outdoor['tables']! as List<Object?>).removeLast();
          },
        );
      final container = await pumpFloorEditor(
        tester,
        areaId: outdoor,
        overrides: server.overrides,
      );
      await addArea(tester);
      await save(tester, container);
      expect(
        find.text(
          'The floor plan changed in Back Office. Your changes were not saved.',
        ),
        findsOne,
      );
      expect(toast(container)!.tone, ToastTone.failure);
      expect(location(container), '/tables');
      expect(server.refreshes, 1);
      expect(container.read(floorAreaProvider), outdoor);
      expect(find.byType(FloorTile), findsNWidgets(3));
    });

    testWidgets('one table in use', (tester) async {
      await fail(
        tester,
        FloorTablesInUse(const ['T3']),
        says: 'T3 has an open order. Keep the table, or move its order first.',
      );
    });

    testWidgets('two tables in use', (tester) async {
      await fail(
        tester,
        FloorTablesInUse(const ['T3', 'T7']),
        says:
            'T3 and T7 have open orders. '
            'Keep the tables, or move their orders first.',
      );
    });

    testWidgets('not allowed: a manager approves and it saves again', (
      tester,
    ) async {
      final (server, container) = await fail(
        tester,
        const FloorNotAllowed(),
        says: 'A manager needs to approve saving the floor plan.',
      );
      expect(find.byType(ManagerApprovalDialog), findsOne);
      expect(find.text('Save the floor plan'), findsOne);
      await enterPin(tester, faizalPin);
      await tap(tester, find.text('Approve floor plan edit'));
      await pumpUntil(tester, () => !editing(container));
      expect(server.saves, hasLength(2));
      expect(server.saves.last.approverId, faizal.id);
      expect(find.text('Floor plan saved'), findsOne);
    });

    testWidgets('not allowed, for a manager the server no longer knows as one: '
        'the approver is named', (tester) async {
      final server = FakeFloorServer()..failures.add(const FloorNotAllowed());
      final container = await pumpFloorEditor(
        tester,
        staff: faizal,
        overrides: server.overrides,
      );
      await addArea(tester);
      await save(tester, container);
      await enterPin(tester, faizalPin);
      await tap(tester, find.text('Approve floor plan edit'));
      await pumpUntil(tester, () => !editing(container));
      expect(
        [for (final save in server.saves) save.approverId],
        [null, faizal.id],
      );
    });

    testWidgets('not allowed, cancelled: nothing more', (tester) async {
      final (server, container) = await fail(
        tester,
        const FloorNotAllowed(),
        says: 'A manager needs to approve saving the floor plan.',
      );
      await tap(
        tester,
        find.descendant(
          of: find.byType(ManagerApprovalDialog),
          matching: find.text('Cancel'),
        ),
      );
      expect(find.byType(ManagerApprovalDialog), findsNothing);
      expect(server.saves, hasLength(1));
      expect(editing(container), isTrue);
      expect(tabOn(tester), 'Terrace');
    });

    // The name of a table an earlier save took off the floor: the app can't
    // see it, so the rename passes here and the server refuses it.
    testWidgets("a deactivated table's name: it says which, the draft stays", (
      tester,
    ) async {
      final server = FakeFloorServer()
        ..failures.add(
          FloorInvalid(const {
            'areas.0.tables.4.name': [
              'X9 is the name of a table taken off the floor.',
            ],
          }),
        );
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await tap(tester, tileFinder('T5'));
      Future<void> rename(String name) async {
        await tester.enterText(find.byType(TextField), name);
        await tester.testTextInput.receiveAction(TextInputAction.done);
        await tester.pumpAndSettle();
      }

      await rename('X9');
      await save(tester, container);
      expect(server.saves.single.areas[0].tables[4].name, 'X9');
      expect(
        find.text(
          "The floor plan wasn't saved: the table name X9 can't be used. "
          'Rename it and save again.',
        ),
        findsOne,
      );
      expect(editing(container), isTrue);
      expect(tileFinder('X9'), findsOne);

      await rename('X8');
      await save(tester, container);
      expect(location(container), '/tables');
      expect(server.saves.last.areas[0].tables[4].name, 'X8');
    });

    testWidgets('anything else the server refuses', (tester) async {
      await fail(
        tester,
        FloorInvalid(const {
          'areas.0.tables.4.x': ['Off the grid.'],
        }),
        says:
            "The floor plan wasn't saved: a name or a place isn't allowed. "
            'Check the tables and save again.',
      );
    });

    testWidgets('training', (tester) async {
      // Blocked in training: the server hasn't had the end (T16b).
      await fail(
        tester,
        const FloorTraining(),
        says: 'Training has just ended. Try again.',
      );
    });

    testWidgets('another failure', (tester) async {
      await fail(
        tester,
        const FloorFailed(ApiBadResponse(status: 500)),
        says: "The floor plan wasn't saved. Try again.",
      );
    });
  });

  /// The server took a save and its answer was lost.
  group('a lost answer, then Save again', () {
    const offline = 'Saving the floor plan needs a connection.';
    const changed =
        'The floor plan changed in Back Office. Your changes were not saved.';
    late FakeFloorServer server;

    Future<ProviderContainer> lose(WidgetTester tester) async {
      server = FakeFloorServer()..lostAnswers = 1;
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await tap(tester, stampFinder('Circle'));
      await save(tester, container);
      expect(find.text(offline), findsOne);
      expect(editing(container), isTrue);
      expect(tileFinder('T13'), findsOne);
      return container;
    }

    /// The stamps are there while no table is picked.
    Future<void> addT14(WidgetTester tester) async {
      await tester.tapAt(onScreen(tester, const Offset(600, 600)));
      await tester.pumpAndSettle();
      await tap(tester, stampFinder('Square'));
      expect(tileFinder('T14'), findsOne);
    }

    void expectSaved(WidgetTester tester, ProviderContainer container) {
      expect(find.text('Floor plan saved'), findsOne);
      expect(toast(container)!.tone, ToastTone.success);
      expect(location(container), '/tables');
    }

    List<String> floor(ProviderContainer container) => [
      for (final tile
          in container.read(catalogProvider).value!.areas.first.tables)
        tile.name,
    ];

    testWidgets('the same floor: it is saved', (tester) async {
      final container = await lose(tester);
      await save(tester, container);
      expectSaved(tester, container);
      expect(server.saves, hasLength(2));
      expect(server.refreshes, 1);
      expect(find.byType(FloorTile), findsNWidgets(13));
    });

    testWidgets('a new area in it is the one shown', (tester) async {
      server = FakeFloorServer()..lostAnswers = 1;
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      await save(tester, container);
      await save(tester, container);
      expectSaved(tester, container);
      final terrace = container.read(catalogProvider).value!.areas.last;
      expect(terrace.name, 'Terrace');
      expect(container.read(floorAreaProvider), terrace.id);
    });

    testWidgets('edited since: sent once more on the new floor', (
      tester,
    ) async {
      final container = await lose(tester);
      final taken = server.backOffice!;
      final t13 = taken.areas.first.tables.last;
      expect(t13.name, 'T13');
      await addT14(tester);
      await save(tester, container);
      expectSaved(tester, container);
      expect(
        [for (final save in server.saves) save.floorVersion],
        [
          floorCatalog().floorVersion,
          floorCatalog().floorVersion,
          taken.floorVersion,
        ],
      );
      expect(floor(container).sublist(12), ['T13', 'T14']);
      expect(
        container.read(catalogProvider).value!.areas.first.tables[12].id,
        t13.id,
        reason: 'the table the lost save made is kept',
      );
    });

    testWidgets('undone since: the floor is put back', (tester) async {
      final container = await lose(tester);
      await tap(tester, find.text('Undo').first);
      expect(draftOf(container).changed, isFalse);
      await save(tester, container);
      expectSaved(tester, container);
      expect(server.saves, hasLength(3));
      expect(floor(container), hasLength(12));
    });

    testWidgets('changed since in Back Office: not overwritten', (
      tester,
    ) async {
      final container = await lose(tester);
      final json = server.backOffice!.resource.toJson();
      json['version'] = 'back-office';
      json['floor_version'] = 'back-office-floor';
      final first = (json['areas']! as List<Object?>).first!;
      (((first as Map<String, Object?>)['tables']! as List<Object?>).last!
              as Map<String, Object?>)['seats'] =
          7;
      server.backOffice = Catalog(
        resource: api.CatalogResource.fromJson(json),
        fetchedAt: testNow,
        checkedAt: testNow,
      );
      await save(tester, container);
      expect(find.text(changed), findsOne);
      expect(toast(container)!.tone, ToastTone.failure);
      expect(location(container), '/tables');
      expect(server.saves, hasLength(2));
      expect(
        container.read(catalogProvider).value!.areas.first.tables.last.seats,
        7,
      );
    });

    testWidgets("the floor can't be fetched: as any changed floor", (
      tester,
    ) async {
      final container = await lose(tester);
      server.fetchFails = true;
      await save(tester, container);
      expect(find.text(changed), findsOne);
      expect(location(container), '/tables');
      expect(server.saves, hasLength(2));
    });

    testWidgets('a save that never arrived, after one that did', (
      tester,
    ) async {
      final container = await lose(tester);
      await addT14(tester);
      server.failures.add(const FloorOffline());
      await save(tester, container);
      expect(find.text(offline), findsOne);
      await save(tester, container);
      expectSaved(tester, container);
      expect(server.saves, hasLength(4));
      expect(floor(container).last, 'T14');
    });

    testWidgets('the second sending is refused as changed: never a third', (
      tester,
    ) async {
      final container = await lose(tester);
      await addT14(tester);
      // Back Office saves between the fetch and the second sending.
      server.onRefresh = () => server.failures.add(const FloorChanged());
      await save(tester, container);
      expect(find.text(changed), findsOne);
      expect(location(container), '/tables');
      expect(server.saves, hasLength(3));
    });

    testWidgets("the second sending's answer is lost too", (tester) async {
      final container = await lose(tester);
      await addT14(tester);
      server.lostAnswers = 1;
      await save(tester, container);
      expect(find.text(offline), findsOne);
      expect(editing(container), isTrue);
      expect(server.saves, hasLength(3));
      await save(tester, container);
      expectSaved(tester, container);
      expect(server.saves, hasLength(4));
      expect(floor(container).last, 'T14');
    });
  });

  group('leaving', () {
    for (final (name, leave) in [
      ('Discard', (WidgetTester tester) => tester.tap(find.text('Discard'))),
      (
        "Android's back",
        (WidgetTester tester) => tester.binding.handlePopRoute(),
      ),
    ]) {
      testWidgets('$name says so when something changed', (tester) async {
        final server = FakeFloorServer();
        final container = await pumpFloorEditor(
          tester,
          areaId: outdoor,
          overrides: server.overrides,
        );
        await addArea(tester);
        await leave(tester);
        await tester.pumpAndSettle();
        expect(location(container), '/tables');
        expect(find.text('Floor plan changes discarded'), findsOne);
        expect(toast(container)!.tone, ToastTone.neutral);
        expect(server.saves, isEmpty);
        // The new area is gone: the one the editor opened on.
        expect(container.read(floorAreaProvider), outdoor);
        expect(find.byType(FloorTile), findsNWidgets(4));
      });

      testWidgets('$name says nothing when nothing changed', (tester) async {
        final container = await pumpFloorEditor(tester);
        await tap(tester, find.text('Private Room'));
        await leave(tester);
        await tester.pumpAndSettle();
        expect(location(container), '/tables');
        expect(toast(container), isNull);
        expect(container.read(floorAreaProvider), privateRoom);
      });
    }

    testWidgets('the till locking drops the draft', (tester) async {
      final server = FakeFloorServer();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      container.read(signedInStaffProvider.notifier).lock();
      await tester.pumpAndSettle();
      expect(location(container), '/lock');
      expect(toast(container), isNull);
      container.read(signedInStaffProvider.notifier).signIn(aisyah);
      await tester.pumpAndSettle();
      expect(location(container), '/tables');
      expect(find.byType(FloorEditBar), findsNothing);
      expect(server.saves, isEmpty);
    });

    testWidgets('the till locking while a save runs', (tester) async {
      final server = FakeFloorServer()..hold = Completer<void>();
      final container = await pumpFloorEditor(
        tester,
        overrides: server.overrides,
      );
      await addArea(tester);
      await tester.tap(find.text('Save layout'));
      await tester.pump();
      container.read(signedInStaffProvider.notifier).lock();
      await tester.pumpAndSettle();
      server.hold!.complete();
      await pumpUntil(
        tester,
        () => container.read(catalogProvider).value!.areas.length == 4,
      );
      expect(location(container), '/lock');
      expect(toast(container), isNull);
      expect(tester.takeException(), isNull);
    });
  });

  testWidgets('the Banquet Hall opens at its Fit of 60 %', (tester) async {
    await pumpFloorEditor(
      tester,
      catalog: floorCatalog(banquet: true),
      seated: const [],
      areaId: banquetHallId,
    );
    expect(tabOn(tester), 'Banquet Hall');
    for (var i = 1; i <= 32; i++) {
      expect(tileFinder('B$i'), findsOne);
    }
    expect(find.text('60%'), findsOne);
    expect(editorView(tester).far, isFalse);
  });
}
