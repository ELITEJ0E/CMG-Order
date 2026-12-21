import 'package:flutter_test/flutter_test.dart';
import 'package:pos_rules/pos_rules.dart';
import 'package:pos_terminal/features/staff/domain/staff_member.dart';

import '../../helpers/staff_fixtures.dart';

void main() {
  test('the chip, the rail and the avatar each have their form', () {
    expect(aisyah.initials, 'AR');
    expect(aisyah.shortName, 'Aisyah R.');
    expect(aisyah.firstName, 'Aisyah');
  });

  test('a single name stays whole', () {
    final staff = aisyah.copyWith(name: 'Wei');
    expect(staff.initials, 'W');
    expect(staff.firstName, 'Wei');
  });

  test('extra spaces do not count as names', () {
    expect(aisyah.copyWith(name: 'Tan  Mei Ling').initials, 'TM');
  });

  test('the role is read, and an unknown one kept as sent', () {
    expect(meiLing.knownRole, Role.assistantManager);
    expect(aisyah.copyWith(role: 'shift_lead').knownRole, isNull);
  });

  test("the server's permissions decide who may approve", () {
    expect(faizal.holds(Permission.startTrainingMode), isTrue);
    expect(aisyah.holds(Permission.startTrainingMode), isFalse);
    // A manager whose permissions the Back Office narrowed.
    expect(
      faizal.copyWith(permissions: ['refund']).holds(Permission.openDrawer),
      isFalse,
    );
  });
}
