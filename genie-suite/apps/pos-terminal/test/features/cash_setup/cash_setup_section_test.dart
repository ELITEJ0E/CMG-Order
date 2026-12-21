import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/cash_setup/domain/cash_setup_section.dart';

void main() {
  test('each section is a child route of /cash-setup', () {
    expect(CashSetupSection.drawer.path, '/cash-setup');
    expect(CashSetupSection.history.path, '/cash-setup/history');
    expect(CashSetupSection.endOfDay.path, '/cash-setup/end-of-day');
    expect(CashSetupSection.devices.path, '/cash-setup/devices');
    expect(CashSetupSection.counter.path, '/cash-setup/counter');
  });

  test('a location names its section', () {
    for (final section in CashSetupSection.values) {
      expect(CashSetupSection.of(section.path), section);
    }
    expect(
      CashSetupSection.of('/cash-setup/end-of-day?x=1'),
      CashSetupSection.endOfDay,
    );
    expect(CashSetupSection.of('/takeaway'), isNull);
    expect(CashSetupSection.of('/cash-setupx'), isNull);
    expect(CashSetupSection.of('/cash-setup/nowhere'), isNull);
  });

  test('the rail groups the first three under Cash management', () {
    expect(
      [
        for (final section in CashSetupSection.values)
          if (section.isCashManagement) section,
      ],
      [
        CashSetupSection.drawer,
        CashSetupSection.history,
        CashSetupSection.endOfDay,
      ],
    );
  });
}
