// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pending_sync.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The commands waiting to be sent, in sequence order.

@ProviderFor(pendingCommands)
final pendingCommandsProvider = PendingCommandsProvider._();

/// The commands waiting to be sent, in sequence order.

final class PendingCommandsProvider
    extends
        $FunctionalProvider<
          AsyncValue<List<OutboxCommand>>,
          List<OutboxCommand>,
          Stream<List<OutboxCommand>>
        >
    with
        $FutureModifier<List<OutboxCommand>>,
        $StreamProvider<List<OutboxCommand>> {
  /// The commands waiting to be sent, in sequence order.
  PendingCommandsProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'pendingCommandsProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$pendingCommandsHash();

  @$internal
  @override
  $StreamProviderElement<List<OutboxCommand>> $createElement(
    $ProviderPointer pointer,
  ) => $StreamProviderElement(pointer);

  @override
  Stream<List<OutboxCommand>> create(Ref ref) {
    return pendingCommands(ref);
  }
}

String _$pendingCommandsHash() => r'abda94c2479d1ba3a2f8db76d665ed77a12caaad';

/// Orders made on this device that the server does not have yet, for the
/// offline banner and the top bar's "Offline (N)": the distinct orders the
/// pending commands change. Business day, drawer and clock commands are not
/// orders, so they don't count.

@ProviderFor(pendingSyncCount)
final pendingSyncCountProvider = PendingSyncCountProvider._();

/// Orders made on this device that the server does not have yet, for the
/// offline banner and the top bar's "Offline (N)": the distinct orders the
/// pending commands change. Business day, drawer and clock commands are not
/// orders, so they don't count.

final class PendingSyncCountProvider extends $FunctionalProvider<int, int, int>
    with $Provider<int> {
  /// Orders made on this device that the server does not have yet, for the
  /// offline banner and the top bar's "Offline (N)": the distinct orders the
  /// pending commands change. Business day, drawer and clock commands are not
  /// orders, so they don't count.
  PendingSyncCountProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'pendingSyncCountProvider',
        isAutoDispose: false,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$pendingSyncCountHash();

  @$internal
  @override
  $ProviderElement<int> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  int create(Ref ref) {
    return pendingSyncCount(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(int value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<int>(value),
    );
  }
}

String _$pendingSyncCountHash() => r'795780ecdbec161be0cd64ba6671160d64f85966';
