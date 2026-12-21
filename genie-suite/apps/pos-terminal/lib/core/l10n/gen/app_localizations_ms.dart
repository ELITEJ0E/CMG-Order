// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Malay (`ms`).
class AppLocalizationsMs extends AppLocalizations {
  AppLocalizationsMs([String locale = 'ms']) : super(locale);

  @override
  String get appTitle => 'Genie POS';

  @override
  String get navTables => 'Meja';

  @override
  String get navTakeaway => 'Bungkus';

  @override
  String get navOrders => 'Pesanan';

  @override
  String get navCashSetup => 'Tunai & Tetapan';

  @override
  String get navCashSetupShort => 'Tetapan';

  @override
  String get navLock => 'Kunci';

  @override
  String get navPages => 'Halaman';

  @override
  String navOrdersBadge(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pesanan baharu',
    );
    return '$_temp0';
  }

  @override
  String get statusOnline => 'Dalam talian';

  @override
  String get statusOffline => 'Luar talian';

  @override
  String statusOfflinePending(int count) {
    return 'Luar talian ($count)';
  }

  @override
  String get statusConnecting => 'Menyambung';

  @override
  String get bannerTraining =>
      'Mod latihan: pesanan latihan tidak dikira sebagai jualan dan tidak membuka laci tunai';

  @override
  String bannerOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other:
          'Luar talian sejak $time. Tunai dan cetakan dapur masih berfungsi, dan $pending pesanan menunggu untuk disegerakkan.',
      zero: 'Luar talian sejak $time. Tunai dan cetakan dapur masih berfungsi.',
    );
    return '$_temp0';
  }

  @override
  String bannerTrainingOffline(int pending, String time) {
    String _temp0 = intl.Intl.pluralLogic(
      pending,
      locale: localeName,
      other:
          'Mod latihan, luar talian sejak $time. $pending pesanan menunggu untuk disegerakkan.',
      zero: 'Mod latihan, luar talian sejak $time.',
    );
    return '$_temp0';
  }

  @override
  String get bannerEndTraining => 'Tamatkan latihan';

  @override
  String get toastUndo => 'Buat asal';

  @override
  String get dialogClose => 'Tutup';

  @override
  String get settingsCounterModes => 'Kaunter & mod';

  @override
  String get settingsLanguage => 'Bahasa';

  @override
  String get settingsLayout => 'Susun atur';

  @override
  String get settingsLayoutTopBar => 'Bar atas';

  @override
  String get settingsLayoutSideRail => 'Menu sisi';

  @override
  String get actionCancel => 'Batal';

  @override
  String get pinClear => 'Kosongkan';

  @override
  String get pinDelete => 'Padam';

  @override
  String pinDotsLabel(int filled, int length) {
    return '$filled daripada $length digit dimasukkan';
  }

  @override
  String pinWrong(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: 'PIN salah, tinggal $triesLeft cubaan',
    );
    return '$_temp0';
  }

  @override
  String get pinLocked =>
      'Terlalu banyak cubaan. Minta pengurus log masuk untuk anda.';

  @override
  String get roleCashier => 'Juruwang';

  @override
  String get roleKitchenCrew => 'Kru dapur';

  @override
  String get roleAssistantManager => 'Penolong pengurus';

  @override
  String get roleOutletManager => 'Pengurus cawangan';

  @override
  String get lockDayOpen => 'Hari perniagaan dibuka';

  @override
  String lockDayStillOpen(String weekday) {
    return '$weekday masih dibuka';
  }

  @override
  String get lockDayClosed => 'Hari perniagaan ditutup';

  @override
  String lockNextDay(String day) {
    return 'Hari perniagaan seterusnya: $day';
  }

  @override
  String get lockKpiTables => 'Meja berpenghuni';

  @override
  String get lockKpiOnline => 'Pesanan dalam talian menunggu';

  @override
  String get lockKpiKitchen => 'Dalam giliran dapur';

  @override
  String get lockKpiStaff => 'Staf bertugas';

  @override
  String get lockKpiNone => '–';

  @override
  String get lockSwitch => 'Tukar';

  @override
  String lockSwitchLabel(String name) {
    return 'Log masuk sebagai $name. Ketik untuk memilih orang lain.';
  }

  @override
  String get lockNoStaff =>
      'Belum ada staf di tablet ini. Senarai staf dimuat turun apabila tablet dalam talian.';

  @override
  String lockPreviousDayTitle(String weekday) {
    return '$weekday masih dibuka';
  }

  @override
  String lockPreviousDayBody(String day) {
    return 'Minta pengurus menutup $day sebelum log masuk.';
  }

  @override
  String lockPreviousDayClose(String weekday) {
    return 'Tutup $weekday';
  }

  @override
  String get lockSummaryReport => 'Laporan ringkasan';

  @override
  String get lockEndOfDay => 'Tutup hari';

  @override
  String closeDayWhat(String day) {
    return 'Tutup hari perniagaan $day supaya staf boleh log masuk.';
  }

  @override
  String get approveEndOfDay => 'Luluskan tutup hari';

  @override
  String openDayWhat(String day) {
    return 'Buka hari perniagaan ($day)';
  }

  @override
  String get approveAndOpen => 'Luluskan dan buka';

  @override
  String dayOpenedToast(String day) {
    return 'Hari perniagaan dibuka: $day';
  }

  @override
  String dayClosedBody(String day) {
    return '$day sudah ditutup. Buka hari perniagaan seterusnya untuk menerima pesanan.';
  }

  @override
  String get dayClosedFirst =>
      'Belum ada hari perniagaan dibuka. Buka satu untuk menerima pesanan.';

  @override
  String dayClosedOpen(String day) {
    return 'Buka hari perniagaan ($day)';
  }

  @override
  String get approvalTitle => 'Kelulusan pengurus';

  @override
  String get approvalReason => 'Sebab';

  @override
  String get approvalRequired => 'Wajib';

  @override
  String get approvalSelected => 'Dipilih';

  @override
  String get approvalManagerPin => 'PIN pengurus';

  @override
  String get approvalApprove => 'Luluskan';

  @override
  String get approvalLocked => 'Terlalu banyak cubaan. Pilih pengurus lain.';

  @override
  String get approvalNoManagers =>
      'Tiada sesiapa dalam senarai staf tablet ini boleh meluluskan ini.';

  @override
  String get approveTraining => 'Luluskan mod latihan';

  @override
  String trainingWhat(String counter) {
    return 'Mulakan mod latihan di $counter.';
  }

  @override
  String get staffMenuChangePin => 'Tukar PIN saya';

  @override
  String get staffMenuClock => 'Masuk / keluar kerja';

  @override
  String get changePinCurrent => 'PIN semasa';

  @override
  String get changePinNew => 'PIN baharu';

  @override
  String get changePinConfirm => 'Sahkan PIN baharu';

  @override
  String get changePinNote =>
      '6 digit. PIN yang terlupa boleh ditetapkan semula di Back Office.';

  @override
  String get changePinOffline => 'Menukar PIN memerlukan sambungan.';

  @override
  String get changePinMismatch => 'Tidak sepadan dengan PIN baharu.';

  @override
  String get changePinSave => 'Simpan PIN baharu';

  @override
  String get changePinDone => 'PIN ditukar';

  @override
  String changePinWrongCurrent(int triesLeft) {
    String _temp0 = intl.Intl.pluralLogic(
      triesLeft,
      locale: localeName,
      other: 'PIN semasa salah, tinggal $triesLeft cubaan',
      zero: 'PIN semasa salah. Menukar PIN dikunci untuk beberapa minit.',
    );
    return '$_temp0';
  }

  @override
  String changePinLocked(int minutes) {
    String _temp0 = intl.Intl.pluralLogic(
      minutes,
      locale: localeName,
      other: 'Terlalu banyak PIN salah. Cuba lagi dalam $minutes minit.',
    );
    return '$_temp0';
  }

  @override
  String get changePinNotChanged => 'PIN anda tidak ditukar. Cuba lagi.';

  @override
  String get changePinNoAnswer =>
      'Tiada jawapan daripada pelayan. PIN anda mungkin telah ditukar: cuba apabila dalam talian.';

  @override
  String changePinFailed(String code) {
    return 'Tidak dapat menukar PIN ($code).';
  }

  @override
  String get pinRuleSixDigits => 'PIN ialah 6 digit.';

  @override
  String get pinRuleSameDigit =>
      'Gunakan digit berlainan, bukan satu digit berulang.';

  @override
  String get pinRuleSequential => 'Bukan urutan seperti 123456 atau 654321.';

  @override
  String get pairingBrandTitle => 'Sediakan tablet ini';

  @override
  String get pairingStep1 => 'Di Back Office, buka Peranti.';

  @override
  String get pairingStep2 => 'Pilih kaunter tablet ini dan buat kod pasangan.';

  @override
  String get pairingStep3 =>
      'Taip kod di sini. Ia sah sekali sahaja, selama 10 minit.';

  @override
  String get pairingBrandFoot =>
      'Tablet dipasangkan sekali sahaja. Untuk memindahkannya ke kaunter lain, batalkan di Back Office dan pasangkan semula.';

  @override
  String get pairingTitle => 'Pasangkan tablet ini';

  @override
  String get pairingBody =>
      'Masukkan kod 8 aksara yang dipaparkan di Back Office.';

  @override
  String get pairingHint => '8 aksara';

  @override
  String get pairingPair => 'Pasangkan tablet';

  @override
  String get pairingBusy => 'Sedang dipasangkan…';

  @override
  String get pairingDoneTitle => 'Tablet dipasangkan';

  @override
  String pairingDoneBody(String counter, String outlet) {
    return 'Tablet ini ialah $counter di $outlet.';
  }

  @override
  String get pairingContinue => 'Teruskan';

  @override
  String get pairingErrorInvalid =>
      'Kod itu tidak sah. Kod sah sekali sahaja, selama 10 minit: buat kod baharu di Back Office.';

  @override
  String get pairingErrorCounterHasDevice =>
      'Kaunter itu sudah mempunyai tablet. Batalkan tablet lama di Back Office (Peranti) dahulu, kemudian buat kod baharu.';

  @override
  String get pairingErrorNotEntitled =>
      'Perniagaan ini tidak melanggan Genie POS. Hubungi pentadbir anda.';

  @override
  String get pairingErrorTooMany =>
      'Terlalu banyak cubaan. Tunggu seminit, kemudian cuba lagi.';

  @override
  String get pairingErrorOffline =>
      'Tidak dapat menghubungi Genie. Semak Wi-Fi tablet, kemudian cuba lagi.';

  @override
  String pairingErrorOther(String code) {
    return 'Pemasangan tidak berjaya ($code). Cuba lagi.';
  }

  @override
  String syncBackOnline(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Kembali dalam talian, $count pesanan disegerakkan',
      one: 'Kembali dalam talian, 1 pesanan disegerakkan',
    );
    return '$_temp0';
  }

  @override
  String get bannerSyncBlocked =>
      'Pesanan tidak disegerakkan. Pengurus boleh menyemak Peranti.';

  @override
  String get bannerUpdateRequired =>
      'Kemas kini aplikasi. Jualan masih disegerakkan.';

  @override
  String dayOpenFailed(String code) {
    return 'Tidak dapat membuka hari perniagaan ($code).';
  }

  @override
  String get settingsMenuSync => 'Penyegerakan menu';

  @override
  String settingsMenuSynced(String time) {
    return 'Disegerakkan $time';
  }

  @override
  String get settingsMenuNotSynced => 'Belum disegerakkan';

  @override
  String get settingsSyncNow => 'Segerakkan sekarang';

  @override
  String get syncNeedsConnection =>
      'Penyegerakan memerlukan sambungan. Cuba lagi apabila dalam talian.';

  @override
  String get syncFailed => 'Tidak dapat menyegerak. Cuba lagi.';

  @override
  String menuUpdated(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Menu dikemas kini ($count item)',
      one: 'Menu dikemas kini (1 item)',
    );
    return '$_temp0';
  }

  @override
  String get menuUpToDate => 'Menu sudah terkini';

  @override
  String get pairingUnsentTitle => 'Pesanan belum disegerakkan';

  @override
  String pairingUnsentBody(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          '$count pesanan yang dibuat sebelum tablet ini dibatalkan belum disegerakkan. Berpasangan di cawangan yang sama akan menghantarnya; kod dari cawangan lain akan membuangnya.',
      one: '1 pesanan yang dibuat sebelum tablet ini dibatalkan belum disegerakkan. Berpasangan di cawangan yang sama akan menghantarnya; kod dari cawangan lain akan membuangnya.',
    );
    return '$_temp0';
  }

  @override
  String get pairingUnsentContinue => 'Pasangkan tablet';

  @override
  String stepperLess(String item) {
    return 'Kurangkan satu $item';
  }

  @override
  String stepperMore(String item) {
    return 'Tambah satu $item';
  }

  @override
  String orderTitle(String number) {
    return 'Pesanan $number';
  }

  @override
  String get orderTakeaway => 'Bungkus';

  @override
  String get orderDineIn => 'Makan di sini';

  @override
  String get orderMoreActions => 'Tindakan lain';

  @override
  String get orderAddMember => 'Tambah ahli';

  @override
  String get orderMemberHint => 'Mata ganjaran dan baucar';

  @override
  String get orderMemberFind => 'Cari';

  @override
  String get orderAddNote => 'Tambah nota pesanan';

  @override
  String get orderNewNotSent => 'Baharu, belum dihantar';

  @override
  String orderItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count item',
      one: '1 item',
    );
    return '$_temp0';
  }

  @override
  String get orderEmptyTitle => 'Tiket kosong';

  @override
  String get orderEmptyBody => 'Ketik item untuk menambahnya.';

  @override
  String orderTaxChip(String rate) {
    return '+SST $rate';
  }

  @override
  String get orderSubtotal => 'Jumlah kecil';

  @override
  String orderTax(String rate) {
    return 'SST $rate';
  }

  @override
  String orderServiceCharge(String rate) {
    return 'Caj perkhidmatan $rate';
  }

  @override
  String get orderHold => 'Tahan';

  @override
  String get orderPay => 'Bayar';

  @override
  String orderPayTotal(String total) {
    return 'Bayar $total';
  }

  @override
  String orderPayLeft(String amount) {
    return 'Bayar baki $amount';
  }

  @override
  String get orderItemsFixed =>
      'Sebahagian pesanan ini sudah dibayar, jadi itemnya tidak boleh diubah';

  @override
  String get orderSearchClear => 'Kosongkan carian';

  @override
  String get orderSearchResults => 'Hasil carian';

  @override
  String orderFound(int count) {
    return '$count ditemui';
  }

  @override
  String orderNoMatchTitle(String query) {
    return 'Tiada item sepadan dengan “$query”';
  }

  @override
  String get orderNoMatchBody => 'Cuba nama lain, atau kosongkan carian.';

  @override
  String get orderSoldOut => 'Habis dijual';

  @override
  String orderDaypart(String name, String hours) {
    return '$name, $hours';
  }

  @override
  String orderSoldOutTry(String item, String other) {
    return '$item sudah habis. Cuba $other.';
  }

  @override
  String orderSoldOutAlone(String item) {
    return '$item sudah habis.';
  }

  @override
  String orderServedDuring(String item, String name, String hours) {
    return '$item dihidangkan semasa $name ($hours)';
  }

  @override
  String orderItemAdded(String item, String price) {
    return '$item ditambah ($price)';
  }

  @override
  String get orderItemUpdated => 'Item dikemas kini';

  @override
  String orderRefused(String code) {
    return 'Perubahan itu tidak dibuat ($code)';
  }

  @override
  String orderGone(String number) {
    return 'Pesanan $number tiada lagi pada tiket ini';
  }

  @override
  String get orderNoMenu =>
      'Menu belum dimuatkan. Ia dimuatkan apabila tablet dalam talian.';

  @override
  String orderHeld(String number) {
    return 'Pesanan $number ditahan. Cari di bawah Pesanan ditahan pada menu ⋯';
  }

  @override
  String orderResumed(String number) {
    return 'Pesanan $number kembali pada tiket';
  }

  @override
  String get orderCancelled => 'Pesanan dibatalkan dan disimpan dalam sejarah';

  @override
  String orderMenuHeld(int count) {
    return 'Pesanan ditahan ($count)';
  }

  @override
  String get orderMenuClearNew => 'Kosongkan item baharu';

  @override
  String get orderMenuCancel => 'Batalkan pesanan';

  @override
  String get heldTitle => 'Pesanan ditahan';

  @override
  String heldSubtitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pesanan ditahan',
      one: '1 pesanan ditahan',
    );
    return '$_temp0';
  }

  @override
  String heldRow(int count, String number, String total) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Pesanan $number, $count item, $total',
      one: 'Pesanan $number, 1 item, $total',
    );
    return '$_temp0';
  }

  @override
  String heldAt(String time) {
    return 'Ditahan $time';
  }

  @override
  String get cancelTitle => 'Batalkan pesanan ini?';

  @override
  String cancelBody(String number) {
    return 'Pesanan $number belum dibayar dan akan direkodkan sebagai dibatalkan.';
  }

  @override
  String get cancelReason => 'Sebab';

  @override
  String get cancelRequired => 'Wajib';

  @override
  String get cancelSelected => 'Dipilih';

  @override
  String get cancelKeep => 'Kekalkan pesanan';

  @override
  String clearTitle(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Kosongkan $count item baharu?',
      one: 'Kosongkan 1 item baharu?',
    );
    return '$_temp0';
  }

  @override
  String get clearKeep => 'Kekalkan';

  @override
  String get clearConfirm => 'Kosongkan';

  @override
  String get noteTitle => 'Nota pesanan';

  @override
  String get noteSubtitle => 'Dicetak pada tiket dapur untuk seluruh pesanan';

  @override
  String get notePlaceholder => 'cth. bungkus sos berasingan, nota alahan';

  @override
  String get noteRemove => 'Buang nota';

  @override
  String get noteCancel => 'Batal';

  @override
  String get noteSave => 'Simpan nota';

  @override
  String get noteSaved => 'Nota pesanan disimpan';

  @override
  String get noteRemoved => 'Nota pesanan dibuang';

  @override
  String get diningTitle => 'Pilihan makan';

  @override
  String get diningSubtitle => 'Makan di sini menempatkan pesanan ini di meja.';

  @override
  String get itemNote => 'Nota item';

  @override
  String get itemNotePlaceholder => 'cth. sos diasingkan';

  @override
  String get itemSelected => 'Pilihan dipilih';

  @override
  String get itemIncluded => 'Termasuk';

  @override
  String get itemQuantity => 'Kuantiti';

  @override
  String itemAdd(String price) {
    return 'Tambah ke pesanan, $price';
  }

  @override
  String itemUpdate(String price) {
    return 'Kemas kini item, $price';
  }

  @override
  String itemRemove(String item) {
    return 'Buang $item';
  }

  @override
  String itemComplete(int count) {
    return '$count daripada $count lengkap';
  }

  @override
  String itemRequiredCount(int have, int count) {
    return 'Wajib, $have daripada $count';
  }

  @override
  String itemOptionalCount(int have, int count) {
    return 'Pilihan, $have daripada $count';
  }

  @override
  String itemChooseMore(String group, int count) {
    return '$group: pilih $count lagi';
  }

  @override
  String get itemNoOptions => 'Item ini tiada pilihan';

  @override
  String itemEdit(String item) {
    return 'Sunting $item';
  }

  @override
  String orderItemRemoved(String item) {
    return '$item dibuang';
  }

  @override
  String get orderSearchMenu => 'Cari menu';

  @override
  String get orderAllCategories => 'Semua kategori';

  @override
  String checkoutOrderTitle(String number) {
    return 'Pesanan $number';
  }

  @override
  String get checkoutTakeaway => 'Bawa pulang';

  @override
  String get checkoutBack => 'Kembali ke pesanan';

  @override
  String get checkoutSplitBill => 'Pisah bil';

  @override
  String get checkoutDiscounts => 'Diskaun & baucar';

  @override
  String get checkoutTaxInvoice => 'Invois cukai';

  @override
  String get checkoutTotal => 'Jumlah';

  @override
  String get checkoutPaidSoFar => 'Sudah dibayar';

  @override
  String get checkoutLeftToPay => 'Baki perlu dibayar';

  @override
  String get checkoutTabCash => 'Tunai';

  @override
  String get checkoutTabCard => 'Kad';

  @override
  String get checkoutTabDuitNow => 'DuitNow QR';

  @override
  String get checkoutTabEWallet => 'E-dompet';

  @override
  String get checkoutTabOffline => 'Luar talian';

  @override
  String get checkoutCardNeedsNetwork =>
      'Terminal kad di luar talian. Guna Luar talian untuk merekod slip.';

  @override
  String get checkoutDuitNowNeedsNetwork =>
      'DuitNow QR memerlukan sambungan internet';

  @override
  String get checkoutEWalletNeedsNetwork =>
      'E-dompet memerlukan sambungan internet';

  @override
  String get checkoutCashDueRounded => 'Tunai perlu dibayar (dibundarkan)';

  @override
  String get checkoutCashDue => 'Tunai perlu dibayar';

  @override
  String get checkoutBalance => 'Baki';

  @override
  String get checkoutChange => 'Baki';

  @override
  String get checkoutShortBy => 'Kurang';

  @override
  String get checkoutReceived => 'Diterima';

  @override
  String checkoutRounding(String amount) {
    return 'Pembundaran $amount';
  }

  @override
  String get checkoutNoRounding => 'Tiada pembundaran';

  @override
  String get checkoutExact => 'Tepat';

  @override
  String get checkoutDeleteDigit => 'Padam';

  @override
  String get checkoutConfirmCash => 'Sahkan bayaran tunai';

  @override
  String get checkoutEnterCash => 'Masukkan tunai yang diterima dahulu';

  @override
  String checkoutCashShort(String due) {
    return 'Tunai diterima mesti sekurang-kurangnya $due';
  }

  @override
  String get checkoutCardHint =>
      'Ambil bayaran di terminal kad, kemudian rekod di sini.';

  @override
  String get checkoutDuitNowHint =>
      'Semak bayaran di dirian atau aplikasi DuitNow QR, kemudian rekod di sini.';

  @override
  String get checkoutEWalletHint =>
      'Semak bayaran di aplikasi e-dompet, kemudian rekod di sini.';

  @override
  String get checkoutSlipDetails => 'Butiran slip';

  @override
  String get checkoutOptional => 'Pilihan';

  @override
  String get checkoutCardType => 'Jenis kad';

  @override
  String get checkoutEWalletProvider => 'Penyedia e-dompet';

  @override
  String get checkoutApprovalCode => 'Kod kelulusan';

  @override
  String get checkoutApprovalCodeHint => 'cth. A10422';

  @override
  String get checkoutTraceNumber => 'Nombor surih';

  @override
  String get checkoutTraceNumberHint => 'cth. 000318';

  @override
  String get checkoutReference => 'Nombor rujukan';

  @override
  String get checkoutReferenceHint => 'cth. 2026113000418';

  @override
  String checkoutRecordCard(String amount) {
    return 'Rekod bayaran kad ($amount)';
  }

  @override
  String checkoutRecordDuitNow(String amount) {
    return 'Rekod bayaran DuitNow QR ($amount)';
  }

  @override
  String checkoutRecordEWallet(String amount) {
    return 'Rekod bayaran e-dompet ($amount)';
  }

  @override
  String checkoutRecordOffline(String amount) {
    return 'Rekod bayaran luar talian ($amount)';
  }

  @override
  String get checkoutOfflineCard => 'Kad luar talian';

  @override
  String get checkoutOfflineEWallet => 'E-dompet luar talian';

  @override
  String get checkoutOfflineReason => 'Sebab bayaran luar talian';

  @override
  String get checkoutRequired => 'Wajib';

  @override
  String get checkoutSelected => 'Dipilih';

  @override
  String get checkoutPickReason => 'Pilih sebab';

  @override
  String get checkoutEnterApprovalCode => 'Masukkan kod kelulusan';

  @override
  String get checkoutEnterReference => 'Masukkan nombor rujukan';

  @override
  String get discountNoMember => 'Tiada ahli';

  @override
  String get discountFindMemberHint => 'Cari ahli untuk guna mata dan baucar';

  @override
  String get discountFindMember => 'Cari ahli';

  @override
  String get discountTab => 'Diskaun';

  @override
  String get discountPartnerTab => 'Rakan kongsi';

  @override
  String get discountPartnerNotYet =>
      'Baucar rakan kongsi belum tersedia di kaunter ini';

  @override
  String get discountBillHeading => 'Diskaun bil';

  @override
  String get discountBillNote =>
      'Satu bagi setiap pesanan, semak ID di kaunter';

  @override
  String get discountItemHeading => 'Diskaun item';

  @override
  String discountPercentOff(String percent) {
    return '$percent diskaun bil';
  }

  @override
  String discountPercentOffMax(String percent, String cap) {
    return '$percent diskaun bil, maks $cap';
  }

  @override
  String discountAmountOff(String amount) {
    return '$amount diskaun bil';
  }

  @override
  String discountNeedsApproval(String terms) {
    return '$terms, perlu kelulusan pengurus';
  }

  @override
  String discountOnlyOn(String days) {
    return 'Hanya pada $days';
  }

  @override
  String discountDaysAnd(String list, String last) {
    return '$list dan $last';
  }

  @override
  String get discountMondays => 'Isnin';

  @override
  String get discountTuesdays => 'Selasa';

  @override
  String get discountWednesdays => 'Rabu';

  @override
  String get discountThursdays => 'Khamis';

  @override
  String get discountFridays => 'Jumaat';

  @override
  String get discountSaturdays => 'Sabtu';

  @override
  String get discountSundays => 'Ahad';

  @override
  String discountNeedsItem(String category) {
    return 'Perlu item daripada $category dalam pesanan';
  }

  @override
  String get discountApply => 'Guna';

  @override
  String get discountRemove => 'Buang';

  @override
  String get discountLocked => 'Dikunci';

  @override
  String discountRemoveNamed(String name) {
    return 'Buang $name';
  }

  @override
  String get discountTotalSavings => 'Jumlah penjimatan';

  @override
  String get discountMemberHelp =>
      'Baucar dan mata ahli memerlukan ahli dalam pesanan';

  @override
  String get discountDone => 'Selesai';

  @override
  String get discountFixed => 'Bil tidak boleh diubah selepas bayaran diterima';

  @override
  String discountApprovalWhat(String name, String number) {
    return '$name untuk Pesanan $number';
  }

  @override
  String get discountApprove => 'Luluskan diskaun';

  @override
  String get paidTitle => 'Bayaran selesai';

  @override
  String paidSubtitle(String number) {
    return 'Pesanan $number, Bawa pulang';
  }

  @override
  String get paidAmount => 'Jumlah dibayar';

  @override
  String get paidChangeDue => 'Baki perlu dipulangkan';

  @override
  String get paidMethod => 'Kaedah bayaran';

  @override
  String get paidReceived => 'Diterima';

  @override
  String paidPaymentNumber(int n) {
    return 'Bayaran $n';
  }

  @override
  String get paidMethodCash => 'Tunai';

  @override
  String get paidMethodCard => 'Kad';

  @override
  String paidMethodCardOf(String provider) {
    return 'Kad · $provider';
  }

  @override
  String get paidMethodDuitNow => 'DuitNow QR';

  @override
  String get paidMethodEWallet => 'E-dompet';

  @override
  String paidMethodEWalletOf(String provider) {
    return 'E-dompet · $provider';
  }

  @override
  String get paidMethodOfflineCard => 'Kad luar talian';

  @override
  String get paidMethodOfflineEWallet => 'E-dompet luar talian';

  @override
  String paidPaymentLine(String method, String amount) {
    return '$method $amount';
  }

  @override
  String paidPaymentLineChange(String method, String amount, String change) {
    return '$method $amount, baki $change';
  }

  @override
  String get paidReceipt => 'Resit';

  @override
  String get paidPrint => 'Cetak';

  @override
  String get paidEmail => 'E-mel';

  @override
  String get paidQr => 'E-resit QR';

  @override
  String get paidTaxInvoice => 'Invois cukai';

  @override
  String get paidNoReceipt => 'Tiada resit';

  @override
  String paidFinished(String said, String number) {
    return '$said. Pesanan $number sedia';
  }

  @override
  String get paidSaidPrinted => 'Resit dicetak';

  @override
  String get paidSaidEmailed => 'Resit dihantar melalui e-mel';

  @override
  String get paidSaidQr => 'Kod e-resit diimbas';

  @override
  String get paidSaidNone => 'Tiada resit';

  @override
  String get receiptEmailTitle => 'E-mel resit';

  @override
  String get receiptEmailSubtitle => 'E-resit PDF rasmi';

  @override
  String get receiptEmailLabel => 'E-mel pelanggan';

  @override
  String get receiptEmailHint => 'cth. anda@syarikatanda.com';

  @override
  String get receiptEmailNote =>
      'Digunakan hanya untuk menghantar resit ini. Kami tidak akan menghantar e-mel pemasaran.';

  @override
  String get receiptEmailHelp => 'Masukkan e-mel untuk dihantar';

  @override
  String get receiptEmailSend => 'Hantar resit';

  @override
  String get receiptQrTitle => 'E-resit QR';

  @override
  String get receiptQrSubtitle =>
      'Pelanggan imbas untuk muat turun e-resit PDF mereka';

  @override
  String get receiptQrDone => 'Selesai';

  @override
  String get cashSetupGroupCash => 'Pengurusan tunai';

  @override
  String get cashSetupGroupManager => 'Tetapan pengurus';

  @override
  String get cashSetupDrawer => 'Laci semasa';

  @override
  String get cashSetupHistory => 'Sejarah laci';

  @override
  String get cashSetupEndOfDay => 'Tutup hari';

  @override
  String get cashSetupDevices => 'Peranti';

  @override
  String get cashSetupSections => 'Bahagian Tunai & Tetapan';

  @override
  String cashSetupBadgeOpen(int count) {
    return '$count terbuka';
  }

  @override
  String get cashSetupBadgeClosed => 'Ditutup';

  @override
  String cashSetupBadgeIssues(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count isu',
    );
    return '$_temp0';
  }

  @override
  String get drawerPillOpen => 'Laci dibuka';

  @override
  String get drawerPillClosed => 'Laci ditutup';

  @override
  String drawerSubtitleOpened(String counter, String time, String name) {
    return '$counter, dibuka $time oleh $name';
  }

  @override
  String drawerSubtitleOpenedAt(String counter, String time) {
    return '$counter, dibuka $time';
  }

  @override
  String drawerSubtitleDayClosed(String counter) {
    return '$counter, hari perniagaan ditutup';
  }

  @override
  String get drawerOpeningFloat => 'Apungan pembukaan';

  @override
  String get drawerCashSales => 'Jualan tunai';

  @override
  String get drawerCashRefunds => 'Bayaran balik tunai';

  @override
  String get drawerCashPickups => 'Pengambilan tunai';

  @override
  String drawerCashPickupsOne(String time, String name) {
    return 'Pengambilan tunai ($time, $name)';
  }

  @override
  String drawerCashPickupsOneAt(String time) {
    return 'Pengambilan tunai ($time)';
  }

  @override
  String drawerCashPickupsSeveral(int count) {
    return 'Pengambilan tunai ($count)';
  }

  @override
  String get drawerExpected => 'Dijangka dalam laci';

  @override
  String get drawerAddFloat => 'Tambah apungan';

  @override
  String get drawerCashPickup => 'Ambil tunai';

  @override
  String get drawerOpenDrawer => 'Buka laci';

  @override
  String get drawerCountClose => 'Kira & tutup laci';

  @override
  String drawerHistorySubtitle(String counter, String date) {
    return '$counter, $date';
  }

  @override
  String get drawerHistoryFloatAdded => 'Apungan ditambah';

  @override
  String get drawerHistoryOpened => 'Laci dibuka';

  @override
  String get drawerHistoryClosed => 'Laci ditutup';

  @override
  String get drawerHistoryNoChange => 'Tiada perubahan';

  @override
  String drawerHistoryLine(String time, String name) {
    return '$time, $name';
  }

  @override
  String drawerHistoryReason(String reason) {
    return '($reason)';
  }

  @override
  String get drawerHistoryCountedExact => '(Dikira, tepat)';

  @override
  String get drawerHistoryEmpty => 'Belum ada pergerakan laci.';

  @override
  String drawerDialogInDrawer(String counter, String amount) {
    return '$counter, $amount dalam laci';
  }

  @override
  String drawerDialogNoDrawer(String counter) {
    return '$counter, tiada laci dibuka';
  }

  @override
  String get drawerReason => 'Sebab';

  @override
  String get drawerNoReasons => 'Tiada sebab ditetapkan dalam Back Office.';

  @override
  String get drawerAmount => 'Jumlah';

  @override
  String get drawerCountedCash => 'Tunai dikira';

  @override
  String drawerLeaves(String amount) {
    return 'Tinggal $amount dalam laci.';
  }

  @override
  String drawerPickupTooMuch(String amount) {
    return 'Lebih daripada $amount dalam laci';
  }

  @override
  String get drawerRecordPickup => 'Rekod pengambilan';

  @override
  String drawerRecordPickupAmount(String amount) {
    return 'Rekod pengambilan $amount';
  }

  @override
  String drawerAddFloatAmount(String amount) {
    return 'Tambah apungan $amount';
  }

  @override
  String drawerDifferenceShort(String amount) {
    return 'Perbezaan: kurang $amount';
  }

  @override
  String drawerDifferenceOver(String amount) {
    return 'Perbezaan: lebih $amount';
  }

  @override
  String get drawerCountMatches => 'Tunai dikira sepadan.';

  @override
  String drawerShortBy(String amount) {
    return 'Kurang $amount.';
  }

  @override
  String drawerOverBy(String amount) {
    return 'Lebih $amount.';
  }

  @override
  String get drawerCloseDrawer => 'Tutup laci';

  @override
  String drawerWhatAddFloat(String amount, String reason) {
    return 'Tambah apungan $amount ($reason)';
  }

  @override
  String drawerWhatPickup(String amount, String reason) {
    return 'Ambil tunai $amount ($reason)';
  }

  @override
  String drawerWhatOpen(String reason) {
    return 'Buka laci tunai ($reason)';
  }

  @override
  String drawerWhatCount(String amount) {
    return 'Tutup laci, dikira $amount';
  }

  @override
  String drawerWhatCountShort(String amount, String difference, String reason) {
    return 'Tutup laci, dikira $amount (kurang $difference, $reason)';
  }

  @override
  String drawerWhatCountOver(String amount, String difference, String reason) {
    return 'Tutup laci, dikira $amount (lebih $difference, $reason)';
  }

  @override
  String get drawerToastFloatAdded => 'Apungan ditambah';

  @override
  String get drawerToastPickup => 'Pengambilan tunai direkod';

  @override
  String get drawerToastOpened => 'Laci tunai dibuka';

  @override
  String get drawerToastCounted => 'Laci dikira dan ditutup';

  @override
  String drawerToastShort(String amount) {
    return 'Laci ditutup, kurang $amount';
  }

  @override
  String drawerToastOver(String amount) {
    return 'Laci ditutup, lebih $amount';
  }

  @override
  String drawerActionFailed(String code) {
    return 'Tidak dapat merekod pada laci ($code).';
  }

  @override
  String endOfDaySubtitle(String date) {
    return '$date, semua kaunter';
  }

  @override
  String endOfDayPillAttention(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count perlu perhatian',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPillReady => 'Sedia ditutup';

  @override
  String get endOfDayPreClose => 'Semakan sebelum tutup';

  @override
  String get endOfDayAutomatic => 'Sedia & automatik';

  @override
  String get endOfDayKitchen => 'Pesanan dapur & ambil dikosongkan';

  @override
  String endOfDayKitchenOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pesanan masih menunggu diambil',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayOrders => 'Semua meja & bil dibayar';

  @override
  String endOfDayOrdersOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pesanan belum dibayar',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayDrawers => 'Laci dikira';

  @override
  String endOfDayDrawersOpen(String counters) {
    return '$counters belum dikira';
  }

  @override
  String get endOfDayStaff => 'Staf telah daftar keluar';

  @override
  String endOfDayStaffOpen(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count masih daftar masuk: $names',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickups => 'Pengambilan tunai disemak';

  @override
  String endOfDayPickupsLine(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pengambilan, $amount',
    );
    return '$_temp0';
  }

  @override
  String get endOfDayPickupsNone => 'Tiada hari ini';

  @override
  String get endOfDayCard => 'Penyelesaian terminal kad';

  @override
  String get endOfDayViewOrders => 'Lihat pesanan';

  @override
  String get endOfDayCountDrawer => 'Kira laci';

  @override
  String get endOfDayClockOut => 'Daftar keluar';

  @override
  String get endOfDayDone => 'Selesai';

  @override
  String get endOfDayAuto => 'Auto';

  @override
  String get endOfDaySummary => 'Ringkasan hari';

  @override
  String get endOfDayOffline => 'Luar talian';

  @override
  String get endOfDayGross => 'Jualan kasar';

  @override
  String get endOfDayCashExpected => 'Tunai dijangka';

  @override
  String get endOfDayNonCash => 'Kad & e-dompet';

  @override
  String get endOfDayOrdersCompleted => 'Pesanan selesai';

  @override
  String get endOfDayCloseWithPin => 'Tutup dengan PIN pengurus';

  @override
  String get endOfDayCloseDay => 'Tutup hari';

  @override
  String get endOfDayPrintSummary => 'Cetak ringkasan';

  @override
  String get endOfDayNeedsConnection =>
      'Tamat hari memerlukan sambungan untuk menyemak hari.';

  @override
  String get endOfDayCheckFailed => 'Tidak dapat menyemak hari. Cuba lagi.';

  @override
  String get endOfDayChecking => 'Menyemak hari…';

  @override
  String get endOfDayRetry => 'Cuba lagi';

  @override
  String endOfDayWhat(String day) {
    return 'Tutup $day';
  }

  @override
  String endOfDayWhatOpenChecks(String day) {
    return 'Tutup $day dengan semakan terbuka';
  }

  @override
  String get endOfDayToastBlocked => 'Ada perubahan. Semak hari sekali lagi.';

  @override
  String get endOfDayToastOffline => 'Menutup hari memerlukan sambungan.';

  @override
  String get endOfDayToastNotOpen => 'Hari ini tidak dibuka.';

  @override
  String get endOfDayToastNotAllowed =>
      'Pengurus itu tidak boleh menutup hari.';

  @override
  String get endOfDayToastAlreadyClosed => 'Hari ini sudah ditutup.';

  @override
  String get endOfDayToastFailed => 'Tidak dapat menutup hari. Cuba lagi.';

  @override
  String get dayClosedTitle => 'Hari perniagaan ditutup';

  @override
  String dayClosedSettled(String date, String name, String time) {
    return '$date diselesaikan oleh $name pada $time';
  }

  @override
  String dayClosedSettledAt(String date, String time) {
    return '$date diselesaikan pada $time';
  }

  @override
  String get dayClosedZReport => 'No. laporan Z';

  @override
  String dayClosedGross(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Jualan kasar ($count pesanan)',
    );
    return '$_temp0';
  }

  @override
  String get dayClosedVariance => 'Varians tunai';

  @override
  String dayClosedExact(String amount) {
    return '$amount (Tepat)';
  }

  @override
  String dayClosedOver(String amount) {
    return '+$amount (Lebih)';
  }

  @override
  String dayClosedShort(String amount) {
    return '−$amount (Kurang)';
  }

  @override
  String get dayClosedBatch => 'Kelompok kad & QR';

  @override
  String dayClosedBatchSettled(String amount) {
    return 'Selesai ($amount)';
  }

  @override
  String get dayClosedBatchOffline =>
      'Diselesaikan apabila kembali dalam talian';

  @override
  String get dayClosedNoReport =>
      'Laporan Z dipaparkan apabila kembali dalam talian.';

  @override
  String get dayClosedPrint => 'Cetak laporan Z';

  @override
  String get dayClosedBack => 'Kembali ke Tunai & Tetapan';

  @override
  String get dayClosedLock => 'Kunci POS untuk malam';

  @override
  String get dayClosedReopen => 'Buka semula dari Meja atau Bawa pulang.';

  @override
  String dayClosedToastPrint(String number) {
    return 'Mencetak laporan Z $number';
  }

  @override
  String get dayClosedToastLocked =>
      'POS dikunci. Hari perniagaan kekal ditutup.';

  @override
  String get summaryReportTitle => 'Laporan ringkasan';

  @override
  String get summaryReportCounter => 'Kaunter';

  @override
  String get summaryReportDay => 'Hari perniagaan';

  @override
  String get summaryReportAllCounters => 'Semua kaunter';

  @override
  String get summaryReportNet => 'Jualan bersih';

  @override
  String get summaryReportBills => 'Bil';

  @override
  String get summaryReportCash => 'Tunai';

  @override
  String get summaryReportCards => 'Kad dan e-dompet';

  @override
  String get summaryReportDiscounts => 'Diskaun';

  @override
  String get summaryReportVoids => 'Batal dan bayaran balik';

  @override
  String summaryReportVoidsValue(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pesanan ($amount)',
    );
    return '$_temp0';
  }

  @override
  String get summaryReportOffline => 'Ringkasan memerlukan sambungan.';

  @override
  String get summaryReportDone => 'Selesai';

  @override
  String get summaryReportPrint => 'Cetak';

  @override
  String summaryReportToastPrint(String counter, String date) {
    return 'Mencetak ringkasan untuk $counter, $date';
  }

  @override
  String get devicesNone => 'Belum ada peranti disediakan di kaunter ini.';

  @override
  String get devicesReady => 'Sedia';

  @override
  String get devicesNotConnected => 'Tidak disambung';

  @override
  String get devicesTest => 'Uji';

  @override
  String get devicesReconnect => 'Sambung semula';

  @override
  String devicesToastReconnect(String device) {
    return 'Mencari $device';
  }

  @override
  String devicesToastTest(String device) {
    return 'Halaman ujian dihantar ke $device';
  }

  @override
  String get settingsTrainingMode => 'Mod latihan';

  @override
  String get settingsTrainingNote => 'Tiada jualan direkod';

  @override
  String get settingsOfflineTest => 'Ujian mod luar talian';

  @override
  String get settingsNotAvailable => 'Belum tersedia';

  @override
  String get settingsCounterAssignment => 'Tugasan kaunter';

  @override
  String get clockTitle => 'Masuk / keluar kerja';

  @override
  String clockSubtitle(String name, String role) {
    return '$name, $role';
  }

  @override
  String get clockClockedIn => 'Masuk kerja';

  @override
  String get clockNotClockedIn => 'Belum masuk kerja';

  @override
  String get clockIn => 'Masuk kerja';

  @override
  String get clockOut => 'Keluar kerja';

  @override
  String get clockSwitchStaff => 'Tukar staf';

  @override
  String clockToastIn(String time) {
    return 'Masuk kerja pada $time';
  }

  @override
  String clockToastOut(String time) {
    return 'Keluar kerja pada $time';
  }

  @override
  String clockFailed(String code) {
    return 'Tidak dapat merekod perakaman masa itu ($code).';
  }

  @override
  String get clockWho => 'Pilih diri anda dan masukkan PIN anda.';

  @override
  String get clockYourPin => 'PIN anda';

  @override
  String get clockContinue => 'Teruskan';

  @override
  String get clockNoStaff => 'Belum ada staf di tablet ini.';

  @override
  String get clockOutStaffTitle => 'Keluarkan staf';

  @override
  String get clockOutStaffYou => 'Anda';

  @override
  String clockInSince(String time) {
    return 'Masuk sejak $time';
  }

  @override
  String clockOutAt(String time) {
    return 'Keluar pada $time';
  }

  @override
  String get clockOutGone => 'Sudah keluar';

  @override
  String get clockEveryoneOut => 'Semua sudah keluar kerja';

  @override
  String get clockDone => 'Selesai';

  @override
  String get lockEndOfDayWhat => 'Buka Tutup hari';

  @override
  String get ordersHubIncoming => 'Masuk';

  @override
  String get ordersHubQueue => 'Giliran';

  @override
  String get ordersHubHistory => 'Sejarah pesanan';

  @override
  String get ordersHubFindDelivery => 'Cari pesanan penghantaran';

  @override
  String get queueNew => 'Baharu';

  @override
  String get queuePreparing => 'Sedang disediakan';

  @override
  String get queueReady => 'Sedia';

  @override
  String get queueNone => 'Tiada pesanan';

  @override
  String queueSourceTable(String table) {
    return 'Makan di sini, $table';
  }

  @override
  String queueSourceRound(String source, int number) {
    return '$source, pusingan $number';
  }

  @override
  String queueMinutes(int minutes) {
    return '$minutes min';
  }

  @override
  String queueMinutesLate(int minutes) {
    return 'Lewat $minutes min';
  }

  @override
  String queueReadyMinutes(int minutes) {
    return 'Sedia $minutes min';
  }

  @override
  String get queueStart => 'Mula';

  @override
  String get queueMarkReady => 'Sedia';

  @override
  String get queueCollect => 'Telah diambil';

  @override
  String get queueClear => 'Kosongkan';

  @override
  String queueToastReady(String number) {
    return 'Pesanan $number sedia';
  }

  @override
  String queueToastCollected(String number) {
    return 'Pesanan $number telah diambil';
  }

  @override
  String queueToastCleared(String number) {
    return 'Pesanan $number dikosongkan';
  }

  @override
  String queueToastGone(String number) {
    return 'Pesanan $number tiada lagi di dapur';
  }

  @override
  String get historySearchHint => 'Cari no. pesanan atau item';

  @override
  String get historyToday => 'Hari ini';

  @override
  String get historyLastHour => 'Sejam lalu';

  @override
  String historyChannel(String value) {
    return 'Saluran: $value';
  }

  @override
  String historyStatus(String value) {
    return 'Status: $value';
  }

  @override
  String get historyAll => 'Semua';

  @override
  String get historyChannelPos => 'POS';

  @override
  String get historyPaid => 'Dibayar';

  @override
  String get historyVoided => 'Dibatalkan';

  @override
  String get historyCancelled => 'Dibatal';

  @override
  String get historyRefunded => 'Dibayar balik';

  @override
  String get historyPartRefunded => 'Dibayar balik sebahagian';

  @override
  String get historyClearFilters => 'Kosongkan penapis';

  @override
  String get historyColOrder => 'Pesanan';

  @override
  String get historyColTime => 'Masa';

  @override
  String get historyColChannel => 'Saluran';

  @override
  String get historyColItems => 'Item';

  @override
  String get historyColTotal => 'Jumlah';

  @override
  String get historyColStatus => 'Status';

  @override
  String get historyColActions => 'Tindakan';

  @override
  String get historySortNewest => 'Isih mengikut masa, terbaru dahulu';

  @override
  String get historySortOldest => 'Isih mengikut masa, terlama dahulu';

  @override
  String historyItem(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String get historyReprint => 'Cetak semula';

  @override
  String get historyDetails => 'Butiran';

  @override
  String historyNoMatch(String query) {
    return 'Tiada pesanan sepadan dengan “$query”';
  }

  @override
  String get historyNoMatchFilters =>
      'Tiada pesanan sepadan dengan penapis ini';

  @override
  String get historyNoneYet => 'Belum ada pesanan hari ini';

  @override
  String get historyClearHint =>
      'Kosongkan penapis untuk melihat setiap pesanan hari ini.';

  @override
  String get historyNoneHint => 'Pesanan dipaparkan di sini setelah dibayar.';

  @override
  String get historyOffline => 'Sejarah pesanan memerlukan sambungan.';

  @override
  String get historyOfflineHint =>
      'Pesanan dipaparkan di sini apabila tablet kembali dalam talian.';

  @override
  String get historyFailed => 'Sejarah pesanan tidak dimuatkan.';

  @override
  String get historyRetry => 'Cuba lagi';

  @override
  String orderDetailTitle(String number) {
    return 'Pesanan $number';
  }

  @override
  String orderDetailRefundTitle(String number) {
    return 'Bayar balik pesanan $number';
  }

  @override
  String orderDetailPaid(String tenders, String time, String type) {
    return 'Dibayar dengan $tenders pada $time, $type';
  }

  @override
  String orderDetailRefunded(String tenders, String time, String type) {
    return 'Dibayar balik, dibayar dengan $tenders pada $time, $type';
  }

  @override
  String orderDetailPartRefunded(String tenders, String time, String type) {
    return 'Dibayar balik sebahagian, dibayar dengan $tenders pada $time, $type';
  }

  @override
  String orderDetailVoided(String time, String type) {
    return 'Dibatalkan, dipesan pada $time, $type';
  }

  @override
  String orderDetailCancelled(String time, String type) {
    return 'Dibatal, dipesan pada $time, $type';
  }

  @override
  String orderDetailAnd(String a, String b) {
    return '$a dan $b';
  }

  @override
  String get orderDetailCash => 'tunai';

  @override
  String get orderDetailCard => 'kad';

  @override
  String get orderDetailDuitNow => 'DuitNow QR';

  @override
  String get orderDetailEWallet => 'e-dompet';

  @override
  String orderDetailDineInTable(String table) {
    return 'Makan di sini $table';
  }

  @override
  String get orderDetailDineIn => 'Makan di sini';

  @override
  String get orderDetailTakeaway => 'Bawa pulang';

  @override
  String get orderDetailDelivery => 'Penghantaran';

  @override
  String get orderDetailSubtotal => 'Subjumlah';

  @override
  String orderDetailServiceCharge(String rate) {
    return 'Caj perkhidmatan $rate';
  }

  @override
  String orderDetailSst(String rate) {
    return 'SST $rate';
  }

  @override
  String get orderDetailRounding => 'Pembundaran';

  @override
  String get orderDetailTotal => 'Jumlah';

  @override
  String refundNoteCash(String counter) {
    return 'Bayaran balik diambil dari laci $counter.';
  }

  @override
  String get refundNoteCard => 'Bayaran balik dikembalikan ke kad.';

  @override
  String get refundNoteDuitNow =>
      'Bayaran balik dikembalikan ke akaun yang membayar.';

  @override
  String get refundNoteEWallet => 'Bayaran balik dikembalikan ke e-dompet.';

  @override
  String refundNoteMixedCash(String counter) {
    return 'Setiap bahagian dikembalikan mengikut cara ia dibayar, tunai dari laci $counter.';
  }

  @override
  String get refundNoteMixed =>
      'Setiap bahagian dikembalikan mengikut cara ia dibayar.';

  @override
  String get refundDayClosed =>
      'Buka hari perniagaan untuk membuat bayaran balik.';

  @override
  String refundButton(String amount) {
    return 'Bayar balik $amount';
  }

  @override
  String refundWhat(String number, String amount, String reason) {
    return 'Bayar balik pesanan $number, $amount ($reason)';
  }

  @override
  String refundDone(String number) {
    return 'Pesanan $number dibayar balik';
  }

  @override
  String historyReprinting(String number) {
    return 'Mencetak semula $number';
  }

  @override
  String get refundNothingLeft => 'Pesanan ini tiada baki untuk dibayar balik.';

  @override
  String get refundNotPaid => 'Hanya pesanan yang dibayar boleh dibayar balik.';

  @override
  String get trainingEndFirst => 'Tamatkan latihan dahulu.';

  @override
  String refundFailed(String code) {
    return 'Bayaran balik tidak direkodkan ($code).';
  }

  @override
  String get tablesMoveTable => 'Alih meja';

  @override
  String get tablesMerge => 'Gabung';

  @override
  String get tablesOptions => 'Pilihan meja';

  @override
  String tablesSeats(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count tempat duduk',
      one: '1 tempat duduk',
    );
    return '$_temp0';
  }

  @override
  String get tablesBill => 'Bil';

  @override
  String get tablesLongStay => '1j+';

  @override
  String tablesMinutes(int minutes) {
    return '${minutes}m';
  }

  @override
  String tablesHours(int hours) {
    return '${hours}j';
  }

  @override
  String tablesHoursMinutes(int hours, int minutes) {
    return '${hours}j ${minutes}m';
  }

  @override
  String tablesGuestsOfSeats(int guests, int seats) {
    return '$guests/$seats';
  }

  @override
  String tablesTileFree(String name, String seats) {
    return '$name, kosong, $seats';
  }

  @override
  String tablesTileSeated(String name) {
    return '$name, berpenghuni';
  }

  @override
  String tablesTileBilled(String name) {
    return '$name, bil dicetak';
  }

  @override
  String tablesTileValue(String said, String value) {
    return '$said, $value';
  }

  @override
  String tablesTileGuests(int guests, String seats) {
    String _temp0 = intl.Intl.pluralLogic(
      guests,
      locale: localeName,
      other: '$guests tetamu',
      one: '1 tetamu',
    );
    return '$_temp0 daripada $seats';
  }

  @override
  String get tablesZoom => 'Zum';

  @override
  String get tablesZoomOut => 'Zum keluar';

  @override
  String get tablesZoomIn => 'Zum masuk';

  @override
  String tablesZoomPercent(int percent) {
    return '$percent%';
  }

  @override
  String get tablesFit => 'Muat';

  @override
  String tablesAreaSemantics(String area, int count) {
    return '$area, $count berpenghuni';
  }

  @override
  String get tablesKey => 'Petunjuk';

  @override
  String get tablesKeyCard => 'Kad';

  @override
  String get tablesKeyTime => 'Masa';

  @override
  String tablesKeyFree(int count) {
    return '$count Kosong';
  }

  @override
  String tablesKeyBill(int count) {
    return '$count Bil';
  }

  @override
  String get tablesKeyUnder30 => '<30m';

  @override
  String get tablesKeyThirtyToSixty => '30–60m';

  @override
  String get tablesKeyNote => 'Saiz jubin mengikut tempat duduk 2, 4 dan 6';

  @override
  String get tablesDisplayTitle => 'Paparan meja';

  @override
  String get tablesDisplayMax => 'Maks 2';

  @override
  String get tablesDisplayAmount => 'Jumlah';

  @override
  String get tablesDisplayDiningTime => 'Masa makan';

  @override
  String get tablesDisplayGuests => 'Tetamu';

  @override
  String get tablesEditFloorPlan => 'Sunting pelan lantai';

  @override
  String get tablesManagerTag => 'Pengurus';

  @override
  String get tablesEditNeedsConnection =>
      'Menyunting pelan lantai memerlukan sambungan.';

  @override
  String get tablesNoneTitle => 'Belum ada meja disediakan.';

  @override
  String get tablesNoneBody =>
      'Pengurus boleh menambahnya dalam Sunting pelan lantai.';

  @override
  String tablesOccupiedOfTotal(int occupied, int total) {
    return '$occupied / $total';
  }

  @override
  String tableTicketTitle(String name) {
    return 'Meja $name';
  }

  @override
  String get tableTicketTitleUnnamed => 'Meja';

  @override
  String get tableTicketBack => 'Kembali ke Meja';

  @override
  String get tableTicketSentBand => 'Dihantar ke dapur';

  @override
  String get tableTicketServedBand => 'Dihidangkan';

  @override
  String get tableTicketLinePreparing => 'Disediakan';

  @override
  String get tableTicketLineServed => 'Dihidangkan';

  @override
  String tableTicketQuantity(int quantity) {
    return '$quantity×';
  }

  @override
  String tableTicketChargesChip(String rate) {
    return '+$rate CP & SST';
  }

  @override
  String tableTicketServiceChargeDineIn(String rate) {
    return 'Caj perkhidmatan $rate (item makan di sini)';
  }

  @override
  String get tableTicketPayBill => 'Bayar bil';

  @override
  String tableTicketSend(int count) {
    return 'Hantar $count baharu';
  }

  @override
  String get tableTicketPrintBill => 'Cetak bil';

  @override
  String tableTicketSent(String table) {
    return 'Dihantar ke dapur untuk $table';
  }

  @override
  String tableTicketDiningSubtitle(String table) {
    return '$table. Bungkus membungkus setiap item; meja kekal pada bil.';
  }

  @override
  String get tableTicketAllTakeaway => 'Semua item dibungkus';

  @override
  String get tableTicketAllTakeawaySent =>
      'Semua item dibungkus. Dapur dimaklumkan untuk membungkus yang telah dihantar';

  @override
  String get tableTicketAllDineIn => 'Semua item kembali makan di sini';

  @override
  String get itemServingOption => 'Pilihan hidangan';

  @override
  String get tablesPickTitle => 'Pilih meja';

  @override
  String tablesPickItems(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count item pada tiket ini akan ke meja yang anda pilih.',
      one: '1 item pada tiket ini akan ke meja yang anda pilih.',
    );
    return '$_temp0';
  }

  @override
  String get tablesPickFree => 'Meja kosong';

  @override
  String get tablesPickNoneTitle => 'Tiada meja kosong';

  @override
  String get tablesPickNoneBody =>
      'Dudukkan tetamu apabila ada meja kosong, atau ambil pesanan sebagai Bungkus.';

  @override
  String sentLineTitle(int quantity, String name) {
    return '$quantity× $name';
  }

  @override
  String sentLinePreparing(String time) {
    return 'Dihantar pada $time, sedang disediakan';
  }

  @override
  String sentLineServed(String time) {
    return 'Dihantar pada $time, telah dihidang';
  }

  @override
  String sentLineWithOptions(String status, String options) {
    return '$status. $options';
  }

  @override
  String get sentLineVoid => 'Batalkan item';

  @override
  String get sentLineDone => 'Selesai';

  @override
  String sentLineToTakeaway(String item) {
    return 'Dapur dimaklumkan untuk membungkus $item';
  }

  @override
  String sentLineToDineIn(String name) {
    return '$name kembali makan di sini';
  }

  @override
  String voidLineWhat(String item) {
    return 'Batalkan $item';
  }

  @override
  String voidLineDone(String name, String reason) {
    return '$name dibatalkan ($reason)';
  }

  @override
  String voidOrderWhat(String number, String table) {
    return 'Batalkan pesanan $number, $table';
  }

  @override
  String voidOrderDone(String number, String table) {
    return 'Pesanan $number dibatalkan. $table kosong';
  }

  @override
  String get voidApprove => 'Luluskan pembatalan';

  @override
  String get orderMenuMove => 'Pindah meja';

  @override
  String get orderMenuVoid => 'Batalkan pesanan';

  @override
  String tableTicketBillPrinted(String table) {
    return 'Bil dicetak untuk $table';
  }

  @override
  String get moveTableNewItems =>
      'Hantar atau kosongkan item baharu sebelum memindahkan meja';

  @override
  String moveTableNoOrder(String table) {
    return '$table belum ada pesanan, jadi tiada apa untuk dipindahkan';
  }

  @override
  String checkoutGuests(int count) {
    return '$count tetamu';
  }

  @override
  String checkoutBackToTable(String table) {
    return 'Kembali ke $table';
  }

  @override
  String paidSubtitleTable(String number, String table) {
    return 'Pesanan $number, $table';
  }

  @override
  String paidFinishedTable(String said, String table) {
    return '$said. $table kosong';
  }

  @override
  String get tablesMoveStepFirst =>
      'Langkah 1 daripada 2: ketik meja yang hendak dialih';

  @override
  String get tablesMoveStepSecond => 'Langkah 2 daripada 2: ketik meja kosong';

  @override
  String tablesMoveStepSecondSeats(int guests) {
    return 'Langkah 2 daripada 2: ketik meja kosong dengan $guests tempat duduk atau lebih';
  }

  @override
  String tablesMoveReady(String from, String to) {
    return 'Sedia: $from dialih ke $to bersama pesanan dan tetamunya';
  }

  @override
  String tablesMoveConfirm(String from, String to) {
    return 'Alih $from ke $to';
  }

  @override
  String tablesMoveDone(String from, String to) {
    return '$from dialih ke $to';
  }

  @override
  String get tablesMergeTitle => 'Gabung meja';

  @override
  String get tablesMergeStepFirst =>
      'Langkah 1 daripada 2: ketik meja pertama untuk digabung';

  @override
  String tablesMergeStepSecond(String from) {
    return 'Langkah 2 daripada 2: ketik meja untuk digabung dengan $from';
  }

  @override
  String tablesMergeReady(String from, String to) {
    return 'Sedia: $from menyertai $to dalam satu bil';
  }

  @override
  String tablesMergeConfirm(String from, String to) {
    return 'Gabung $from dan $to';
  }

  @override
  String tablesMergeDone(String from, String to) {
    return '$from digabung ke dalam $to';
  }

  @override
  String tablesMergeDiscounts(String from, String to) {
    return 'Buang diskaun bil daripada $from atau $to dahulu.';
  }

  @override
  String tablesMergeSameDiscount(String from, String to) {
    return '$from dan $to mempunyai diskaun yang sama. Buang daripada salah satu dahulu.';
  }

  @override
  String get tablesMoveMergeChanged => 'Meja telah berubah, pilih semula';

  @override
  String tablesUndoPick(String table) {
    return 'Batalkan $table';
  }

  @override
  String get floorEditorApprove => 'Luluskan suntingan pelan lantai';

  @override
  String get floorEditorAreas => 'Kawasan';

  @override
  String get floorEditorAddArea => 'Kawasan';

  @override
  String get floorEditorUndo => 'Buat asal';

  @override
  String get floorEditorDiscard => 'Buang';

  @override
  String get floorEditorSave => 'Simpan susun atur';

  @override
  String get floorEditorTool => 'Alat';

  @override
  String get floorEditorSelect => 'Pilih';

  @override
  String get floorEditorHand => 'Tangan';

  @override
  String get floorEditorAddTable => 'Tambah meja';

  @override
  String get floorEditorSquare => 'Segi empat';

  @override
  String get floorEditorCircle => 'Bulat';

  @override
  String get floorEditorLong => 'Panjang';

  @override
  String floorEditorAddShape(String shape) {
    return 'Tambah meja $shape';
  }

  @override
  String get floorEditorNoneTitle => 'Tiada meja dipilih';

  @override
  String get floorEditorNoneSelect =>
      'Ketik meja untuk menyuntingnya, atau seret merentasi lantai untuk memilih beberapa.';

  @override
  String get floorEditorNoneHand => 'Ketik meja untuk menyuntingnya.';

  @override
  String get floorEditorSelectedOne => 'Meja dipilih';

  @override
  String get floorEditorSelectedMany => 'Meja dipilih';

  @override
  String get floorEditorDoneOne => 'Selesai dengan meja ini';

  @override
  String get floorEditorDoneMany => 'Selesai dengan meja-meja ini';

  @override
  String get floorEditorName => 'Nama meja';

  @override
  String get floorEditorSeats => 'Tempat duduk';

  @override
  String get floorEditorSeat => 'tempat duduk';

  @override
  String get floorEditorShape => 'Bentuk';

  @override
  String get floorEditorRotate => 'Putar 90 darjah';

  @override
  String get floorEditorDuplicate => 'Duplikasi';

  @override
  String get floorEditorDelete => 'Padam';

  @override
  String floorEditorNamesMore(String names, int count) {
    return '$names dan $count lagi';
  }

  @override
  String get floorEditorDragTogether =>
      'Seret satu untuk mengalihkan semuanya bersama.';

  @override
  String get floorEditorOccupied => 'Diduduki';

  @override
  String floorEditorToastAdded(String name) {
    return '$name ditambah';
  }

  @override
  String get floorEditorToastNoRoom =>
      'Tiada ruang lagi di sini. Alih atau padam satu meja dahulu';

  @override
  String get floorEditorToastNoArea =>
      'Tambah kawasan dahulu, kemudian mejanya';

  @override
  String get floorEditorToastDropOverlaps =>
      'Meja tidak boleh bertindih. Letakkan di tempat yang kosong';

  @override
  String floorEditorToastOverlapsOne(String name) {
    return '$name akan bertindih dengan meja lain';
  }

  @override
  String get floorEditorToastOverlapsMany =>
      'Meja-meja itu akan bertindih dengan meja lain';

  @override
  String floorEditorToastLocked(String name) {
    return '$name sedang diduduki. Sunting apabila ia kosong';
  }

  @override
  String floorEditorToastDuplicated(String from, String to) {
    return '$from diduplikasi sebagai $to';
  }

  @override
  String floorEditorToastDuplicatedMany(int count) {
    return '$count meja diduplikasi';
  }

  @override
  String floorEditorToastDeleted(String name) {
    return '$name dipadam';
  }

  @override
  String floorEditorToastDeletedMany(int count) {
    return '$count meja dipadam';
  }

  @override
  String get floorEditorToastNoShapeRoom =>
      'Tiada ruang untuk bentuk itu di sini';

  @override
  String floorEditorToastNoTurnRoom(String name) {
    return 'Tiada ruang untuk memutar $name di sini';
  }

  @override
  String get floorEditorToastNameInvalid =>
      'Nama meja ialah 1 hingga 4 huruf atau nombor';

  @override
  String floorEditorToastNameTaken(String name) {
    return '$name sudah menjadi nama meja';
  }

  @override
  String floorEditorToastSavedNameReused(String table, String name) {
    return '$table tidak boleh dipadam selagi meja lain menggunakan nama lamanya, $name';
  }

  @override
  String get floorEditorToastNothingToUndo => 'Tiada apa-apa untuk dibuat asal';

  @override
  String get floorEditorAddAreaTitle => 'Tambah kawasan';

  @override
  String get floorEditorAreaNameLabel => 'Nama kawasan';

  @override
  String get floorEditorAreaNameHint => 'Nama kawasan anda';

  @override
  String get floorEditorAddAreaConfirm => 'Tambah kawasan';

  @override
  String floorEditorAreaNameTaken(String name) {
    return '$name sudah menjadi nama kawasan';
  }

  @override
  String floorEditorAreasFull(int count) {
    return 'Pelan lantai boleh mempunyai hingga $count kawasan';
  }

  @override
  String get floorEditorSaving => 'Menyimpan…';

  @override
  String get floorEditorSaved => 'Pelan lantai disimpan';

  @override
  String get floorEditorDiscarded => 'Perubahan pelan lantai dibuang';

  @override
  String get floorEditorSaveApprovalWhat => 'Simpan pelan lantai';

  @override
  String get floorEditorSaveOffline =>
      'Sambungan diperlukan untuk menyimpan pelan lantai.';

  @override
  String get floorEditorSaveChanged =>
      'Pelan lantai telah diubah di Back Office. Perubahan anda tidak disimpan.';

  @override
  String floorEditorSaveTablesInUse(int count, String tables) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          '$tables mempunyai pesanan terbuka. Kekalkan meja-meja itu, atau pindahkan pesanannya dahulu.',
      one:
          '$tables mempunyai pesanan terbuka. Kekalkan meja itu, atau pindahkan pesanannya dahulu.',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveNotAllowed =>
      'Pengurus perlu meluluskan penyimpanan pelan lantai.';

  @override
  String floorEditorSaveNamesRefused(int count, String names) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other:
          'Pelan lantai tidak disimpan: nama meja $names tidak boleh digunakan. Tukar nama-nama itu dan simpan semula.',
      one:
          'Pelan lantai tidak disimpan: nama meja $names tidak boleh digunakan. Tukar namanya dan simpan semula.',
    );
    return '$_temp0';
  }

  @override
  String get floorEditorSaveInvalid =>
      'Pelan lantai tidak disimpan: ada nama atau kedudukan yang tidak dibenarkan. Semak meja dan simpan semula.';

  @override
  String get floorEditorSaveFailed => 'Pelan lantai tidak disimpan. Cuba lagi.';

  @override
  String get splitEqually => 'Sama rata';

  @override
  String get splitByItem => 'Ikut item';

  @override
  String get splitByAmount => 'Ikut amaun';

  @override
  String get splitFullBill => 'Kembali ke bil penuh';

  @override
  String get splitOneItem =>
      'Hanya satu item pada bil ini. Pisahkan sama rata atau ikut amaun';

  @override
  String get splitGuests => 'Tetamu';

  @override
  String splitGuest(int n) {
    return 'Tetamu $n';
  }

  @override
  String splitCheck(int n) {
    return 'Bil $n';
  }

  @override
  String splitTagGuests(int n) {
    return 'Dipisah, $n tetamu';
  }

  @override
  String splitTagChecks(int n) {
    return 'Dipisah, $n bil';
  }

  @override
  String get splitTagAmount => 'Dipisah ikut amaun';

  @override
  String get splitTagItem => 'Dipisah ikut item';

  @override
  String get splitContinue => 'Teruskan ke bayaran';

  @override
  String splitContinueGuests(int n) {
    return 'Teruskan ke bayaran ($n tetamu)';
  }

  @override
  String splitContinueAmount(String amount) {
    return 'Teruskan ke bayaran ($amount)';
  }

  @override
  String get splitRemaining => 'Baki';

  @override
  String get splitPayRemaining => 'Bayar baki';

  @override
  String get splitTheRest => 'Selebihnya';

  @override
  String get splitEnterAmount => 'Masukkan amaun dahulu';

  @override
  String splitOverLeft(String amount, String left) {
    return '$amount melebihi baki $left';
  }

  @override
  String splitTooSmall(String amount, int n) {
    return '$amount terlalu kecil untuk dipisahkan antara $n tetamu';
  }

  @override
  String get splitChange => 'Tukar pisahan';

  @override
  String splitCashDueRounded(String part) {
    return '$part, tunai perlu dibayar (dibundarkan)';
  }

  @override
  String splitCashDue(String part) {
    return '$part, tunai perlu dibayar';
  }

  @override
  String splitPartPaidTitle(String part) {
    return '$part sudah dibayar';
  }

  @override
  String splitContinueTo(String part) {
    return 'Teruskan ke $part';
  }

  @override
  String get splitPrinted => 'Dicetak';

  @override
  String get splitEmailed => 'Dihantar';

  @override
  String get splitQrShown => 'QR ditunjukkan';

  @override
  String splitPartPaid(String part, String amount) {
    return '$part sudah dibayar, $amount';
  }

  @override
  String splitPartNow(String part, String amount) {
    return '$part, sedang dibayar, $amount';
  }

  @override
  String splitPartDue(String part, String amount) {
    return '$part, $amount';
  }

  @override
  String splitPayPartNow(String part, String amount) {
    return 'Bayar $part sekarang, $amount';
  }

  @override
  String get splitPartChanged =>
      'Bahagian itu berubah. Semak amaun dan cuba lagi.';

  @override
  String get splitRemoved =>
      'Pesanan berubah, jadi pisahan dibuang. Pisah semula jika perlu.';

  @override
  String get splitSettled => 'Semua sudah dibayar';

  @override
  String get splitSettledHint => 'Lengkapkan pesanan untuk selesai.';

  @override
  String get splitComplete => 'Lengkapkan pesanan';

  @override
  String get splitNotOnCheck => 'Belum dalam bil';

  @override
  String splitItems(int n) {
    return '$n item';
  }

  @override
  String get splitAllOnChecks => 'Semua item sudah dalam bil';

  @override
  String splitSelected(int n) {
    return '$n dipilih';
  }

  @override
  String get splitNoneSelected => 'Tiada dipilih';

  @override
  String get splitShare => 'Kongsi antara bil';

  @override
  String get splitHint =>
      'Tandakan item pada bil, kemudian pindahkan ke satu bil';

  @override
  String get splitBillAmount => 'Bil';

  @override
  String get splitAddCheck => 'Tambah bil';

  @override
  String splitRemoveCheck(int n) {
    return 'Buang Bil $n';
  }

  @override
  String splitCheckMeta(String items) {
    return '$items, termasuk caj & SST';
  }

  @override
  String splitCheckMetaSst(String items) {
    return '$items, termasuk SST';
  }

  @override
  String splitCheckMetaCharge(String items) {
    return '$items, termasuk caj';
  }

  @override
  String splitMoveHere(int n) {
    return 'Pindah $n ke sini';
  }

  @override
  String splitMoveHereLabel(int n, String check) {
    return 'Pindah $n ke sini, $check';
  }

  @override
  String splitTakeOff(String item, int n) {
    return 'Keluarkan $item dari Bil $n';
  }

  @override
  String get splitNoItems => 'Belum ada item';

  @override
  String get splitFree => 'Percuma';

  @override
  String splitItemsLeft(int n) {
    return 'Letakkan semua item dalam bil dahulu ($n lagi)';
  }

  @override
  String get splitTwoChecks => 'Gunakan 2 bil atau lebih';

  @override
  String splitNothingToPay(int n) {
    return 'Bil $n tiada apa-apa untuk dibayar. Tambah item berharga padanya.';
  }

  @override
  String splitCheckFull(int n, int max) {
    return 'Bil $n ada lebih daripada $max item berlainan. Alihkan sebahagiannya ke bil lain.';
  }

  @override
  String splitTooFine(String item) {
    return '$item dikongsi dengan terlalu banyak cara. Kurangkan bilangan yang dikongsi.';
  }

  @override
  String splitContinueChecks(int n) {
    return 'Teruskan ke bayaran ($n bil)';
  }

  @override
  String splitDone(int n) {
    return 'Dipisah kepada $n bil';
  }

  @override
  String splitShareSubtitle(String items, String amount) {
    return '$items, $amount';
  }

  @override
  String get splitEachPays => 'Setiap bil bayar';

  @override
  String get splitPickChecks => 'Pilih 2 bil atau lebih';

  @override
  String get splitShareDone => 'Kongsi';

  @override
  String get splitDiscardTitle => 'Buang bil ini?';

  @override
  String get splitDiscardBody => 'Bil kembali kepada satu bayaran.';

  @override
  String get splitKeepEditing => 'Terus mengedit';

  @override
  String get splitDiscard => 'Buang';

  @override
  String splitCheckTotal(int n) {
    return 'Jumlah Bil $n';
  }

  @override
  String get splitDiscountsShare => 'Bahagian diskaun';

  @override
  String paidSubtitleChecks(String subtitle, int n) {
    return '$subtitle, $n bil';
  }

  @override
  String get splitMethod => 'Kaedah';

  @override
  String get splitPaid => 'Dibayar';

  @override
  String get splitRounding => 'Pembundaran';

  @override
  String get splitChangeGiven => 'Baki wang';

  @override
  String get splitRefund => 'Bayar balik bayaran';

  @override
  String get splitRefundApprove => 'Luluskan bayaran balik';

  @override
  String splitRefundWhat(int n, String method, String amount) {
    return 'Bayar balik bayaran $n, $method $amount';
  }

  @override
  String splitRefundDone(String amount) {
    return 'Bayaran dibayar balik, baki $amount';
  }

  @override
  String get splitRefundGone => 'Bayaran itu sudah dibayar balik.';

  @override
  String get splitPayRest => 'Bayar baki sekali gus';

  @override
  String get splitBackToGuests => 'Kembali ke tetamu';

  @override
  String get paidCopyPerPayer => 'Salinan setiap pembayar';

  @override
  String paidCopiesPrinted(int n) {
    return 'Salinan resit dicetak untuk setiap pembayar ($n)';
  }

  @override
  String get memberFind => 'Cari ahli';

  @override
  String get memberFindSubtitle => 'Masukkan nombor telefon bimbit pelanggan';

  @override
  String get memberMobile => 'Nombor telefon bimbit';

  @override
  String get memberFinding => 'Mencari…';

  @override
  String get memberLink => 'Pautkan ahli';

  @override
  String get memberCreate => 'Cipta dan pautkan ahli';

  @override
  String get memberRemove => 'Keluarkan ahli';

  @override
  String get memberSwitch => 'Tukar';

  @override
  String get memberTryAgain => 'Cuba lagi';

  @override
  String get memberSaveNumber => 'Simpan nombor';

  @override
  String get memberTooShort => 'Masukkan nombor telefon bimbit yang lengkap';

  @override
  String get memberNotMobile => 'Itu bukan nombor telefon bimbit Malaysia';

  @override
  String get memberNotFound => 'Tiada ahli ditemui';

  @override
  String get memberNotFoundHint => 'Cipta ahli baharu untuk kumpul mata';

  @override
  String get memberUnavailable => 'Ahli tidak dapat dicari sekarang';

  @override
  String get memberUnavailableHint => 'Simpan nombor untuk dipautkan kemudian';

  @override
  String get memberTooMany => 'Terlalu banyak carian. Tunggu sebentar.';

  @override
  String get memberOnOrder => 'Dipautkan pada pesanan ini';

  @override
  String get memberBack => 'Kembali';

  @override
  String get memberNew => 'Ahli baharu';

  @override
  String get memberNewSubtitle => 'Nama dan e-mel adalah pilihan';

  @override
  String get memberSaveSubtitle => 'Ahli ditambah selepas pesanan dibayar';

  @override
  String get memberSaveToOrder => 'Simpan pada pesanan';

  @override
  String get memberFirstName => 'Nama';

  @override
  String get memberEmail => 'E-mel';

  @override
  String get memberEmailRefused => 'Masukkan alamat e-mel yang lengkap';

  @override
  String get memberSms => 'SMS';

  @override
  String get memberWhatsapp => 'WhatsApp';

  @override
  String get memberNotice =>
      'Kami menggunakan nombor ini untuk tawaran dan berita. Pelanggan boleh menarik diri pada bila-bila masa.';

  @override
  String get memberUnnamed => 'Ahli';

  @override
  String get memberLinked => 'Ahli dipautkan';

  @override
  String get memberNumberSaved => 'Nombor disimpan';

  @override
  String get memberAddedOncePaid => 'Ditambah selepas dibayar';

  @override
  String get memberChange => 'Tukar';

  @override
  String memberPoints(String points, String name) {
    return '$points $name';
  }

  @override
  String memberNameTier(String name, String tier) {
    return '$name ($tier)';
  }

  @override
  String memberCheckout(String order, String member) {
    return '$order, $member';
  }

  @override
  String memberNumberPoints(String number, String points) {
    return '$number, $points';
  }

  @override
  String memberAdded(String name) {
    return '$name ditambah';
  }

  @override
  String memberAddedTier(String name, String tier) {
    return '$name ditambah ($tier)';
  }

  @override
  String get memberAlready => 'Sudah menjadi ahli, kini dipautkan';

  @override
  String get memberNumberSavedToast => 'Nombor disimpan pada pesanan';

  @override
  String get memberRemoved => 'Ahli dikeluarkan';

  @override
  String get memberNotOffered => 'Ahli tidak tersedia di sini';

  @override
  String get availabilityTitle => 'Ketersediaan item';

  @override
  String availabilitySubtitle(String outlet) {
    return '$outlet, perubahan dikemas kini serta-merta';
  }

  @override
  String get availabilityCategory => 'Kategori';

  @override
  String get availabilitySearch => 'Cari item';

  @override
  String get availabilityBackOffice =>
      'Urus stok GrabFood dan Foodpanda di Back Office.';

  @override
  String get availabilityNeedsConnection =>
      'Menukar ketersediaan memerlukan sambungan.';

  @override
  String get availabilityRefresh => 'Muat semula menu';

  @override
  String get availabilityDone => 'Selesai';

  @override
  String get availabilityItem => 'Item';

  @override
  String get availabilityChannelPos => 'POS';

  @override
  String get availabilityChannelKiosk => 'Kiosk';

  @override
  String get availabilityChannelMiniProgram => 'Mini Program';

  @override
  String get availabilityChannelMobileApp => 'Aplikasi Mudah Alih';

  @override
  String get availabilityAllChannels =>
      'POS, Kiosk, Mini Program dan Aplikasi Mudah Alih';

  @override
  String availabilitySwitch(String item, String channel) {
    return '$item di $channel';
  }

  @override
  String get availabilityMarkSoldOut => 'Tanda habis';

  @override
  String get availabilityMarkAvailable => 'Tanda tersedia';

  @override
  String availabilitySoldOutOn(String item, String channels) {
    return '$item habis dijual di $channels';
  }

  @override
  String availabilityAvailableOn(String item, String channels) {
    return '$item tersedia di $channels';
  }

  @override
  String availabilityMenuUpdated(int count, int changes) {
    return 'Menu dikemas kini ($count item, $changes perubahan)';
  }

  @override
  String get availabilityFailed => 'Perubahan itu tidak dibuat. Cuba lagi.';

  @override
  String get availabilityOffline =>
      'Tiada sambungan. Semak item itu apabila kembali dalam talian.';

  @override
  String get availabilityNoneSoldOut => 'Tiada item yang habis';

  @override
  String get availabilityNoneSoldOutBody =>
      'Item yang ditanda habis di mana-mana saluran dipaparkan di sini.';

  @override
  String get availabilityNoItems => 'Tiada item dalam kategori ini';

  @override
  String get availabilityNoItemsBody =>
      'Pilih Semua kategori untuk melihat semua item.';

  @override
  String get availabilityShowAll => 'Tunjuk semua';

  @override
  String get trainingOnToast => 'Mod latihan dihidupkan';

  @override
  String get trainingOffToast => 'Mod latihan dimatikan';

  @override
  String get trainingClearedToast => 'Pesanan latihan dikosongkan';

  @override
  String get trainingEndTitle => 'Tamatkan latihan';

  @override
  String trainingEndWho(String counter) {
    return 'Siapa yang menamatkan latihan di $counter?';
  }

  @override
  String get trainingEndButton => 'Tamatkan latihan';

  @override
  String get trainingEndedTitle => 'Mod latihan telah tamat';

  @override
  String get trainingEndedBody =>
      'Pesanan mulai sekarang ialah jualan sebenar.';

  @override
  String get trainingResumedTitle => 'Mod latihan masih hidup';

  @override
  String get trainingResumedBody =>
      'Ia tidak dapat ditamatkan. Minta orang lain menamatkan latihan sebelum anda menjual.';

  @override
  String get trainingOk => 'OK';

  @override
  String get trainingPaidTag => 'Mod latihan (tiada caj)';

  @override
  String get trainingPaidOff =>
      'Resit melalui e-mel atau QR dan invois cukai dimatikan semasa latihan';

  @override
  String get trainingPractice => 'Pesanan latihan';

  @override
  String trainingPracticeCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count di kaunter ini, disimpan 30 hari',
      one: '1 di kaunter ini, disimpan 30 hari',
    );
    return '$_temp0';
  }

  @override
  String get trainingClear => 'Kosongkan';

  @override
  String trainingClearWhat(int count, String counter) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Kosongkan $count pesanan latihan di $counter.',
      one: 'Kosongkan 1 pesanan latihan di $counter.',
    );
    return '$_temp0';
  }

  @override
  String get trainingApproveClear => 'Luluskan pengosongan';

  @override
  String get trainingRefundNote =>
      'Bayaran balik latihan. Tiada wang dipulangkan.';

  @override
  String get trainingLast30Days => '30 hari lepas';

  @override
  String get trainingNotFinished => 'Belum selesai';

  @override
  String get trainingHistoryNone => 'Belum ada pesanan latihan';

  @override
  String get trainingHistoryHint =>
      'Pesanan latihan dipaparkan di sini apabila dibayar.';

  @override
  String get trainingClearHint =>
      'Kosongkan penapis untuk melihat semua pesanan latihan.';

  @override
  String get trainingJustEnded => 'Latihan baru sahaja tamat. Cuba lagi.';

  @override
  String get trainingOpenDayFirst => 'Buka hari perniagaan hari ini dahulu.';

  @override
  String get taxInvoiceTitle => 'Invois cukai penuh';

  @override
  String taxInvoiceOrder(String number, String amount) {
    return 'Pesanan $number ($amount)';
  }

  @override
  String taxInvoiceOrderWhole(String number, String amount) {
    return 'Pesanan $number ($amount), seluruh bil';
  }

  @override
  String get taxInvoiceName => 'Syarikat atau nama';

  @override
  String get taxInvoiceNameHint => 'cth. Syarikat Anda Sdn Bhd';

  @override
  String get taxInvoiceNameMissing => 'Masukkan nama';

  @override
  String get taxInvoiceIdType => 'Jenis pendaftaran';

  @override
  String get taxInvoiceTypeBusiness => 'Perniagaan';

  @override
  String get taxInvoiceTypeMyKad => 'MyKad';

  @override
  String get taxInvoiceTypePassport => 'Pasport';

  @override
  String get taxInvoiceTypeMyTentera => 'MyTentera';

  @override
  String get taxInvoiceNumberBusiness => 'Nombor pendaftaran';

  @override
  String get taxInvoiceNumberMyKad => 'Nombor MyKad';

  @override
  String get taxInvoiceNumberPassport => 'Nombor pasport';

  @override
  String get taxInvoiceNumberMyTentera => 'Nombor MyTentera';

  @override
  String get taxInvoiceNumberBusinessHint => 'cth. 201901023456';

  @override
  String get taxInvoiceNumberMyKadHint => 'cth. 900101145678';

  @override
  String get taxInvoiceNumberPassportHint => 'cth. A12345678';

  @override
  String get taxInvoiceNumberMyTenteraHint => 'cth. 1234567';

  @override
  String get taxInvoiceNumberMissing => 'Masukkan nombor';

  @override
  String get taxInvoiceMyKadDigits => 'Nombor MyKad ada 12 digit';

  @override
  String get taxInvoiceTin => 'ID cukai (TIN)';

  @override
  String get taxInvoiceTinHint => 'cth. C20880012345';

  @override
  String get taxInvoiceTinWrong =>
      'Satu atau dua huruf, kemudian 8 hingga 12 digit';

  @override
  String get taxInvoiceSst => 'Nombor SST (pilihan)';

  @override
  String get taxInvoiceSstHint => 'cth. W10-1808-32000001';

  @override
  String get taxInvoiceTooLong => 'Terlalu panjang';

  @override
  String get taxInvoicePhone => 'Telefon';

  @override
  String get taxInvoicePhoneHint => 'cth. 03-2282 3456';

  @override
  String get taxInvoicePhoneWrong => 'Masukkan nombor telefon penuh';

  @override
  String get taxInvoiceEmail => 'E-mel (pilihan)';

  @override
  String get taxInvoiceEmailHint => 'cth. anda@syarikatanda.com';

  @override
  String get taxInvoiceEmailWrong => 'Masukkan alamat e-mel penuh';

  @override
  String get taxInvoiceAddress => 'Alamat';

  @override
  String get taxInvoiceAddressHint => 'cth. 12 Jalan Ampang';

  @override
  String get taxInvoiceAddressMissing => 'Masukkan alamat';

  @override
  String get taxInvoiceAddress2 => 'Alamat baris 2 (pilihan)';

  @override
  String get taxInvoiceAddress2Hint => 'cth. Tingkat 3, Menara ABC';

  @override
  String get taxInvoicePostcode => 'Poskod';

  @override
  String get taxInvoicePostcodeHint => 'cth. 50450';

  @override
  String get taxInvoicePostcodeWrong => 'Masukkan poskod 5 digit';

  @override
  String get taxInvoiceCity => 'Bandar';

  @override
  String get taxInvoiceCityHint => 'cth. Kuala Lumpur';

  @override
  String get taxInvoiceCityMissing => 'Masukkan bandar';

  @override
  String get taxInvoiceState => 'Negeri';

  @override
  String get taxInvoiceStateChoose => 'Pilih negeri';

  @override
  String get taxInvoiceNoEmail =>
      'Tanpa e-mel, pelanggan hanya mendapatkannya dengan mengimbas kod.';

  @override
  String get taxInvoiceFootLine =>
      'Dihantar ke MyInvois setelah pengurus meluluskan';

  @override
  String get taxInvoiceIssue => 'Keluarkan invois cukai';

  @override
  String taxInvoiceApprovalWhat(String number) {
    return 'Invois cukai penuh untuk Pesanan $number';
  }

  @override
  String get taxInvoiceApprove => 'Luluskan invois cukai';

  @override
  String get taxInvoiceRequested => 'Invois cukai diminta';

  @override
  String get taxInvoiceRequestedUnpaid =>
      'Invois cukai diminta. Ia dikeluarkan setelah pesanan dibayar.';

  @override
  String get taxInvoiceRequestedOffline =>
      'Invois cukai diminta. Nombornya tiba apabila tablet ini kembali dalam talian.';

  @override
  String taxInvoiceIssuedToast(String invoice) {
    return 'Invois cukai $invoice dikeluarkan';
  }

  @override
  String taxInvoiceNotIssuedToast(String number) {
    return 'Pesanan $number: invois cukai tidak dikeluarkan';
  }

  @override
  String taxInvoiceInvalidToast(String number) {
    return 'Pesanan $number: LHDN menolak invois cukai';
  }

  @override
  String taxInvoiceNotSentToast(String number) {
    return 'Pesanan $number: invois cukai tidak dihantar';
  }

  @override
  String get taxInvoiceSheetTitle => 'Invois cukai';

  @override
  String get taxInvoiceStageRequested => 'Diminta';

  @override
  String get taxInvoiceWaitingConnection => 'Menunggu sambungan';

  @override
  String get taxInvoiceWaitingNumber => 'Menunggu nombornya';

  @override
  String get taxInvoiceUnpaid => 'Dikeluarkan setelah pesanan dibayar';

  @override
  String get taxInvoiceIssued => 'Dikeluarkan';

  @override
  String get taxInvoiceChecking => 'LHDN sedang menyemaknya';

  @override
  String get taxInvoiceStuck =>
      'Belum sampai ke LHDN. Minta pengurus menyemaknya di Back Office.';

  @override
  String get taxInvoiceValid => 'Sah';

  @override
  String get taxInvoiceInvalid => 'LHDN menolaknya';

  @override
  String taxInvoiceErrorCodes(String codes) {
    return 'Kod LHDN: $codes';
  }

  @override
  String get taxInvoiceCorrect => 'Pengurus membetulkannya di Back Office';

  @override
  String get taxInvoiceNotIssued => 'Tidak dikeluarkan';

  @override
  String get taxInvoiceCancelled => 'Dibatalkan';

  @override
  String get taxInvoiceCredited => 'Dikreditkan';

  @override
  String get taxInvoiceNotSent => 'Tidak dihantar';

  @override
  String get taxInvoiceAskAgain => 'Minta semula';

  @override
  String get taxInvoiceCustomerScans =>
      'Pelanggan imbas untuk membuka invois mereka';

  @override
  String get taxInvoiceLhdnScan => 'Imbas untuk menyemaknya dengan LHDN';

  @override
  String get taxInvoiceRefundNote => 'Nota bayaran balik';

  @override
  String get taxInvoiceCreditNote => 'Nota kredit';

  @override
  String get taxInvoiceReasonConsolidated =>
      'Jualan ini sudah dalam e-invois bulan ini.';

  @override
  String get taxInvoiceReasonGeneralPublic =>
      'Jualan ini sudah ada e-invois umum.';

  @override
  String get taxInvoiceReasonExists => 'Pesanan ini sudah ada invois cukai.';

  @override
  String get taxInvoiceReasonCancelled => 'Pesanan telah dibatalkan.';

  @override
  String get taxInvoiceReasonNotOffered =>
      'Cawangan ini tidak mengeluarkan invois cukai.';

  @override
  String get taxInvoiceReasonNothingLeft => 'Tiada baki untuk diinvois.';

  @override
  String get taxInvoiceReasonGeneral =>
      'Pelayan tidak menerimanya. Minta pengurus menyemaknya di Back Office.';

  @override
  String get taxInvoiceOfferAbove =>
      'Melebihi RM 10,000: tawarkan invois cukai penuh';

  @override
  String taxInvoiceMergeRefused(String from, String to) {
    return '$from ada invois cukai yang diminta, jadi ia tidak boleh digabungkan ke $to.';
  }
}
