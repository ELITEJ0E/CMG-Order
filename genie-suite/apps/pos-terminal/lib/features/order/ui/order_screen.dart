import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/time/clock.dart';
import 'package:pos_terminal/features/availability/ui/availability_dialog.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';
import 'package:pos_terminal/features/order/domain/menu.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/order/ui/category_rail.dart';
import 'package:pos_terminal/features/order/ui/menu_grid.dart';
import 'package:pos_terminal/features/order/ui/order_actions.dart';
import 'package:pos_terminal/features/order/ui/ticket_panel.dart';
import 'package:pos_terminal/features/tables/ui/sent_line_dialog.dart';

/// The Order screen (c01, c02; b02 at a table). The category rail on the
/// left, the menu with Search in the middle, the ticket on the right. In the
/// side-rail layout (j01) the categories are a strip above the menu.
///
/// One screen, two tickets (slice T9d call 1): [source]'s, which every
/// action it starts is given, as the sheets and dialogs open above it. The
/// screen keeps only what has no record: the category picked and the search
/// text.
class OrderScreen extends ConsumerStatefulWidget {
  const new({required this.source, super.key});

  final TicketSource source;

  static const railWidth = 232.0;
  static const ticketWidth = 416.0;

  @override
  ConsumerState<OrderScreen> createState() => _OrderScreenState();
}

class _OrderScreenState extends ConsumerState<OrderScreen> {
  final _search = TextEditingController();
  String? _categoryId;
  Menu? _menu;

  @override
  void initState() {
    super.initState();
    _search.addListener(_searched);
  }

  @override
  void dispose() {
    _search
      ..removeListener(_searched)
      ..dispose();
    super.dispose();
  }

  void _searched() => setState(() {});

  Menu? _menuOf(Catalog? catalog) {
    if (catalog == null) return _menu = null;
    if (_menu?.catalog != catalog) _menu = Menu(catalog);
    return _menu;
  }

  void _select(String categoryId) {
    _search.clear();
    setState(() => _categoryId = categoryId);
  }

  @override
  Widget build(BuildContext context) {
    final tokens = PosTokens.of(context);
    final source = widget.source;
    final catalog = ref.watch(catalogProvider).value;
    final ticket = ref.watch(ticketControllerProvider(source));
    final now =
        ref.watch(wallClockProvider).value ?? ref.watch(clockProvider)();
    final sideRail =
        ref.watch(deviceSettingsControllerProvider.select((s) => s.layout)) ==
        NavLayout.sideRail;
    final menu = _menuOf(catalog);
    final gap = tokens.space.x4;

    final searching = _search.text.trim().isNotEmpty;
    final categoryId = menu == null
        ? null
        : menu.category(_categoryId ?? '')?.id ?? menu.first?.id;
    final shownCategory = searching ? null : categoryId;

    Widget grid(Menu menu, {Widget? top}) => MenuGrid(
      menu: menu,
      ticket: ticket,
      categoryId: categoryId,
      search: _search,
      now: now,
      top: top,
      onTapItem: (item) =>
          tapMenuItem(context, ref, menu, item, source: source),
      onClearSearch: _search.clear,
      onMarkUnavailable: () => showAvailability(context, ref),
    );

    final List<Widget> menuSide;
    if (menu == null) {
      menuSide = [const Expanded(child: NoMenu())];
    } else if (sideRail) {
      menuSide = [
        Expanded(
          child: grid(
            menu,
            top: CategoryStrip(
              menu: menu,
              selectedId: shownCategory,
              onSelect: _select,
            ),
          ),
        ),
      ];
    } else {
      menuSide = [
        SizedBox(
          width: OrderScreen.railWidth,
          child: CategoryRail(
            menu: menu,
            selectedId: shownCategory,
            onSelect: _select,
          ),
        ),
        SizedBox(width: gap),
        Expanded(child: grid(menu)),
      ];
    }

    return ColoredBox(
      color: tokens.colors.background,
      child: Padding(
        // `.k-ord`: 16 16 12 in either layout.
        padding: EdgeInsets.fromLTRB(gap, gap, gap, 12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ...menuSide,
            SizedBox(width: gap),
            SizedBox(
              width: OrderScreen.ticketWidth,
              child: TicketPanel(
                source: source,
                ticket: ticket,
                catalog: catalog,
                onSentLine: (line) => switch (source) {
                  TableTicket() => showSentLineDialog(
                    context,
                    ref,
                    source: source,
                    lineId: line.id,
                  ),
                  TakeawayTicket() => null,
                },
                onPrintBill: () => switch (source) {
                  TableTicket() => printTableBill(context, ref, source),
                  TakeawayTicket() => null,
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
