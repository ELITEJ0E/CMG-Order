import 'dart:async';

import 'package:dio/dio.dart';
import 'package:package_info_plus/package_info_plus.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'app_version.g.dart';

/// The header that tells the backend which build is calling. Pairing's
/// description sends the same string.
const appVersionHeader = 'Genie-App-Version';

/// This build's version and build number, e.g. "0.1.0+1": the one place that
/// formats it, for the header and for pairing. Tests override it.
@Riverpod(keepAlive: true)
Future<String> appVersion(Ref ref) async {
  final package = await PackageInfo.fromPlatform();
  return package.buildNumber.isEmpty
      ? package.version
      : '${package.version}+${package.buildNumber}';
}

/// Puts `Genie-App-Version` on every request.
class AppVersionInterceptor extends Interceptor {
  new({required this.version});

  final Future<String> Function() version;

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    options.headers[appVersionHeader] = await version();
    handler.next(options);
  }
}
