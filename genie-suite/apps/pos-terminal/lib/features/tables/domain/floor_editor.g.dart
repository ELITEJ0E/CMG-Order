// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'floor_editor.dart';

// **************************************************************************
// RiverpodGenerator
// **************************************************************************

// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, type=warning
/// The floor plan being edited (slice T9g call 3). It lives while the
/// editor's page watches it: leaving drops the draft. Nothing is kept on
/// the device; [save] sends the whole floor to the server.
///
/// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
/// [change] one that can't.

@ProviderFor(FloorEditor)
final floorEditorProvider = FloorEditorFamily._();

/// The floor plan being edited (slice T9g call 3). It lives while the
/// editor's page watches it: leaving drops the draft. Nothing is kept on
/// the device; [save] sends the whole floor to the server.
///
/// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
/// [change] one that can't.
final class FloorEditorProvider
    extends $NotifierProvider<FloorEditor, FloorEditorState> {
  /// The floor plan being edited (slice T9g call 3). It lives while the
  /// editor's page watches it: leaving drops the draft. Nothing is kept on
  /// the device; [save] sends the whole floor to the server.
  ///
  /// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
  /// [change] one that can't.
  FloorEditorProvider._({
    required FloorEditorFamily super.from,
    required FloorEditorStart super.argument,
  }) : super(
         retry: null,
         name: r'floorEditorProvider',
         isAutoDispose: true,
         dependencies: null,
         $allTransitiveDependencies: null,
       );

  @override
  String debugGetCreateSourceHash() => _$floorEditorHash();

  @override
  String toString() {
    return r'floorEditorProvider'
        ''
        '($argument)';
  }

  @$internal
  @override
  FloorEditor create() => FloorEditor();

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(FloorEditorState value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<FloorEditorState>(value),
    );
  }

  @override
  bool operator ==(Object other) {
    return other is FloorEditorProvider && other.argument == argument;
  }

  @override
  int get hashCode {
    return argument.hashCode;
  }
}

String _$floorEditorHash() => r'7f049e66707877ec8f91a1ae1910eab3231020c7';

/// The floor plan being edited (slice T9g call 3). It lives while the
/// editor's page watches it: leaving drops the draft. Nothing is kept on
/// the device; [save] sends the whole floor to the server.
///
/// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
/// [change] one that can't.

final class FloorEditorFamily extends $Family
    with
        $ClassFamilyOverride<
          FloorEditor,
          FloorEditorState,
          FloorEditorState,
          FloorEditorState,
          FloorEditorStart
        > {
  FloorEditorFamily._()
    : super(
        retry: null,
        name: r'floorEditorProvider',
        dependencies: null,
        $allTransitiveDependencies: null,
        isAutoDispose: true,
      );

  /// The floor plan being edited (slice T9g call 3). It lives while the
  /// editor's page watches it: leaving drops the draft. Nothing is kept on
  /// the device; [save] sends the whole floor to the server.
  ///
  /// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
  /// [change] one that can't.

  FloorEditorProvider call(FloorEditorStart start) =>
      FloorEditorProvider._(argument: start, from: this);

  @override
  String toString() => r'floorEditorProvider';
}

/// The floor plan being edited (slice T9g call 3). It lives while the
/// editor's page watches it: leaving drops the draft. Nothing is kept on
/// the device; [save] sends the whole floor to the server.
///
/// The edits are [FloorDraft]'s: [edit] runs one that can be refused,
/// [change] one that can't.

abstract class _$FloorEditor extends $Notifier<FloorEditorState> {
  late final _$args = ref.$arg as FloorEditorStart;
  FloorEditorStart get start => _$args;

  FloorEditorState build(FloorEditorStart start);
  @$mustCallSuper
  @override
  WhenComplete runBuild() {
    final ref = this.ref as $Ref<FloorEditorState, FloorEditorState>;
    final element =
        ref.element
            as $ClassProviderElement<
              AnyNotifier<FloorEditorState, FloorEditorState>,
              FloorEditorState,
              Object?,
              Object?
            >;
    return element.handleCreate(ref, () => build(_$args));
  }
}

/// What keeps the floor editor shut, or null.

@ProviderFor(floorEditBlock)
final floorEditBlockProvider = FloorEditBlockProvider._();

/// What keeps the floor editor shut, or null.

final class FloorEditBlockProvider
    extends
        $FunctionalProvider<FloorEditBlock?, FloorEditBlock?, FloorEditBlock?>
    with $Provider<FloorEditBlock?> {
  /// What keeps the floor editor shut, or null.
  FloorEditBlockProvider._()
    : super(
        from: null,
        argument: null,
        retry: null,
        name: r'floorEditBlockProvider',
        isAutoDispose: true,
        dependencies: null,
        $allTransitiveDependencies: null,
      );

  @override
  String debugGetCreateSourceHash() => _$floorEditBlockHash();

  @$internal
  @override
  $ProviderElement<FloorEditBlock?> $createElement($ProviderPointer pointer) =>
      $ProviderElement(pointer);

  @override
  FloorEditBlock? create(Ref ref) {
    return floorEditBlock(ref);
  }

  /// {@macro riverpod.override_with_value}
  Override overrideWithValue(FloorEditBlock? value) {
    return $ProviderOverride(
      origin: this,
      providerOverride: $SyncValueProvider<FloorEditBlock?>(value),
    );
  }
}

String _$floorEditBlockHash() => r'22aac6e2596a1a8f93a9dff9f3d0531c838a38a1';
