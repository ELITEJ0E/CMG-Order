import 'dart:math' as math;
import 'dart:ui' as ui;

import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';

/// A [FileImage] decoded no larger than it takes to cover a [width] ×
/// [height] box (device pixels) with `BoxFit.cover`: its shorter side to the
/// box, the aspect kept, never upscaled. A photo of any size and shape then
/// takes a slot's memory, not the file's, and stays sharp when cropped
/// (`cacheWidth` alone would decode a landscape photo short of the box's
/// height and blur it when covered).
@immutable
class CoverFileImage extends FileImage {
  const new(super.file, {required this.width, required this.height});

  final int width;
  final int height;

  @override
  Future<CoverFileImage> obtainKey(ImageConfiguration configuration) =>
      SynchronousFuture<CoverFileImage>(this);

  @override
  ImageStreamCompleter loadImage(FileImage key, ImageDecoderCallback decode) =>
      super.loadImage(
        key,
        (buffer, {getTargetSize}) => decode(buffer, getTargetSize: _cover),
      );

  ui.TargetImageSize _cover(int intrinsicWidth, int intrinsicHeight) {
    final scale = math.max(width / intrinsicWidth, height / intrinsicHeight);
    if (scale >= 1) {
      return ui.TargetImageSize(width: intrinsicWidth, height: intrinsicHeight);
    }
    return ui.TargetImageSize(
      width: (intrinsicWidth * scale).ceil(),
      height: (intrinsicHeight * scale).ceil(),
    );
  }

  @override
  bool operator ==(Object other) =>
      other is CoverFileImage &&
      other.file.path == file.path &&
      other.scale == scale &&
      other.width == width &&
      other.height == height;

  @override
  int get hashCode => Object.hash(file.path, scale, width, height);

  @override
  String toString() =>
      '${objectRuntimeType(this, 'CoverFileImage')}'
      '("${file.path}", scale: $scale, cover: $width×$height)';
}
