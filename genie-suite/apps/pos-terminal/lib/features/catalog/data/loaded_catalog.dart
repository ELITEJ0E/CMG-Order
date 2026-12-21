import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:pos_terminal/features/catalog/data/catalog_repository.dart';
import 'package:pos_terminal/features/catalog/domain/catalog.dart';

/// The catalogue once its first value is in (null if none is stored yet).
///
/// A flow that needs the catalogue before any screen watches it (Cash &
/// Setup as the first stop after the app starts) cannot read
/// `catalogProvider.value`, which is null until then; and a bare `read` of
/// the stream's future leaves it unlistened, so it never delivers. This
/// listens while it waits.
extension LoadedCatalog on WidgetRef {
  Future<Catalog?> loadedCatalog() async {
    final subscription = listenManual(catalogProvider, (_, _) {});
    try {
      return await read(catalogProvider.future);
    } finally {
      subscription.close();
    }
  }
}
