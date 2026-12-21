// The news of a tax invoice asked for here, told in a toast on any page
// (slice T17b2b, call 15).
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/settings/device_settings.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_news.dart';
import 'package:pos_terminal/features/tax_invoice/domain/tax_invoice_view.dart';

import '../../helpers/pump_app.dart';

void main() {
  Future<ProviderContainer> pump(
    WidgetTester tester, {
    AppLanguage language = AppLanguage.en,
  }) => pumpPosApp(tester, language: language);

  Future<void> tell(
    WidgetTester tester,
    ProviderContainer container,
    TaxInvoiceNews news,
  ) async {
    container.read(taxInvoiceNewsDeskProvider.notifier).state = news;
    await tester.pump();
  }

  void expectToast(ProviderContainer container, String text, ToastTone tone) {
    final toast = container.read(toastsProvider)!;
    expect((toast.text, toast.tone), (text, tone));
    expect(find.text(text), findsOne);
  }

  testWidgets('the number: success', (tester) async {
    final container = await pump(tester);
    await tell(
      tester,
      container,
      const TaxInvoiceIssuedNews(
        displayNumber: 'T1-0421',
        invoiceNumber: 'INV-2026-00418',
      ),
    );
    expectToast(
      container,
      'Tax invoice INV-2026-00418 issued',
      ToastTone.success,
    );
  });

  testWidgets('declined: not issued, failure', (tester) async {
    final container = await pump(tester);
    await tell(
      tester,
      container,
      const TaxInvoiceDeclinedNews(
        displayNumber: 'T1-0421',
        reason: TaxInvoiceReason.consolidated,
      ),
    );
    expectToast(
      container,
      'Order T1-0421: tax invoice not issued',
      ToastTone.failure,
    );
  });

  testWidgets('invalid: LHDN refused it, failure', (tester) async {
    final container = await pump(tester);
    await tell(
      tester,
      container,
      const TaxInvoiceInvalidNews(displayNumber: 'T1-0421'),
    );
    expectToast(
      container,
      'Order T1-0421: LHDN refused the tax invoice',
      ToastTone.failure,
    );
  });

  testWidgets("refused: the reason's words, failure; in training, its "
      'words', (tester) async {
    final container = await pump(tester);
    await tell(
      tester,
      container,
      const TaxInvoiceRefusedNews(
        displayNumber: 'T1-0421',
        reason: TaxInvoiceReason.exists,
      ),
    );
    final said = container.read(toastsProvider)!;
    expect(said.tone, ToastTone.failure);
    expect(said.text, isNotEmpty);
    expect(said.text, isNot(contains('T1-0421: tax invoice not issued')));
    expect(find.text(said.text), findsOne);
  });

  testWidgets('each news item toasts, one after another', (tester) async {
    final container = await pump(tester);
    await tell(
      tester,
      container,
      const TaxInvoiceInvalidNews(displayNumber: 'T1-0001'),
    );
    await tell(
      tester,
      container,
      const TaxInvoiceInvalidNews(displayNumber: 'T1-0002'),
    );
    expect(
      container.read(toastsProvider)!.text,
      'Order T1-0002: LHDN refused the tax invoice',
    );
  });
}
