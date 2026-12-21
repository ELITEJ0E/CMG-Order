import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'app_config.g.dart';

/// The build's environment: dev (the backend on the dev machine), staging or
/// prod. Each is an Android product flavour with its own application ID.
enum Flavor { dev, staging, prod }

/// What a build is configured with, from `config/<flavour>.json` through
/// `--dart-define-from-file`.
@immutable
class AppConfig {
  const new({required this.flavor, required this.apiBaseUrl});

  /// Reads the build's `--dart-define`s and checks them, so a build with the
  /// wrong file, or an insecure URL, fails at start instead of at the first
  /// request.
  factory fromEnvironment() => AppConfig.parse(
    flavor: const String.fromEnvironment('FLAVOR'),
    apiBaseUrl: const String.fromEnvironment('API_BASE_URL'),
    debugBuild: kDebugMode,
    // The analyzer sees `appFlavor` as null, so it thinks this is the
    // default; at run time it is the flavour the APK was built as.
    // ignore: avoid_redundant_argument_values
    buildFlavor: appFlavor,
  );

  /// Checks a configuration. [buildFlavor] is the Android flavour the app was
  /// built as (`appFlavor`), when known.
  ///
  /// Throws a [ConfigException] if the flavour is unknown or disagrees with
  /// the build's, or the URL is not an absolute http(s) origin. Plain HTTP is
  /// allowed only in a dev debug build: Dart's HTTP client ignores Android's
  /// network security config, so this is where cleartext is refused.
  factory parse({
    required String flavor,
    required String apiBaseUrl,
    required bool debugBuild,
    String? buildFlavor,
  }) {
    final parsedFlavor = Flavor.values.asNameMap()[flavor];
    if (parsedFlavor == null) {
      throw ConfigException(
        'FLAVOR is "$flavor". Run with '
        '--dart-define-from-file=config/<dev|staging|prod>.json.',
      );
    }
    if (buildFlavor != null && buildFlavor != flavor) {
      throw ConfigException(
        'The app was built as the "$buildFlavor" flavour with '
        'config/$flavor.json: pass the same flavour to both.',
      );
    }

    final url = Uri.tryParse(apiBaseUrl);
    if (url == null ||
        !url.isAbsolute ||
        !{'http', 'https'}.contains(url.scheme) ||
        url.host.isEmpty ||
        (url.path.isNotEmpty && url.path != '/') ||
        url.hasQuery ||
        url.hasFragment) {
      throw ConfigException(
        'API_BASE_URL "$apiBaseUrl" is not an http(s) origin such as '
        'https://pos.example.com.',
      );
    }
    final cleartextAllowed =
        (parsedFlavor == Flavor.dev && debugBuild) ||
        parsedFlavor == Flavor.staging;
    if (url.scheme == 'http' && !cleartextAllowed) {
      throw ConfigException(
        'API_BASE_URL "$apiBaseUrl" is plain HTTP, which only staging and '
        'a dev debug build may use.',
      );
    }

    return AppConfig(
      flavor: parsedFlavor,
      apiBaseUrl: url.replace(path: ''),
    );
  }

  final Flavor flavor;

  /// The backend's origin, e.g. `http://10.0.2.2:8004`.
  final Uri apiBaseUrl;

  /// The base of the terminal API: `<origin>/api/terminal/v1/`.
  Uri get terminalApiUrl => apiBaseUrl.replace(path: '/api/terminal/v1/');

  @override
  bool operator ==(Object other) =>
      other is AppConfig &&
      other.flavor == flavor &&
      other.apiBaseUrl == apiBaseUrl;

  @override
  int get hashCode => Object.hash(flavor, apiBaseUrl);
}

class ConfigException implements Exception {
  const new(this.message);

  final String message;

  @override
  String toString() => 'ConfigException: $message';
}

/// The build's [AppConfig]. `main()` reads it once and overrides this.
@Riverpod(keepAlive: true)
AppConfig appConfig(Ref ref) => throw StateError(
  'appConfigProvider is set by main() (or a test) with overrideWithValue.',
);
