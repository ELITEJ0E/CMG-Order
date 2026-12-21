import 'package:flutter_test/flutter_test.dart';
import 'package:pos_terminal/core/format/search_fold.dart';

void main() {
  test('capitals and accents are set aside', () {
    expect(foldForSearch('Café LATTE'), 'cafe latte');
    expect(foldForSearch('CAFÉ'), 'cafe');
    // The accent typed apart from its letter.
    expect(foldForSearch('Cafe\u0301'), 'cafe');
    expect(foldForSearch('Phở bò'), 'pho bo');
    expect(foldForSearch('Crème Brûlée, Jalapeño'), 'creme brulee, jalapeno');
  });

  test('other scripts, digits and signs stay', () {
    expect(foldForSearch('拿铁 2 × 100%'), '拿铁 2 × 100%');
    expect(foldForSearch(''), '');
  });
}
