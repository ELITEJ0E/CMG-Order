import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/order/ui/ticket_line.dart';

import '../../helpers/queue_orders.dart';

void main() {
  test("an option's charge is on the ticket, not on a kitchen card", () {
    final line = queueOrder(
      1,
      rounds: [(RoundStatus.newRound, 0)],
      lines: [queueLine('SID-001', quantity: 2)],
    ).lines.single;
    final option = SoldOption(
      groupId: 'group',
      optionId: 'option',
      name: 'Truffle Mayo',
      price: const Money.sen(290),
      quantity: 2,
    );
    expect(optionNameText(option), '2× Truffle Mayo');
    expect(soldOptionText(line, option), '2× Truffle Mayo (+11.60)');
  });
}
