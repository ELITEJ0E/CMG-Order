import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/core/widgets/reason_list.dart';
import 'package:pos_terminal/features/checkout/domain/payment_draft.dart';
import 'package:pos_terminal/features/checkout/domain/receipts.dart';
import 'package:pos_terminal/features/order/domain/item_options.dart';
import 'package:pos_terminal/features/order/domain/ticket_controller.dart';
import 'package:pos_terminal/features/order/domain/ticket_source.dart';
import 'package:pos_terminal/features/orders/domain/kitchen_queue.dart';
import 'package:pos_terminal/features/orders/domain/queue_actions.dart';
import 'package:pos_terminal/features/orders/domain/refunds.dart';
import 'package:pos_terminal/features/staff/domain/approval.dart';
import 'package:pos_terminal/features/tables/domain/table_actions.dart';

import 'catalog_fixtures.dart';
import 'till.dart';

/// Every kind of order command the till's screens send, but a member's
/// (refused in training), in `everyOrderAction`.
const everyOrderCommand = {
  'OrderOpened',
  'LinesAdded',
  'LineChanged',
  'LinesRemoved',
  'OrderNoteSet',
  'DiscountApplied',
  'DiscountRemoved',
  'OrderHeld',
  'OrderResumed',
  'SplitSet',
  'SplitCleared',
  'PaymentTaken',
  'RoundSent',
  'OrderCompleted',
  'ReceiptRequested',
  'RoundStatusSet',
  'RoundUncollected',
  'OrderRefunded',
  'OrderCancelled',
  'LinesTakeawaySet',
  'BillPrinted',
  'OrderMoved',
  'OrdersMerged',
  'LineVoided',
  'PaymentRefunded',
  'OrderVoided',
  'OrderSeated',
};

const _approval = Approval(approverId: managerId);
const _reason = ReasonChoice(id: 'r1', label: 'Customer changed their mind');
const _card = RecordedDraft(tender: Tender.card, approvalCode: 'A3');
const _senior = '01a2789f-b08c-766e-ac3e-d71226c80b6a';

/// Uses every order action of the screens' own controllers once, by the
/// staff member signed in, on whichever orders the till works on. The till
/// needs Hungry House's menu, and tables T3 to T8 free.
extension OrderDay on Till {
  Future<void> everyOrderAction() async {
    final catalog = (await this.catalog())!;
    TicketController at(TicketSource source) =>
        container.read(ticketControllerProvider(source).notifier);
    final counter = at(const TakeawayTicket());
    Future<TicketController> tableTicket(String name) async =>
        at(TableTicket((await table(name)).id));
    Future<OrderDocument> read(String id) async => (await book.read(id))!;
    Future<String> add(TicketController ticket, String code) async {
      final item = itemByCode(catalog, code);
      return (await ticket.addLine(
        item,
        ItemOptionsDraft.forNew(catalog, item),
      )).orderId;
    }

    // A takeaway, changed in every way, paid, cooked and refunded.
    final sold = await add(counter, 'BUR-001');
    await counter.setQuantity((await read(sold)).lines.single.id, 3);
    await add(counter, 'DES-003');
    await counter.removeLine((await read(sold)).lines.last.id);
    await counter.setNote('Pack sauces separately');
    await counter.applyDiscount(sold, _senior);
    await counter.removeDiscount(sold, _senior);
    await counter.hold();
    await counter.resume(sold);
    final split = await counter.setSplit(sold, SplitMode.amount, const []);
    await counter.clearSplit(sold, split.split!.id);
    await counter.pay(sold, _card);
    await requestReceipt(
      book,
      orderId: sold,
      kind: ReceiptKind.print,
      staffId: cashierId,
    );
    final queue = container.read(queueActionsProvider.notifier);
    await pumpEventQueue();
    final card = container
        .read(kitchenQueueProvider)!
        .newCards
        .firstWhere((card) => card.orderId == sold);
    await queue.move(card, RoundStatus.ready);
    await queue.move(card, RoundStatus.collected);
    await queue.undoCollected(card);
    await container
        .read(refundActionsProvider.notifier)
        .refundWhole(
          order: await read(sold),
          serverJson: null,
          reason: _reason,
          approval: _approval,
        );

    await add(counter, 'BUR-001');
    await counter.cancel('Duplicate order');

    // A table moved, joined by another, part paid and paid back.
    final t3 = await tableTicket('T3');
    final dining = await add(t3, 'BUR-001');
    await t3.send();
    await t3.setAllTakeaway(takeaway: true);
    await t3.printBill();
    final t5 = await tableTicket('T5');
    final joining = await add(t5, 'BUR-002');
    final tables = container.read(tableActionsProvider.notifier);
    await tables.move(orderId: dining, tableId: (await table('T4')).id);
    await tables.merge(sourceOrderId: joining, targetOrderId: dining);
    final t4 = await tableTicket('T4');
    await t4.voidLine((await read(dining)).lines.first.id, _reason, _approval);
    final byAmount = await t4.setSplit(dining, SplitMode.amount, const []);
    final partPaid = await t4.payPart(
      dining,
      _card,
      splitId: byAmount.split!.id,
      partId: null,
      amount: const Money.sen(100),
    );
    await container
        .read(refundActionsProvider.notifier)
        .refundPayment(
          orderId: dining,
          paymentId: partPaid.payments.single.id,
          reason: _reason,
          approval: _approval,
        );

    final t7 = await tableTicket('T7');
    await add(t7, 'BUR-001');
    await t7.voidOrder(_reason, _approval);

    await add(counter, 'BUR-001');
    await counter.seatAt((await table('T8')).id);
  }
}
