/// [text] as a search compares it: lower case, Latin letters without their
/// accents ("Café" and "CAFE" are both "cafe").
String foldForSearch(String text) {
  final folded = StringBuffer();
  for (final rune in text.toLowerCase().runes) {
    // Combining marks: an accent typed apart from its letter.
    if (rune >= 0x300 && rune <= 0x36F) continue;
    final letter = String.fromCharCode(rune);
    folded.write(_plain[letter] ?? letter);
  }
  return folded.toString();
}

final Map<String, String> _plain = {
  for (final MapEntry(key: plain, value: accented) in const {
    'a': 'àáâãäåāăąạảấầẩẫậắằẳẵặ',
    'ae': 'æ',
    'c': 'çćĉċč',
    'd': 'ďđ',
    'e': 'èéêëēĕėęěẹẻẽếềểễệ',
    'g': 'ĝğġģ',
    'h': 'ĥħ',
    'i': 'ìíîïĩīĭįıỉị',
    'j': 'ĵ',
    'k': 'ķ',
    'l': 'ĺļľŀł',
    'n': 'ñńņňŉ',
    'o': 'òóôõöøōŏőơọỏốồổỗộớờởỡợ',
    'oe': 'œ',
    'r': 'ŕŗř',
    's': 'śŝşšș',
    'ss': 'ß',
    't': 'ţťŧț',
    'u': 'ùúûüũūŭůűųưụủứừửữự',
    'w': 'ŵ',
    'y': 'ýÿŷỳỵỷỹ',
    'z': 'źżž',
  }.entries)
    for (final letter in accented.split('')) letter: plain,
};
