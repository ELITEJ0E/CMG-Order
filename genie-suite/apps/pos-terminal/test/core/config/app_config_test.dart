import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/config/app_config.dart';

void main() {
  AppConfig parse(
    String apiBaseUrl, {
    String flavor = 'dev',
    bool debugBuild = true,
    String? buildFlavor,
  }) => AppConfig.parse(
    flavor: flavor,
    apiBaseUrl: apiBaseUrl,
    debugBuild: debugBuild,
    buildFlavor: buildFlavor,
  );

  test('a dev debug build may use plain HTTP to the dev machine', () {
    final config = parse('http://10.0.2.2:8004');
    expect(config.flavor, Flavor.dev);
    expect(
      config.terminalApiUrl.toString(),
      'http://10.0.2.2:8004/api/terminal/v1/',
    );
  });

  test('a trailing slash on the origin is fine', () {
    expect(
      parse('https://pos.example.com/', flavor: 'prod').terminalApiUrl,
      Uri.parse('https://pos.example.com/api/terminal/v1/'),
    );
  });

  test('staging may use plain HTTP until it has HTTPS', () {
    expect(
      parse(
        'http://192.0.2.37:8086',
        flavor: 'staging',
        debugBuild: false,
      ).terminalApiUrl,
      Uri.parse('http://192.0.2.37:8086/api/terminal/v1/'),
    );
  });

  test('plain HTTP is refused in prod and in a dev release build', () {
    expect(
      () => parse('http://10.0.2.2:8004', debugBuild: false),
      throwsA(isA<ConfigException>()),
    );
    expect(
      () => parse('http://pos.example.com', flavor: 'prod', debugBuild: false),
      throwsA(isA<ConfigException>()),
    );
  });

  test('an unknown or missing flavour is refused', () {
    expect(() => parse('https://a.example', flavor: ''), throwsConfig);
    expect(() => parse('https://a.example', flavor: 'qa'), throwsConfig);
  });

  test('the config must be the flavour the app was built as', () {
    expect(
      () => parse('https://a.example', flavor: 'prod', buildFlavor: 'dev'),
      throwsConfig,
    );
    expect(
      parse('https://a.example', flavor: 'prod', buildFlavor: 'prod').flavor,
      Flavor.prod,
    );
  });

  test('the URL must be an absolute http(s) origin', () {
    for (final url in [
      '',
      'pos.example.com',
      'ftp://pos.example.com',
      'https://pos.example.com/api',
      'https://pos.example.com?x=1',
      'https://pos.example.com#top',
    ]) {
      expect(() => parse(url, flavor: 'prod'), throwsConfig, reason: url);
    }
  });
}

final Matcher throwsConfig = throwsA(isA<ConfigException>());
