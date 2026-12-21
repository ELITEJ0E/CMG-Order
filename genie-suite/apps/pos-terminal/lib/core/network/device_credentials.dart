import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:riverpod_annotation/riverpod_annotation.dart';

part 'device_credentials.g.dart';

/// A pairing sent but not yet answered: the code, the device's name and the
/// `Idempotency-Key`, kept so a retry (after a lost answer, or after the
/// app was closed) is the same request, which the backend answers again with
/// the same device instead of refusing the used code.
@immutable
class PendingPairing {
  const new({
    required this.code,
    required this.idempotencyKey,
    required this.startedAt,
  });

  static PendingPairing? tryDecode(String? raw) {
    if (raw == null) return null;
    try {
      final json = jsonDecode(raw);
      if (json is! Map<String, Object?>) return null;
      final code = json['code'];
      final key = json['idempotency_key'];
      final at = json['started_at'];
      if (code is! String || key is! String || at is! String) return null;
      final startedAt = DateTime.tryParse(at);
      if (startedAt == null) return null;
      return PendingPairing(
        code: code,
        idempotencyKey: key,
        startedAt: startedAt,
      );
    } on FormatException {
      return null;
    }
  }

  /// How long a pairing code lives (`PairingCode::LIFETIME_MINUTES`): after
  /// that a retry can only fail, so the key is dropped.
  static const lifetime = Duration(minutes: 10);

  /// The code as normalised (8 characters, upper case).
  final String code;
  final String idempotencyKey;
  final DateTime startedAt;

  bool isLiveAt(DateTime now) => now.difference(startedAt) < lifetime;

  String encode() => jsonEncode({
    'code': code,
    'idempotency_key': idempotencyKey,
    'started_at': startedAt.toUtc().toIso8601String(),
  });

  @override
  bool operator ==(Object other) =>
      other is PendingPairing &&
      other.code == code &&
      other.idempotencyKey == idempotencyKey &&
      other.startedAt == startedAt;

  @override
  int get hashCode => Object.hash(code, idempotencyKey, startedAt);
}

/// Where the device keeps its secrets: the device token, and a pairing in
/// flight. On Android, encrypted with a key in the Keystore.
abstract interface class DeviceCredentials {
  Future<String?> readToken();

  Future<void> writeToken(String token);

  Future<PendingPairing?> readPendingPairing();

  Future<void> writePendingPairing(PendingPairing pairing);

  /// Forgets a pairing in flight (it succeeded, or its code expired).
  Future<void> clearPendingPairing();

  /// Forgets the token and any pairing in flight (a revoked device).
  Future<void> clear();
}

/// [DeviceCredentials] in `flutter_secure_storage`: Android's encrypted
/// storage, keyed in the Android Keystore.
///
/// The token is read from storage once and kept in memory: every request
/// asks for it, and this is the only thing that writes it.
class SecureDeviceCredentials implements DeviceCredentials {
  new([FlutterSecureStorage? storage])
    : _storage = storage ?? const FlutterSecureStorage();

  static const tokenKey = 'pos.device_token';
  static const pendingPairingKey = 'pos.pending_pairing';

  final FlutterSecureStorage _storage;
  Future<String?>? _token;

  @override
  Future<String?> readToken() => _token ??= _storage.read(key: tokenKey);

  @override
  Future<void> writeToken(String token) async {
    await _storage.write(key: tokenKey, value: token);
    _token = Future.syncValue(token);
  }

  @override
  Future<PendingPairing?> readPendingPairing() async =>
      PendingPairing.tryDecode(await _storage.read(key: pendingPairingKey));

  @override
  Future<void> writePendingPairing(PendingPairing pairing) =>
      _storage.write(key: pendingPairingKey, value: pairing.encode());

  @override
  Future<void> clear() async {
    _token = Future.syncValue(null);
    await _storage.delete(key: tokenKey);
    await _storage.delete(key: pendingPairingKey);
  }

  @override
  Future<void> clearPendingPairing() => _storage.delete(key: pendingPairingKey);
}

/// The device's secrets. `main()` uses [SecureDeviceCredentials]; tests
/// override it with an in-memory one.
@Riverpod(keepAlive: true)
DeviceCredentials deviceCredentials(Ref ref) => SecureDeviceCredentials();
