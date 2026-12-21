import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pos_terminal/app/router.dart';
import 'package:pos_terminal/core/l10n/l10n.dart';
import 'package:pos_terminal/core/settings/device_settings_store.dart';
import 'package:pos_terminal/core/theme/pos_theme.dart';
import 'package:pos_terminal/core/theme/pos_tokens.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/shell/domain/training_notice.dart';
import 'package:pos_terminal/features/shell/ui/connection_poller.dart';
import 'package:pos_terminal/features/sync/domain/order_book.dart';

class PosApp extends ConsumerWidget {
  const new({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final language = ref.watch(
      deviceSettingsControllerProvider.select((s) => s.language),
    );
    // The order book is kept awake for the whole run: the till's mode must be
    // followed on every screen, and nothing sells before it is read (T16).
    ref
      ..listen(orderBookProvider, (_, _) {})
      // Kept awake for the whole run, the lock included (T16b calls 5, 6).
      ..listen(trainingNoticesProvider, (_, _) {});
    return MaterialApp.router(
      routerConfig: ref.watch(routerProvider),
      onGenerateTitle: (context) => context.l10n.appTitle,
      theme: buildPosTheme(),
      locale: language.locale,
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      debugShowCheckedModeBanner: false,
      // Above every route: the connection check, and the toasts, which sit
      // over dialogs too (the prototype's toast is above its sheets).
      builder: (context, child) {
        final tokens = PosTokens.of(context);
        // The POS draws its own surfaces, with no Material widget to set the
        // text style; this is the one every text starts from.
        return DefaultTextStyle(
          style: tokens.text.sm.copyWith(color: tokens.colors.ink),
          child: ConnectionPoller(
            child: ToastHost(child: child ?? const SizedBox.shrink()),
          ),
        );
      },
    );
  }
}
