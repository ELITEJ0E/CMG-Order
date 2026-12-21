import 'dart:io';
import 'dart:typed_data';

import 'package:crypto/crypto.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/features/catalog/data/catalog_photo_store.dart';

import '../../helpers/fake_http.dart';
import '../../helpers/photos.dart';

void main() {
  final bytes = photoBytes('STK-001');
  final hash = sha256.convert(bytes).toString();
  final path = '/catalog-images/items/3/$hash.jpg';
  final apiBaseUrl = Uri.parse('http://10.0.2.2:8004');

  late Directory folder;
  late FakeAdapter adapter;
  late CatalogPhotoStore store;

  ResponseBody photo(
    Uint8List body, {
    int status = 200,
    Map<String, List<String>> headers = const {},
  }) => ResponseBody.fromBytes(
    body,
    status,
    headers: {
      Headers.contentTypeHeader: ['image/jpeg'],
      ...headers,
    },
  );

  setUp(() {
    folder = photoFolder();
    adapter = FakeAdapter((options) => photo(bytes));
    store = CatalogPhotoStore(
      directory: folder,
      dio: Dio()..httpClientAdapter = adapter,
      apiBaseUrl: apiBaseUrl,
    );
  });

  List<String> files() =>
      [for (final file in folder.listSync()) file.uri.pathSegments.last]
        ..sort();

  group('fileNameOf', () {
    test('is the SHA-256 of the URL as listed, with its image extension', () {
      final name = CatalogPhotoStore.fileNameOf(path);
      expect(name, '${sha256.convert(path.codeUnits)}.jpg');
      expect(CatalogPhotoStore.fileNameOf(path), name);
      expect(
        CatalogPhotoStore.fileNameOf('/catalog-images/items/3/a.PNG'),
        endsWith('.png'),
      );
      expect(
        CatalogPhotoStore.fileNameOf('/catalog-images/items/3/a.webp?v=1'),
        endsWith('.webp'),
      );
      expect(
        CatalogPhotoStore.fileNameOf('/catalog-images/items/3/a.gif'),
        hasLength(64),
      );
      expect(CatalogPhotoStore.fileNameOf('/photo'), hasLength(64));
    });
  });

  group('download', () {
    test('resolves a path against the API, sends no device token, and keeps '
        'the photo once its whole body is in', () async {
      final outcome = await store.download(path);

      expect(outcome, isA<PhotoStored>());
      final request = adapter.requests.single;
      expect(request.uri, Uri.parse('http://10.0.2.2:8004$path'));
      expect(
        request.headers.keys.map((k) => k.toLowerCase()),
        isNot(contains('authorization')),
      );
      expect(
        request.headers.keys.map((k) => k.toLowerCase()),
        isNot(contains('genie-request-id')),
      );
      expect(request.headers['Accept'], 'image/*');
      expect(files(), [CatalogPhotoStore.fileNameOf(path)]);
      expect(store.fileOf(path).readAsBytesSync(), bytes);
      expect(await store.names(), {CatalogPhotoStore.fileNameOf(path)});
    });

    test('fetches an absolute URL as it is', () async {
      final url = 'https://cdn.example.com/menu/$hash.jpg';

      expect(await store.download(url), isA<PhotoStored>());
      expect(adapter.requests.single.uri, Uri.parse(url));
    });

    test('a body that is not what its name says is kept nowhere, and is '
        'worth one more try', () async {
      adapter.respond = (options) => photo(photoBytes('STK-002'));

      final outcome = await store.download(path);

      expect(
        outcome,
        isA<PhotoTransientFailure>().having(
          (o) => o.hashMismatch,
          'hashMismatch',
          isTrue,
        ),
      );
      expect(files(), isEmpty);
    });

    test('a name that is not a content hash is not checked', () async {
      const url = '/catalog-images/items/3/steak.jpg';

      expect(await store.download(url), isA<PhotoStored>());
    });

    test('a 404 is refused for good', () async {
      adapter.respond = (options) => photo(Uint8List(0), status: 404);

      expect(await store.download(path), isA<PhotoPermanentFailure>());
      expect(files(), isEmpty);
    });

    test('a body over 2 MiB is refused for good, sent length or not', () async {
      final big = Uint8List(CatalogPhotoStore.maxBytes + 1);
      adapter.respond = (options) => photo(
        big,
        headers: {
          Headers.contentLengthHeader: ['${big.length}'],
        },
      );
      expect(await store.download(path), isA<PhotoPermanentFailure>());

      adapter.respond = (options) => photo(big);
      expect(await store.download(path), isA<PhotoPermanentFailure>());
      expect(files(), isEmpty);
    });

    test('a 503, a timeout and no connection are worth trying again', () async {
      adapter.respond = (options) => photo(Uint8List(0), status: 503);
      expect(await store.download(path), isA<PhotoTransientFailure>());

      adapter.respond = (options) => throw DioException.receiveTimeout(
        timeout: const Duration(seconds: 20),
        requestOptions: options,
      );
      expect(await store.download(path), isA<PhotoTransientFailure>());

      adapter.respond = unreachable;
      final outcome = await store.download(path);
      expect(outcome, isA<PhotoTransientFailure>());
      expect((outcome as PhotoTransientFailure).hashMismatch, isFalse);
      expect(files(), isEmpty);
    });
  });

  group('prune', () {
    test('deletes the files not listed and the half-written ones, and keeps '
        'the listed', () async {
      final other = '/catalog-images/items/3/${'0' * 64}.jpg';
      final kept = CatalogPhotoStore.fileNameOf(path);
      final dropped = CatalogPhotoStore.fileNameOf(other);
      for (final name in [kept, dropped, '$kept.part', 'stray.txt']) {
        File('${folder.path}/$name').writeAsBytesSync([1]);
      }

      final deleted = await store.prune([path]);

      expect(deleted, 3);
      expect(files(), [kept]);
      expect(await store.names(), {kept});
    });

    test('with nothing listed, deletes everything', () async {
      await store.download(path);

      await store.prune(const []);

      expect(files(), isEmpty);
    });
  });
}
