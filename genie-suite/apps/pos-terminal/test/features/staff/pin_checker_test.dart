import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/config/app_config.dart';
import 'package:pos_terminal/features/staff/domain/pin_checker.dart';

/// The backend's bcrypt hash of `142142` (cost 4, in the `$2b$` form).
const _hashOf142142 =
    r'$2b$04$FzcO7gK73vJRFw3P8qFXgOfQx03UVwvCOaOQeMnlbkBNu8uBH95le';

PinChecker _checkerFor(String flavor) {
  final container = ProviderContainer(
    overrides: [
      appConfigProvider.overrideWithValue(
        AppConfig.parse(
          flavor: flavor,
          apiBaseUrl: flavor == 'dev'
              ? 'http://10.0.2.2:8004'
              : 'https://pos.example.com',
          debugBuild: true,
        ),
      ),
    ],
  );
  addTearDown(container.dispose);
  return container.read(pinCheckerProvider);
}

void main() {
  group('a dev debug build', () {
    test('takes the dev PIN for any staff member', () async {
      final check = _checkerFor('dev');

      expect(await check(devBypassPin, _hashOf142142), isTrue);
    });

    test('still checks every other PIN against the hash', () async {
      final check = _checkerFor('dev');

      expect(await check('142142', _hashOf142142), isTrue);
      expect(await check('098098', _hashOf142142), isFalse);
    });
  });

  for (final flavor in ['staging', 'prod']) {
    test('a $flavor build has no dev PIN', () async {
      final check = _checkerFor(flavor);

      expect(await check(devBypassPin, _hashOf142142), isFalse);
      expect(await check('142142', _hashOf142142), isTrue);
    });
  }

  test('the dev PIN is one the PIN rules refuse, so nobody holds it', () {
    expect(devBypassPin, '111111');
  });
}
