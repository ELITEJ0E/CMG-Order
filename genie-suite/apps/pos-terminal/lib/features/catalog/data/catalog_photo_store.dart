import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

/// The catalogue's item photos, kept as files so the menu shows them with no
/// connection: one file per `image_url` the stored catalogue lists, named by
/// [fileNameOf]. The stored catalogue is the index (no table): a photo is
/// stored when its file exists.
///
/// A photo's URL names its content (B5p), so a stored file never needs
/// checking again. Downloads carry no device token: an `image_url` may be on
/// another host.
class CatalogPhotoStore {
  new({required this.directory, required this._dio, required this._apiBaseUrl});

  /// The backend's cap on an uploaded photo (`ItemImages`).
  static const int maxBytes = 2 * 1024 * 1024;

  /// The folder the photos are kept in.
  final Directory directory;
  final Dio _dio;
  final Uri _apiBaseUrl;

  static const _part = '.part';
  static const _extensions = {'.jpg', '.jpeg', '.png', '.webp'};
  static final _contentName = RegExp(r'^[0-9a-fA-F]{64}$');

  /// The file name of the photo at [imageUrl], as the catalogue lists it (a
  /// path, so pointing the app at another address keeps the files): its
  /// SHA-256 in hex, with the URL path's extension when it is an image's.
  static String fileNameOf(String imageUrl) {
    final hash = sha256.convert(utf8.encode(imageUrl)).toString();
    final extension = _extensionOf(Uri.tryParse(imageUrl)?.path ?? '');
    return _extensions.contains(extension) ? '$hash$extension' : hash;
  }

  /// The stored photo for [imageUrl]; whether it exists is the caller's.
  File fileOf(String imageUrl) =>
      File('${directory.path}/${fileNameOf(imageUrl)}');

  /// The names of the photos stored (no half-written ones).
  Future<Set<String>> names() async => {
    await for (final entry in directory.list())
      if (entry is File && !_nameOf(entry).endsWith(_part)) _nameOf(entry),
  };

  /// Deletes every file that is not the photo of one of [listedUrls], and
  /// every half-written one. Gives how many it deleted.
  Future<int> prune(Iterable<String> listedUrls) async {
    final keep = {for (final url in listedUrls) fileNameOf(url)};
    var deleted = 0;
    await for (final entry in directory.list()) {
      if (entry is! File) continue;
      final name = _nameOf(entry);
      if (keep.contains(name) && !name.endsWith(_part)) continue;
      try {
        await entry.delete();
        deleted++;
      } on FileSystemException {
        // Gone already, or not ours to delete: the next fill tries again.
      }
    }
    return deleted;
  }

  /// Downloads the photo at [imageUrl] (resolved against the API's address)
  /// and keeps it, once its status, size and content name check out.
  Future<PhotoDownload> download(String imageUrl) async {
    final Uri uri;
    try {
      uri = _apiBaseUrl.resolve(imageUrl);
    } on FormatException {
      return PhotoPermanentFailure(imageUrl);
    }
    if (uri.scheme != 'http' && uri.scheme != 'https') {
      return PhotoPermanentFailure(imageUrl);
    }

    final Uint8List bytes;
    try {
      final response = await _dio.getUri<ResponseBody>(
        uri,
        options: Options(
          responseType: ResponseType.stream,
          headers: {'Accept': 'image/*'},
          validateStatus: (_) => true,
        ),
      );
      final status = response.statusCode ?? 0;
      final body = response.data;
      if (status != 200 || body == null) {
        unawaited(body?.stream.drain<void>());
        return status >= 400 && status < 500
            ? PhotoPermanentFailure(imageUrl)
            : PhotoTransientFailure(imageUrl);
      }
      final length = int.tryParse(
        response.headers.value(Headers.contentLengthHeader) ?? '',
      );
      if (length != null && length > maxBytes) {
        unawaited(body.stream.drain<void>());
        return PhotoPermanentFailure(imageUrl);
      }
      final read = await _readAtMost(body.stream, maxBytes);
      if (read == null) return PhotoPermanentFailure(imageUrl);
      bytes = read;
    } on DioException {
      return PhotoTransientFailure(imageUrl);
    } on SocketException {
      return PhotoTransientFailure(imageUrl);
    } on HttpException {
      return PhotoTransientFailure(imageUrl);
    } on TimeoutException {
      return PhotoTransientFailure(imageUrl);
    }

    final stem = _stemOf(uri.path);
    if (_contentName.hasMatch(stem) &&
        sha256.convert(bytes).toString() != stem.toLowerCase()) {
      return PhotoTransientFailure(imageUrl, hashMismatch: true);
    }

    final name = fileNameOf(imageUrl);
    final part = File('${directory.path}/$name$_part');
    try {
      await part.writeAsBytes(bytes, flush: true);
      await part.rename('${directory.path}/$name');
    } on FileSystemException {
      return PhotoTransientFailure(imageUrl);
    }
    return PhotoStored(imageUrl, name: name);
  }

  /// The whole of [stream], or null once it runs past [limit] bytes (the rest
  /// is not read).
  static Future<Uint8List?> _readAtMost(
    Stream<Uint8List> stream,
    int limit,
  ) async {
    final builder = BytesBuilder(copy: false);
    await for (final chunk in stream) {
      builder.add(chunk);
      if (builder.length > limit) return null;
    }
    return builder.takeBytes();
  }

  static String _nameOf(File file) => file.uri.pathSegments.last;

  static String _extensionOf(String path) {
    final last = path.split('/').last;
    final dot = last.lastIndexOf('.');
    return dot < 0 ? '' : last.substring(dot).toLowerCase();
  }

  static String _stemOf(String path) {
    final last = path.split('/').last;
    final dot = last.lastIndexOf('.');
    return dot < 0 ? last : last.substring(0, dot);
  }
}

/// What came of downloading one photo.
@immutable
sealed class PhotoDownload {
  const new(this.imageUrl);

  /// The URL as the catalogue lists it.
  final String imageUrl;
}

/// Downloaded and kept, as [name].
final class PhotoStored extends PhotoDownload {
  const new(super.imageUrl, {required this.name});

  final String name;
}

/// Not to be asked for again while the catalogue lists it: a 4xx, a body
/// over [CatalogPhotoStore.maxBytes], or a URL the app cannot fetch.
final class PhotoPermanentFailure extends PhotoDownload {
  const new(super.imageUrl);
}

/// Worth trying again later: no connection, a timeout, a 5xx, a full disk,
/// or a body whose content is not what its name says ([hashMismatch]: a
/// second one is permanent, the caller's to count).
final class PhotoTransientFailure extends PhotoDownload {
  const new(super.imageUrl, {this.hashMismatch = false});

  final bool hashMismatch;
}
