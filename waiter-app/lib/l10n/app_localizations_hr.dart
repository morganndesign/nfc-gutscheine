// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Croatian (`hr`).
class AppLocalizationsHr extends AppLocalizations {
  AppLocalizationsHr([String locale = 'hr']) : super(locale);

  @override
  String get appName => 'GiftCard Waiter';

  @override
  String get commonCancel => 'Otkaži';

  @override
  String get commonClose => 'Zatvori';

  @override
  String get commonBack => 'Nazad';

  @override
  String get commonDone => 'Gotovo';

  @override
  String get commonTryAgain => 'Pokušaj ponovo';

  @override
  String get commonScanAgain => 'Skeniraj ponovo';

  @override
  String get commonTapAgain => 'Ponovo prisloni karticu';

  @override
  String get commonOpenSettings => 'Otvori postavke';

  @override
  String get commonBackToSignIn => 'Nazad na prijavu';

  @override
  String get commonCheckAgain => 'Provjeri ponovo';

  @override
  String commonSupportCode(String code) {
    return 'Kôd $code';
  }

  @override
  String commonSupportCodeA11y(String code) {
    return 'Kôd za podršku $code';
  }

  @override
  String get commonCopied => 'Kopirano';

  @override
  String get redeemNothingBooked => 'Ništa nije knjiženo.';

  @override
  String get getManager => 'Molimo pozovite menadžera';

  @override
  String get splashLoading => 'Učitavanje';

  @override
  String get startupOfflineTitle => 'Nema internet veze';

  @override
  String get startupOfflineBody =>
      'Telefon nije povezan. Uključite Wi-Fi ili mobilne podatke, pa pokušajte ponovo.';

  @override
  String get startupHostNotFoundTitle => 'Server nije pronađen';

  @override
  String startupHostNotFoundBody(String host) {
    return 'Adresa $host ne postoji. Provjerite adresu servera.';
  }

  @override
  String get startupRefusedTitle => 'Server nije pokrenut';

  @override
  String startupRefusedBody(String host) {
    return 'Na adresi $host ništa ne odgovara. Provjerite radi li server i je li adresa tačna.';
  }

  @override
  String get startupTimeoutTitle => 'Server ne odgovara';

  @override
  String startupTimeoutBody(String host) {
    return '$host nije odgovorio na vrijeme. Provjerite mrežu, pa pokušajte ponovo.';
  }

  @override
  String get startupTlsTitle => 'Nema sigurne veze';

  @override
  String startupTlsBody(String host) {
    return 'Certifikat servera $host je odbijen. Provjerite datum i vrijeme na telefonu.';
  }

  @override
  String get startupServerErrorTitle => 'Problem na serveru';

  @override
  String startupServerErrorBody(String host, String status) {
    return '$host javlja problem (status $status). Pokušajte ponovo kasnije.';
  }

  @override
  String get startupInvalidResponseTitle => 'Pogrešna adresa servera';

  @override
  String startupInvalidResponseBody(String host) {
    return 'Na adresi $host nije GiftCard Pro server. Provjerite adresu servera.';
  }

  @override
  String get startupConfigurationTitle => 'Aplikacija nije ispravno podešena';

  @override
  String get startupConfigurationBody =>
      'Ova verzija aplikacije nema važeću adresu servera. Molimo pozovite menadžera.';

  @override
  String get startupStorageTitle => 'Zaštićena pohrana nije dostupna';

  @override
  String get startupStorageBody =>
      'Aplikacija ne može otvoriti zaštićenu pohranu. Ponovo pokrenite telefon, pa pokušajte ponovo.';

  @override
  String get startupUnknownTitle => 'Aplikacija se nije pokrenula';

  @override
  String get startupUnknownBody =>
      'Pokušajte ponovo. Ako se ponovi, molimo pozovite menadžera.';

  @override
  String startupServer(String url) {
    return 'Server: $url';
  }

  @override
  String startupDetail(String detail) {
    return 'Detalji: $detail';
  }

  @override
  String startupEnvironment(String name) {
    return 'Okruženje: $name';
  }

  @override
  String get startupChangeServer => 'Promijeni server';

  @override
  String get envDevelopment => 'Razvoj';

  @override
  String get envStaging => 'Staging';

  @override
  String get envProduction => 'Produkcija';

  @override
  String get envBadgeDevelopment => 'DEV';

  @override
  String get envBadgeStaging => 'STAGING';

  @override
  String envBadgeA11y(String name, String host) {
    return 'Testno okruženje $name, server $host. Dugo pritisnite za promjenu servera.';
  }

  @override
  String get serverTitle => 'Adresa servera';

  @override
  String get serverLabel => 'Adresa API-ja';

  @override
  String get serverHelp =>
      'Na primjer http://192.168.1.20:8000 (/api/v1 se dodaje).';

  @override
  String serverDefault(String url) {
    return 'Zadano u ovoj aplikaciji: $url';
  }

  @override
  String get serverSave => 'Sačuvaj i poveži';

  @override
  String get serverReset => 'Koristi zadano';

  @override
  String get serverInvalid =>
      'Adresa nije važeća. Počnite s http:// ili https://.';

  @override
  String get serverHttpsRequired => 'Ova verzija dozvoljava samo https adrese.';

  @override
  String get serverWrongPath => 'Adresa mora završavati s /api/v1.';

  @override
  String get signInTitle => 'Prijava';

  @override
  String get signInSubtitle => 'Prijavite se računom zaposlenika';

  @override
  String get signInEmailLabel => 'E-mail';

  @override
  String get signInEmailPlaceholder => 'ime@primjer.ba';

  @override
  String get signInPasswordLabel => 'Lozinka';

  @override
  String get signInPasswordShow => 'Prikaži lozinku';

  @override
  String get signInPasswordHide => 'Sakrij lozinku';

  @override
  String get signInForgot => 'Zaboravljena lozinka';

  @override
  String get signInSubmit => 'Prijavi se';

  @override
  String get signInLoading => 'Prijava u toku';

  @override
  String get signInNoAccess =>
      'Nemate pristup? Menadžer ga kreira u dashboardu.';

  @override
  String get signInErrorRequired => 'Obavezno polje';

  @override
  String get signInErrorEmailFormat => 'Provjerite e-mail adresu';

  @override
  String get signInErrorInvalid =>
      'E-mail ili lozinka nisu ispravni. Nakon previše pokušaja prijava je blokirana nekoliko minuta.';

  @override
  String get signInErrorNoPermission =>
      'Ovaj račun ne može iskorištavati vaučere. Molimo pozovite menadžera.';

  @override
  String signInErrorThrottled(String time) {
    return 'Previše pokušaja. Ponovo za $time.';
  }

  @override
  String signInRetryIn(String time) {
    return 'Ponovo za $time';
  }

  @override
  String get signInAvailable => 'Prijava je ponovo moguća';

  @override
  String get signInErrorServer =>
      'Prijava trenutno nije moguća. Pokušajte ponovo za trenutak.';

  @override
  String get signInOfflineBody => 'Za prijavu je potrebna veza.';

  @override
  String get signInCodeTitle => 'Unesi kod';

  @override
  String signInCodeBody(String email) {
    return '6-cifreni kod je poslan na $email.';
  }

  @override
  String get signInCodeLabel => 'Kod iz e-maila';

  @override
  String get signInCodeSubmit => 'Potvrdi';

  @override
  String get signInCodeResend => 'Pošalji novi kod';

  @override
  String get signInCodeSent => 'Novi kod je poslan.';

  @override
  String get signInCodeWait => 'Novi kod je moguć za nekoliko sekundi.';

  @override
  String get signInCodeWrong => 'Kod nije tačan. Provjeri posljednji e-mail.';

  @override
  String get signInCodeExpired =>
      'Kod je istekao ili je previše puta pogrešan. Prijavi se ponovo.';

  @override
  String get signInCodeLocked =>
      'Previše pogrešnih kodova. Račun je zaključan 60 minuta.';

  @override
  String get signInAppUpdated => 'Aplikacija je ažurirana. Prijavi se ponovo.';

  @override
  String get biometricsTitleFaceId => 'Otključavati pomoću Face ID-a?';

  @override
  String get biometricsTitleTouchId => 'Otključavati pomoću Touch ID-a?';

  @override
  String get biometricsTitleAndroid => 'Otključavati biometrijom?';

  @override
  String get biometricsBody =>
      'Brži početak svake smjene. Lozinka ostaje kao zamjena.';

  @override
  String get biometricsEnableFaceId => 'Koristi Face ID';

  @override
  String get biometricsEnableTouchId => 'Koristi Touch ID';

  @override
  String get biometricsEnableAndroid => 'Koristi biometriju';

  @override
  String get biometricsNotNow => 'Ne sada';

  @override
  String get biometricsReason => 'Za otključavanje aplikacije GiftCard Waiter';

  @override
  String biometricsPromptSubtitleAndroid(String restaurant) {
    return 'Za smjenu u restoranu $restaurant';
  }

  @override
  String get biometricsFailed => 'Nije potvrđeno. Pokušajte ponovo.';

  @override
  String get biometricsNotEnrolledFaceId =>
      'Face ID nije podešen. Podesite ga u postavkama.';

  @override
  String get biometricsNotEnrolledTouchId =>
      'Touch ID nije podešen. Podesite ga u postavkama.';

  @override
  String get biometricsNotEnrolledAndroid =>
      'Biometrija nije podešena. Podesite je u postavkama.';

  @override
  String get unlockButtonFaceId => 'Otključaj pomoću Face ID-a';

  @override
  String get unlockButtonTouchId => 'Otključaj pomoću Touch ID-a';

  @override
  String get unlockButtonAndroid => 'Otključaj';

  @override
  String get unlockUsePassword => 'Koristi lozinku';

  @override
  String get unlockChanged =>
      'Biometrija je promijenjena na ovom uređaju. Prijavite se lozinkom.';

  @override
  String get unlockLockedOut => 'Previše pokušaja. Koristite lozinku.';

  @override
  String get topBarRecent => 'Nedavno';

  @override
  String topBarMenu(String name) {
    return 'Meni, $name';
  }

  @override
  String get readyTitle => 'Skenirajte vaučer';

  @override
  String get readyHint =>
      'Usmjerite kameru na QR kôd vaučera – ispisan ili na telefonu gosta.';

  @override
  String get readyScan => 'Skeniraj vaučer';

  @override
  String get readyTapCard => 'Plati karticom';

  @override
  String get readySell => 'Prodaj vaučer';

  @override
  String get readyPendingTitle => 'Iskorištavanje još nije potvrđeno';

  @override
  String readyPendingBody(String amount, String last4) {
    return '$amount na vaučeru •••• $last4. Provjerava se automatski – ništa se ne knjiži dvaput.';
  }

  @override
  String get readyDeliveryTitle => 'Kartice su stigle';

  @override
  String readyDeliveryBody(String batch, String cards) {
    return '$batch · $cards';
  }

  @override
  String readyDeliveryBodyMany(int count) {
    return '$count isporuke';
  }

  @override
  String get readyDeliveryAction => 'Potvrdi';

  @override
  String readyPendingBooked(String amount) {
    return 'Nepotvrđeno iskorištavanje od $amount je knjiženo.';
  }

  @override
  String readyPendingNotBooked(String amount) {
    return 'Nepotvrđeno iskorištavanje od $amount nije knjiženo.';
  }

  @override
  String get readyOnline => 'Veza je ponovo uspostavljena';

  @override
  String get offlineTitle => 'Nema veze';

  @override
  String get offlineBody =>
      'Za iskorištavanje je potrebna veza, da se ništa ne knjiži dvaput.';

  @override
  String get maintenanceDefault =>
      'Planirano održavanje: iskorištavanje može kratko biti nedostupno.';

  @override
  String get maintenanceDismiss => 'Zatvori obavijest';

  @override
  String get scanDetected => 'Vaučer prepoznat';

  @override
  String get scanLookingUp => 'Provjeravamo vaučer …';

  @override
  String get scanSlow => 'Još provjeravamo …';

  @override
  String get cardTitle => 'Prislonite karticu';

  @override
  String get cardWaiting => 'Prislonite karticu gosta uz gornji dio telefona.';

  @override
  String get cardChecking => 'Kartica se provjerava …';

  @override
  String get cardSlow => 'Još trenutak – držite karticu uz telefon.';

  @override
  String get cardDone => 'Kartica provjerena';

  @override
  String get cardFailed => 'Kartica se nije mogla provjeriti.';

  @override
  String get balanceCardOverline => 'Vaučer';

  @override
  String balanceCardValidUntil(String date) {
    return 'Vrijedi do $date';
  }

  @override
  String get balanceCardNoExpiry => 'Bez roka važenja';

  @override
  String balanceCardMasked(String last4) {
    return '•••• $last4';
  }

  @override
  String balanceCardA11y(String restaurant, String spokenAmount, String last4) {
    return 'Vaučer $restaurant. Stanje $spokenAmount. Vaučer završava na $last4.';
  }

  @override
  String chargeVoucherNumberA11y(String number) {
    return 'Broj vaučera $number';
  }

  @override
  String get a11yChargeClose => 'Zatvori vaučer';

  @override
  String a11yAmount(String spokenAmount) {
    return 'Iznos $spokenAmount';
  }

  @override
  String get chargeEnterAmount => 'Unesi iznos';

  @override
  String chargeRedeem(String amount) {
    return 'Iskoristi $amount';
  }

  @override
  String chargeRedeemFull(String amount) {
    return 'Iskoristi cijeli iznos · $amount';
  }

  @override
  String get chargeHold => 'Držite za iskorištavanje';

  @override
  String get a11yHoldHint => 'Dvaput dodirnite i držite za iskorištavanje';

  @override
  String chargeRedeeming(String amount) {
    return 'Iskorištava se $amount …';
  }

  @override
  String chargeOverBalance(String diff) {
    return '$diff više od stanja';
  }

  @override
  String a11yOverBalance(String diff) {
    return '$diff više od stanja. Iskorištavanje nije moguće.';
  }

  @override
  String chargeUseBalance(String amount) {
    return 'Iskoristi stanje · $amount';
  }

  @override
  String chargeUseMax(String amount) {
    return 'Iskoristi maksimum · $amount';
  }

  @override
  String chargeMaxSingle(String amount) {
    return 'Najviše $amount po iskorištavanju';
  }

  @override
  String get chargeFullOnly => 'Ovdje se može iskoristiti samo cijelo stanje.';

  @override
  String get chargeVelocityTitle => 'Dosegnut je limit za ovaj vaučer';

  @override
  String chargeVelocityBodyTime(int minutes) {
    return 'Ponovo moguće za $minutes min. Ili pozovite menadžera.';
  }

  @override
  String chargeRateLimited(int seconds) {
    return 'Previše zahtjeva – ponovo moguće za $seconds s';
  }

  @override
  String chargeDailyLimit(String amount) {
    return 'Danas još najviše $amount ovim vaučerom';
  }

  @override
  String get chargePresentmentExpired =>
      'Za iskorištavanje ponovo skenirajte vaučer.';

  @override
  String get chargePendingTitle => 'Provjerava se ranije iskorištavanje';

  @override
  String chargePendingBody(String amount) {
    return '$amount je možda već iskorišteno. Iskorištavanje je moguće nakon provjere.';
  }

  @override
  String chargeEarlierBooked(String amount) {
    return 'Ranije iskorištavanje od $amount je knjiženo. Stanje ažurirano.';
  }

  @override
  String get keypadDoubleZero => 'Dvije nule';

  @override
  String get keypadDelete => 'Obriši';

  @override
  String get keypadDeleteHint => 'Dugo pritisnite za brisanje svega';

  @override
  String get keypadCleared => 'Iznos obrisan';

  @override
  String get keypadMaxReached => 'Dosegnut najveći iznos';

  @override
  String get badgeActive => 'Aktivna';

  @override
  String get badgeUsedUp => 'Potrošeno';

  @override
  String get badgeBlocked => 'Blokirana';

  @override
  String get badgeExpired => 'Istekla';

  @override
  String get voucherBlocked => 'Vaučer blokiran';

  @override
  String voucherBlockedReason(String reason) {
    return 'Razlog: $reason';
  }

  @override
  String get voucherExpired => 'Vaučer je istekao';

  @override
  String voucherExpiredBody(String date) {
    return 'Istekao $date. Molimo pozovite menadžera.';
  }

  @override
  String get voucherEmpty => 'Nema preostalog stanja';

  @override
  String get voucherEmptyBody => 'Ovaj vaučer je potpuno iskorišten.';

  @override
  String get redeemSlow => 'Spora veza – ponovni pokušaj';

  @override
  String get uncertainTitle => 'Veza prekinuta';

  @override
  String get uncertainBody => 'Provjeravamo … Ništa se ne knjiži dvaput.';

  @override
  String uncertainRetrying(int n) {
    return 'Pokušaj $n od 3';
  }

  @override
  String get uncertainGuestHint =>
      'Recite gostu: „Trenutak, molim, iskorištavanje se potvrđuje.“';

  @override
  String get uncertainFailedBody =>
      'Još nije potvrđeno. Provjerite ponovo – ništa se ne knjiži dvaput.';

  @override
  String get uncertainCancelled =>
      'Nije potvrđeno. Provjerava se automatski prije nego što se ovaj vaučer može ponovo iskoristiti.';

  @override
  String get uncertainCancelledGuestHint =>
      'Recite gostu: „Iskorištavanje još nije potvrđeno. Provjerit ćemo to prije novog iskorištavanja.“';

  @override
  String redeemBalanceChanged(String amount) {
    return 'Stanje se promijenilo: sada $amount';
  }

  @override
  String get successTitle => 'Iskorišteno';

  @override
  String successRemaining(String amount) {
    return 'Preostalo stanje $amount';
  }

  @override
  String get successEmpty => 'Vaučer je sada prazan';

  @override
  String get successNext => 'Skeniraj sljedeći vaučer';

  @override
  String get successNextCard => 'Sljedeća kartica';

  @override
  String get successShowGuest => 'Pokaži gostu';

  @override
  String successCard(String last4) {
    return 'Vaučer •••• $last4';
  }

  @override
  String get guestRemainingLabel => 'Preostalo stanje';

  @override
  String a11ySuccess(String amount, String balance) {
    return 'Iskorišteno $amount, preostalo stanje $balance';
  }

  @override
  String get problemNotRecognizedTitle => 'Nije vaučer ovog restorana';

  @override
  String get problemNotRecognizedBody =>
      'Ovaj kôd ovdje ne važi. Zatražite od gosta drugi vaučer ili pozovite menadžera.';

  @override
  String get problemCardOnlyTitle => 'Vaučer je na kartici';

  @override
  String get problemCardOnlyBody =>
      'Ovaj vaučer je na kartici. Prislonite gostovu karticu uz telefon.';

  @override
  String get problemCardNotRecognizedTitle => 'Kartica nije prihvaćena';

  @override
  String get problemCardNotRecognizedBody =>
      'Ova kartica nije potvrđena kao vaučer ovog restorana. Pozovite menadžera.';

  @override
  String get problemCardUnverifiedTitle => 'Kartica nije provjerena';

  @override
  String get problemCardUnverifiedBody =>
      'Provjera nije uspjela. Držite karticu mirno uz telefon i pokušajte ponovo. Ako opet ne uspije, pozovite menadžera.';

  @override
  String get problemCardNotUsableTitle => 'Kartica se ne može koristiti';

  @override
  String get problemCardNotUsableNotActive => 'Kartica još nije aktivirana.';

  @override
  String get problemCardNotUsableSuspended =>
      'Kartica je privremeno blokirana. Menadžer može pomoći.';

  @override
  String get problemCardNotUsableInvalid =>
      'Kartica više nije važeća. Menadžer može pomoći.';

  @override
  String get problemCardNotUsableOtherRestaurant =>
      'Ova kartica pripada drugom restoranu.';

  @override
  String get problemCardMovedTitle => 'Kartica je odmaknuta';

  @override
  String get problemCardMovedBody =>
      'Držite karticu mirno uz telefon dok se ne provjeri.';

  @override
  String get problemNfcOffTitle => 'NFC je isključen';

  @override
  String get problemNfcOffBody =>
      'Uključite NFC u postavkama telefona da biste čitali kartice.';

  @override
  String get problemNfcUnsupportedTitle => 'Ovaj telefon ne čita kartice';

  @override
  String get problemNfcUnsupportedBody =>
      'Skenirajte QR vaučere ili za kartice koristite telefon s NFC-om.';

  @override
  String get problemThrottledTitle => 'Previše skeniranja';

  @override
  String get problemThrottledBody => 'Skeniranje će uskoro ponovo biti moguće.';

  @override
  String problemScanAgainIn(String time) {
    return 'Skeniraj ponovo · $time';
  }

  @override
  String get problemNetworkBody =>
      'Vaučer nije provjeren. Provjerite Wi-Fi ili mobilne podatke, pa pokušajte ponovo.';

  @override
  String get problemServerTitle => 'Servis trenutno nije dostupan';

  @override
  String get problemServerBody =>
      'Problem nije do vaučera. Pokušajte ponovo za trenutak.';

  @override
  String get saleTitle => 'Prodaja vaučera';

  @override
  String get saleAmountLabel => 'Vrijednost vaučera';

  @override
  String saleAmountRange(String min, String max) {
    return 'Vrijednost mora biti između $min i $max.';
  }

  @override
  String saleContinue(String amount) {
    return 'Dalje · $amount';
  }

  @override
  String get salePaymentLabel => 'Plaćeno';

  @override
  String get salePaymentCash => 'Gotovina';

  @override
  String get salePaymentCardTerminal => 'POS terminal';

  @override
  String get salePaymentBankTransfer => 'Bankovni transfer';

  @override
  String get salePaymentComplimentary => 'Loyalty';

  @override
  String get saleReferenceLabel => 'Broj potvrde ili reference';

  @override
  String get saleReferenceRequired => 'Unesite broj potvrde ili reference.';

  @override
  String get saleReasonLabel => 'Za koga i zašto?';

  @override
  String get saleReasonRequired => 'Unesite razlog (najmanje 3 znaka).';

  @override
  String get saleEmailLabel => 'E-mail gosta (neobavezno)';

  @override
  String get saleEmailHelperPdf => 'Gost dobija vaučer kao PDF na e-mail.';

  @override
  String get saleEmailHelperNoMail => 'Sprema se uz vaučer.';

  @override
  String get saleEmailInvalid => 'Unesite ispravnu e-mail adresu.';

  @override
  String get saleRecipientLabel => 'Za koga? (neobavezno)';

  @override
  String get saleMessageLabel => 'Lična poruka (neobavezno)';

  @override
  String get saleMessageHelper => 'Na vaučeru i u PDF-u, do 300 znakova.';

  @override
  String saleSubmit(String amount) {
    return 'Prodaj vaučer · $amount';
  }

  @override
  String get saleSubmitting => 'Vaučer se prodaje …';

  @override
  String get saleFailedTitle => 'Vaučer nije prodan';

  @override
  String get saleFailedBody =>
      'Nijedan vaučer nije prodan. Provjerite vezu i pokušajte ponovo.';

  @override
  String get saleUncertainTitle => 'Prodaja nije potvrđena';

  @override
  String get saleUncertainBody =>
      'Odgovor nije stigao. Pokušajte ponovo – vaučer se neće prodati dvaput.';

  @override
  String get saleNotAllowedTitle => 'Nije dozvoljeno';

  @override
  String get saleNotAllowedBody =>
      'Ovaj račun ne može prodavati vaučere na ovom telefonu. Molimo pozovite menadžera.';

  @override
  String get saleDoneTitle => 'Vaučer prodan';

  @override
  String saleDoneValue(String amount) {
    return 'Vrijednost $amount';
  }

  @override
  String get saleDoneBody =>
      'Ispišite QR kôd za gosta. Prikazuje se samo sada.';

  @override
  String get salePrint => 'Ispiši vaučer';

  @override
  String get salePrinted => 'Poslano na pisač';

  @override
  String get salePrintFailed => 'Ispis nije uspio. Pokušajte ponovo.';

  @override
  String get saleAnother => 'Prodaj još jedan vaučer';

  @override
  String get saleLeaveTitle => 'Zatvoriti bez ispisa?';

  @override
  String get saleLeaveBody =>
      'QR kôd se ne može ponovo prikazati. Bez njega gost ne može iskoristiti vaučer.';

  @override
  String get saleLeaveConfirm => 'Ipak zatvori';

  @override
  String get saleLeaveUncertainTitle => 'Prodaja otvorena – ipak zatvoriti?';

  @override
  String get saleLeaveUncertainBody =>
      'Vaučer je možda već prodan. Samo „Pokušaj ponovo“ to provjerava bez dvostruke prodaje.';

  @override
  String get saleNoQrTitle => 'Vaučer je već prodan';

  @override
  String get saleNoQrBody =>
      'QR kôd se ovdje više ne može prikazati. Ako gost nema ispisan vaučer: u dashboardu otvorite vaučer › „Novi QR kod“.';

  @override
  String get saleQrA11y => 'QR kôd vaučera';

  @override
  String get saleCardDoneTitle => 'Kartica aktivirana';

  @override
  String get saleCardFailedTitle => 'Kartica nije aktivirana';

  @override
  String get saleCardNotUsable =>
      'Ova kartica se ne može prodati. Uzmite drugu karticu sa zalihe.';

  @override
  String get reloadReady => 'Prodaj / dopuni karticu';

  @override
  String get reloadTitle => 'Prodaja / dopuna kartice';

  @override
  String get reloadTap => 'Prislonite gostovu karticu uz telefon.';

  @override
  String get reloadTapAgain => 'Ponovo prislonite karticu da potvrdite.';

  @override
  String get reloadAmountLabel => 'Iznos dopune';

  @override
  String reloadAmountMax(String max) {
    return 'Najviše $max, inače se prekoračuje limit stanja.';
  }

  @override
  String reloadSubmit(String amount) {
    return 'Dopuni $amount';
  }

  @override
  String get reloadSubmitting => 'Dopunjava se …';

  @override
  String get reloadDoneTitle => 'Kartica dopunjena';

  @override
  String reloadDoneBody(String amount, String balance) {
    return '+$amount · novo stanje $balance';
  }

  @override
  String get reloadAnother => 'Sljedeća kartica';

  @override
  String get reloadFailedTitle => 'Nije dopunjeno';

  @override
  String get reloadFailedBody => 'Ništa nije knjiženo. Pokušajte ponovo.';

  @override
  String get reloadUncertainTitle => 'Dopuna nejasna';

  @override
  String get reloadUncertainBody =>
      'Nema odgovora servera. „Pokušaj ponovo“ provjerava je li dopunjeno, bez dvostrukog knjiženja.';

  @override
  String get reloadNotAllowedTitle => 'Dopuna nije moguća';

  @override
  String get reloadNotAllowedBody =>
      'Ova prijava ne smije dopunjavati kartice.';

  @override
  String get reloadOffTitle => 'Dopune isključene';

  @override
  String get reloadOffBody =>
      'Ovaj restoran ne dozvoljava dopunu kartica. Nove kartice se i dalje mogu prodavati.';

  @override
  String get reloadVoucherBlockedTitle => 'Vaučer je blokiran';

  @override
  String get reloadVoucherBlockedBody =>
      'Vaučer na ovoj kartici je blokiran i ne može se dopuniti. Menadžer može pomoći.';

  @override
  String get reloadVoucherExpiredTitle => 'Vaučer je istekao';

  @override
  String get reloadVoucherExpiredBody =>
      'Vaučer na ovoj kartici je istekao i ne može se dopuniti.';

  @override
  String get loyaltyNotAllowedTitle => 'Loyalty nije dozvoljen';

  @override
  String get loyaltyNotAllowedBody =>
      'Ova prijava ne smije davati Loyalty. Odaberite drugi način plaćanja.';

  @override
  String get loyaltyVoucherOnlyBody =>
      'Loyalty samo na Loyalty vaučeru. Odaberite drugi način plaćanja.';

  @override
  String get reloadLoyaltyNote =>
      'Loyalty kartica: bez plaćanja, nije prihod. Samo upišite razlog.';

  @override
  String get reloadLoyaltyOnlyTitle => 'Loyalty kartica';

  @override
  String get reloadLoyaltyOnlyBody =>
      'Ova kartica se dopunjava samo Loyalty-jem, a ova prijava ga ne smije davati. Vlasnik to može dozvoliti.';

  @override
  String get reloadCardReplaced =>
      'Ova kartica je zamijenjena. Prislonite novu karticu gosta uz telefon.';

  @override
  String get reloadCardRevoked =>
      'Ova kartica je van upotrebe i ne može se dopuniti.';

  @override
  String get reloadCardLost =>
      'Ova kartica je prijavljena kao izgubljena. Menadžer može pomoći.';

  @override
  String get reloadCardNotInStock =>
      'Ova kartica još nije na zalihi. Prvo potvrdite isporuku.';

  @override
  String get reloadCardOtherCard =>
      'Ovo je druga kartica. Za potvrdu prislonite istu karticu uz telefon.';

  @override
  String get reloadNewCardTitle => 'Nova kartica – dopunite stanje';

  @override
  String reloadNewCardBody(String number) {
    return 'Kartica $number sa zalihe. Uz ovaj iznos se prodaje i aktivira.';
  }

  @override
  String reloadNewCardDoneBody(String number, String balance) {
    return 'Kartica $number je aktivna · stanje $balance';
  }

  @override
  String get reloadNewCardNotAllowedBody =>
      'Ovo je nova kartica. Aktivira je osoba koja smije prodavati vaučere.';

  @override
  String get reloadLeaveUncertainTitle => 'Dopuna otvorena – ipak zatvoriti?';

  @override
  String get reloadLeaveUncertainBody =>
      'Možda je već dopunjeno. Samo „Pokušaj ponovo“ to provjerava bez dvostrukog knjiženja.';

  @override
  String get qrTitle => 'Skeniraj vaučer';

  @override
  String get qrHint => 'Usmjerite kameru na QR kôd vaučera';

  @override
  String get qrNotVoucher => 'Ovaj QR kôd nije vaučer';

  @override
  String get qrDark => 'Pretamno? Uključite svjetlo.';

  @override
  String get qrTorchOn => 'Uključi svjetlo';

  @override
  String get qrTorchOff => 'Isključi svjetlo';

  @override
  String get recentTitle => 'Nedavno';

  @override
  String recentSummary(int count, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count iskorištavanja',
      few: '$count iskorištavanja',
      one: '$count iskorištavanje',
    );
    return '$_temp0 · $amount danas';
  }

  @override
  String recentRowRemaining(String amount) {
    return 'Ostatak $amount';
  }

  @override
  String get recentRowEmpty => 'Vaučer sada prazan';

  @override
  String recentRowA11y(
    String time,
    String last4,
    String amount,
    String balance,
  ) {
    return '$time, vaučer završava na $last4, iskorišteno $amount, preostalo stanje $balance';
  }

  @override
  String get recentEmptyTitle => 'Još nema iskorištavanja';

  @override
  String get recentEmptyBody =>
      'Iskorištavanja s ovog telefona prikazuju se ovdje do 04:00 h.';

  @override
  String get recentFooter => 'Samo ovaj telefon · briše se u 04:00 h';

  @override
  String get recentLimit => 'Posljednjih 200 iskorištavanja';

  @override
  String get recentDetailTitle => 'Iskorištavanje';

  @override
  String get recentDetailTime => 'Vrijeme';

  @override
  String get recentDetailVoucher => 'Vaučer';

  @override
  String get recentDetailAmount => 'Iznos';

  @override
  String get recentDetailRemaining => 'Preostalo stanje';

  @override
  String get recentDetailTransaction => 'Transakcija';

  @override
  String get recentDetailSupportCode => 'Kôd za podršku';

  @override
  String get recentDetailReverseHint =>
      'Pogrešan iznos? Menadžer ga može stornirati u dashboardu.';

  @override
  String get menuClose => 'Zatvori meni';

  @override
  String get menuAccount => 'Račun';

  @override
  String get menuRestaurant => 'Restoran';

  @override
  String get menuDevice => 'Uređaj';

  @override
  String get menuSectionSettings => 'Postavke';

  @override
  String get menuLanguage => 'Jezik';

  @override
  String get menuLanguageFailed => 'Jezik nije promijenjen. Pokušajte ponovo.';

  @override
  String get menuTheme => 'Izgled';

  @override
  String get menuThemeSystem => 'Kao sistem';

  @override
  String get menuThemeLight => 'Svijetlo';

  @override
  String get menuThemeDark => 'Tamno';

  @override
  String get menuSunlightTip => 'Na otvorenom je svijetla tema čitljivija.';

  @override
  String get menuSound => 'Zvukovi';

  @override
  String get menuHaptics => 'Vibracija';

  @override
  String get menuHapticsUnavailable => 'Nije dostupno na ovom uređaju';

  @override
  String get menuKeepScreenOn => 'Ekran uvijek uključen';

  @override
  String get menuKeepScreenOnCaption => 'Tokom skeniranja i iskorištavanja';

  @override
  String get menuHelp => 'Pomoć';

  @override
  String menuVersion(String version) {
    return 'Verzija $version';
  }

  @override
  String get menuSignOut => 'Odjavi se';

  @override
  String get menuSignOutConfirmTitle => 'Odjaviti se?';

  @override
  String get menuSignOutConfirmBody =>
      'Historija smjene na ovom uređaju bit će izbrisana.';

  @override
  String get menuSignOutConfirmAction => 'Odjavi se';

  @override
  String get menuCards => 'Kartice';

  @override
  String get menuCardsReceive => 'Potvrdi isporuku';

  @override
  String get menuCardsFind => 'Pronađi karticu';

  @override
  String get menuCardsOrder => 'Naruči kartice';

  @override
  String get menuCardsPickup => 'Izdaj online karticu';

  @override
  String get cardsReceiveNone => 'Nema isporuke na čekanju.';

  @override
  String cardsReceiveBatch(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count kartica',
      few: '$count kartice',
      one: '$count kartica',
    );
    return '$_temp0';
  }

  @override
  String get cardsReceiveOnHold => 'Provjerava se – broj se nije slagao.';

  @override
  String get cardsReceiveCount => 'Koliko kartica je u paketu?';

  @override
  String cardsReceiveContinue(int count) {
    return 'Nastavi sa $count';
  }

  @override
  String get cardsReceiveTap =>
      'Prislonite jednu karticu iz paketa uz telefon.';

  @override
  String get cardsReceiveDone =>
      'Isporuka potvrđena – kartice su spremne za prodaju.';

  @override
  String get cardsReceiveHold =>
      'Broj se ne slaže. GiftCard Pro provjerava isporuku.';

  @override
  String get cardsReceiveWrongCard => 'Ova kartica nije iz ove isporuke.';

  @override
  String get cardsOrderCount => 'Koliko kartica je potrebno?';

  @override
  String get cardsOrderHint =>
      'Do 1.000 kartica. GiftCard Pro potvrđuje narudžbu i šalje kartice.';

  @override
  String cardsOrderSubmit(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Naruči $count kartica',
      few: 'Naruči $count kartice',
      one: 'Naruči $count karticu',
    );
    return '$_temp0';
  }

  @override
  String get cardsOrderDone =>
      'Narudžba poslana. Čim kartice krenu, pojavit će se pod „Potvrdi isporuku“.';

  @override
  String cardsOrderOpen(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Narudžba za $count kartica čeka odgovor.',
      few: 'Narudžba za $count kartice čeka odgovor.',
      one: 'Narudžba za $count karticu čeka odgovor.',
    );
    return '$_temp0';
  }

  @override
  String cardsOrderDeclined(String reason) {
    return 'Zadnja narudžba odbijena: $reason';
  }

  @override
  String get cardsOrderTooMany => 'Već 3 narudžbe čekaju odgovor.';

  @override
  String get cardsFindLabel => 'Broj kartice';

  @override
  String get cardsFindHelper =>
      'Prikazan uz vaučer na dashboardu, npr. B-2026-0001-0042';

  @override
  String get cardsFindAction => 'Traži';

  @override
  String get cardsFindNotFound => 'Nema kartice s tim brojem.';

  @override
  String get cardsStateActive => 'Aktivna';

  @override
  String get cardsStateSuspended => 'Blokirana';

  @override
  String get cardsStateReplaced => 'Zamijenjena';

  @override
  String get cardsStateAvailable => 'Na zalihi';

  @override
  String get cardsStateOther => 'Nije u upotrebi';

  @override
  String cardsBalance(String amount) {
    return 'Stanje $amount';
  }

  @override
  String get cardsSuspend => 'Blokiraj karticu';

  @override
  String get cardsResume => 'Deblokiraj karticu';

  @override
  String get cardsReplace => 'Zamijeni karticu';

  @override
  String get cardsReasonTitle => 'Razlog';

  @override
  String get cardsReasonLost => 'Izgubljena';

  @override
  String get cardsReasonStolen => 'Ukradena';

  @override
  String get cardsReasonDamaged => 'Oštećena';

  @override
  String get cardsReasonFound => 'Pronađena';

  @override
  String get cardsReplaceTap =>
      'Prislonite novu karticu sa zalihe uz telefon. Stanje prelazi na nju.';

  @override
  String get cardsReplaceTapOld => 'Prislonite staru karticu gosta uz telefon.';

  @override
  String get cardsReplaceOwnerOnly =>
      'Izgubljenu ili ukradenu karticu zamjenjuje samo vlasnik. Blokirajte je sada da više ne plaća.';

  @override
  String cardsReplaceDone(String number) {
    return 'Zamijenjena karticom $number. Stara kartica više ne vrijedi.';
  }

  @override
  String get cardsSuspendDone => 'Blokirana – kartica više ne plaća.';

  @override
  String get cardsResumeDone => 'Deblokirana – kartica ponovo plaća.';

  @override
  String get cardsResumeTap =>
      'Prislonite pronađenu karticu uz telefon. Deblokira se samo kartica koja je ovdje.';

  @override
  String get cardsResumeCompromised =>
      'Ova kartica se iz sigurnosnih razloga više ne može deblokirati. Zamijenite je – stanje prelazi na novu karticu.';

  @override
  String get cardsVoucherBlocked => 'Vaučer blokiran – ne plaća';

  @override
  String get cardsVoucherExpired => 'Vaučer je istekao';

  @override
  String get cardsVoucherClosed => 'Vaučer je zatvoren';

  @override
  String get cardsErrorState =>
      'Kartica je u međuvremenu promijenila stanje. Potražite je ponovo.';

  @override
  String get cardsErrorOtherCard =>
      'To je bila druga kartica. Prislonite baš ovu karticu uz telefon.';

  @override
  String get cardsErrorForbidden =>
      'Ova prijava to ne smije. Izgubljenu karticu zamjenjuje samo vlasnik.';

  @override
  String get cardsErrorNotLinked => 'Ova kartica nije vezana za vaučer.';

  @override
  String get cardsErrorUncertain =>
      'Nema odgovora servera. Ponovo potražite karticu da vidite je li uspjelo.';

  @override
  String get pickupScan =>
      'Skenirajte QR kod iz gostovog maila. Zatim prislonite novu karticu sa zalihe uz telefon.';

  @override
  String get pickupScanAction => 'Skeniraj QR kod';

  @override
  String get pickupScanTitle => 'QR kod iz maila';

  @override
  String pickupVoucher(String balance) {
    return 'Online vaučer · stanje $balance';
  }

  @override
  String get pickupTap =>
      'Prislonite novu karticu sa zalihe uz telefon. Ona preuzima stanje; QR kod iz maila tada prestaje važiti.';

  @override
  String get pickupTapAction => 'Izdaj karticu';

  @override
  String get pickupDoneTitle => 'Kartica izdana';

  @override
  String pickupDoneBody(String number, String balance) {
    return 'Kartica $number je aktivna · stanje $balance. QR kod iz maila više ne važi.';
  }

  @override
  String get pickupNext => 'Sljedeći vaučer';

  @override
  String get pickupErrorNotRecognized => 'Ovaj kôd ovdje ne važi.';

  @override
  String get pickupErrorNotOnline =>
      'Ovo nije online kupljen vaučer. Kartica se izdaje samo za online vaučere uz koje je naručena.';

  @override
  String get pickupErrorNoCard => 'Uz ovaj vaučer nije naručena kartica.';

  @override
  String get pickupErrorPickedUp => 'Kartica za ovaj vaučer je već izdana.';

  @override
  String pickupErrorTooEarly(String date) {
    return 'Kartica se može izdati od $date (24 sata poslije plaćanja).';
  }

  @override
  String get pickupErrorScanAgain =>
      'Prošlo je previše vremena. Ponovo skenirajte QR kod.';

  @override
  String get pickupErrorNotUsable =>
      'Ovaj vaučer je blokiran ili istekao. Molimo pozovite menadžera.';

  @override
  String get cardsFailed => 'To nije uspjelo. Pokušajte ponovo.';

  @override
  String get readyLoyalty => 'Kartica vjernosti';

  @override
  String get loyaltyScan =>
      'Skenirajte QR kod gostove kartice vjernosti (Apple Wallet ili stranica kartice). Ako ga kamera ne čita, upišite broj kartice.';

  @override
  String get loyaltyScanAction => 'Skeniraj QR kod';

  @override
  String get loyaltyScanTitle => 'QR kod kartice vjernosti';

  @override
  String get loyaltyNumberLabel => 'Broj kartice';

  @override
  String get loyaltyNumberHelper => '8 cifara ispod QR koda';

  @override
  String get loyaltyFind => 'Pronađi karticu';

  @override
  String loyaltyCardNumber(String number) {
    return 'Kartica $number';
  }

  @override
  String loyaltyStampsProgress(int count, String total) {
    return 'Pečati: $count od $total';
  }

  @override
  String loyaltyStampsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count pečata',
      few: '$count pečata',
      one: '$count pečat',
    );
    return '$_temp0';
  }

  @override
  String loyaltyPointsCount(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: '$count bodova',
      few: '$count boda',
      one: '$count bod',
    );
    return '$_temp0';
  }

  @override
  String loyaltyStampsGive(int count) {
    String _temp0 = intl.Intl.pluralLogic(
      count,
      locale: localeName,
      other: 'Dodaj $count pečata',
      few: 'Dodaj $count pečata',
      one: 'Dodaj $count pečat',
    );
    return '$_temp0';
  }

  @override
  String get loyaltyStampsFewer => 'Jedan pečat manje';

  @override
  String get loyaltyStampsMore => 'Jedan pečat više';

  @override
  String get loyaltyBillLabel => 'Iznos računa';

  @override
  String loyaltyBillHelper(int n, String amount) {
    String _temp0 = intl.Intl.pluralLogic(
      n,
      locale: localeName,
      other: '$n bodova po $amount',
      few: '$n boda po $amount',
      one: '$n bod po $amount',
    );
    return '$_temp0';
  }

  @override
  String get loyaltyPointsGive => 'Dodaj bodove';

  @override
  String get loyaltyRewards => 'Nagrade';

  @override
  String get loyaltyRedeem => 'Iskoristi';

  @override
  String get loyaltyRedeemNotYet => 'Na kartici još nema dovoljno';

  @override
  String loyaltyRedeemConfirmTitle(String reward) {
    return 'Iskoristiti $reward?';
  }

  @override
  String loyaltyRedeemConfirmBody(String cost) {
    return 'Sa kartice se skida $cost. Zatim predajte nagradu gostu.';
  }

  @override
  String loyaltyDoneEarned(String gain, String total) {
    return 'Dodano $gain · sada $total';
  }

  @override
  String loyaltyDoneRedeemed(String reward, String total) {
    return '$reward iskorišteno · sada $total';
  }

  @override
  String get loyaltyNext => 'Sljedeći gost';

  @override
  String get loyaltyProgramEnded =>
      'Ovaj program vjernosti je završen: nema više pečata ni nagrada.';

  @override
  String get loyaltyErrorNotACard =>
      'To nije kartica vjernosti. Skenirajte njen QR kod ili upišite broj od 8 cifara.';

  @override
  String get loyaltyErrorNotRecognized => 'Ova kartica ovdje nije poznata.';

  @override
  String get loyaltyErrorBlocked =>
      'Ova kartica je blokirana. Molimo pozovite menadžera.';

  @override
  String get loyaltyErrorUnavailable =>
      'Ovaj program ili nagrada više ne postoji.';

  @override
  String get loyaltyErrorNotEnough => 'Za ovu nagradu još nema dovoljno.';

  @override
  String get loyaltyErrorQrRequired =>
      'Nagrade samo uz QR kod gosta: skenirajte ga.';

  @override
  String get loyaltyErrorAmount => 'Provjerite iznos ili broj pečata.';

  @override
  String get loyaltyErrorThrottled =>
      'Previše nepoznatih kodova. Sačekajte nekoliko minuta.';

  @override
  String get loyaltyErrorOff =>
      'Kartice vjernosti su isključene za ovaj restoran ili ovu prijavu.';

  @override
  String get loyaltyErrorNoAnswer =>
      'Nema odgovora servera. Pokušajte ponovo – ništa se ne knjiži dvaput.';

  @override
  String get onecardMoney => 'Novac na kartici';

  @override
  String get onecardNoMoney => 'Na kartici još nema novca.';

  @override
  String get onecardAmountLabel => 'Iznos';

  @override
  String get onecardPay => 'Plati karticom';

  @override
  String onecardPaySubmit(String amount) {
    return 'Plati $amount';
  }

  @override
  String onecardPayAll(String amount) {
    return 'Sve: $amount';
  }

  @override
  String onecardPayConfirmTitle(String amount) {
    return 'Platiti $amount sa kartice?';
  }

  @override
  String onecardPayConfirmBody(String balance) {
    return 'Na kartici ostaje $balance.';
  }

  @override
  String get onecardTopUp => 'Dopuni';

  @override
  String onecardTopUpSubmit(String amount) {
    return 'Dopuni $amount';
  }

  @override
  String get onecardAddVoucher => 'Dodaj papirni vaučer';

  @override
  String get onecardAddVoucherBody =>
      'Skenirajte QR kod papirnog vaučera. Novac prelazi na karticu, a papirni vaučer više ne važi.';

  @override
  String get onecardAddVoucherScanTitle => 'QR kod vaučera';

  @override
  String get onecardPrograms => 'Programi';

  @override
  String onecardDoneProgram(String program, String done) {
    return '$program: $done';
  }

  @override
  String onecardDonePaid(String amount, String balance) {
    return 'Plaćeno $amount · ostaje $balance';
  }

  @override
  String onecardDoneToppedUp(String amount, String balance) {
    return 'Dopunjeno $amount · sada $balance';
  }

  @override
  String onecardDoneVoucherAdded(String number, String balance) {
    return 'Vaučer $number dodan · sada $balance';
  }

  @override
  String get onecardErrorQrRequired =>
      'Plaćanje i papirni vaučer samo uz QR kod gosta: skenirajte ga.';

  @override
  String get onecardErrorNotEnoughMoney => 'Na kartici nema dovoljno novca.';

  @override
  String get onecardErrorVoucherNotRecognized =>
      'Ovaj vaučer ovdje nije poznat ili je već na kartici.';

  @override
  String get onecardErrorVoucherState =>
      'Ovaj vaučer ne može na karticu (blokiran, istekao ili potrošen).';

  @override
  String get sessionExpired => 'Sesija je istekla';

  @override
  String get sessionExpiredBody => 'Prijavite se ponovo za nastavak.';

  @override
  String get sessionExpiredAction => 'Ponovo se prijavi';

  @override
  String get forbiddenTitle => 'Nema dozvole za iskorištavanje';

  @override
  String get forbiddenBody =>
      'Ovaj račun više ne može iskorištavati vaučere. Molimo pozovite menadžera.';

  @override
  String get deviceRevokedTitle => 'Uređaj je uklonjen';

  @override
  String get deviceRevokedBody =>
      'Uređaj više nije odobren za ovaj restoran. Molimo pozovite menadžera.';

  @override
  String get deviceRevokedAction => 'Prijavi se';

  @override
  String get suspendedTitle => 'Iskorištavanje je pauzirano';

  @override
  String get suspendedBody =>
      'Račun restorana je pauziran. Molimo pozovite menadžera.';

  @override
  String get deactivatedTitle => 'Račun je deaktiviran';

  @override
  String get deactivatedBody =>
      'Ovaj račun se više ne može koristiti. Molimo pozovite menadžera.';

  @override
  String get updateTitle => 'Potrebno ažuriranje';

  @override
  String get updateBody =>
      'Ova verzija više nije podržana. Ažurirajte za nastavak rada.';

  @override
  String get updateAction => 'Ažuriraj sada';

  @override
  String get cameraDeniedTitle => 'Pristup kameri je isključen';

  @override
  String get cameraDeniedBody =>
      'Dozvolite pristup kameri u postavkama za skeniranje QR kodova.';

  @override
  String get cameraDeniedAction => 'Otvori postavke';

  @override
  String get cameraRestrictedBody =>
      'Kamera je ograničena na ovom uređaju. Molimo pozovite menadžera.';

  @override
  String get cameraUnavailableTitle => 'Kamera nije dostupna';

  @override
  String get cameraUnavailableBody =>
      'Zatvorite druge aplikacije koje koriste kameru, pa pokušajte ponovo.';

  @override
  String get introSkip => 'Preskoči';

  @override
  String get introNext => 'Dalje';

  @override
  String get introStart => 'Počni';

  @override
  String introPage(int n) {
    return 'Stranica $n od 3';
  }

  @override
  String get intro1Title => 'Skenirajte vaučer';

  @override
  String get intro1Body =>
      'Usmjerite kameru na QR kôd. Stanje se odmah pojavi.';

  @override
  String get intro2Title => 'Unesite iznos, iskoristite';

  @override
  String intro2Body(String threshold) {
    return 'Pogledajte stanje, unesite iznos, gotovo. Od $threshold držite za potvrdu.';
  }

  @override
  String get intro3Title => 'Nikad dvaput knjiženo';

  @override
  String get intro3Body =>
      'Iskorištavanje radi samo uz vezu. Iskorištavanja iz smjene su pod „Nedavno“.';

  @override
  String get stationTitle => 'Personalizacija kartica';

  @override
  String get stationChoose => 'Odaberite seriju';

  @override
  String get stationEmpty => 'Nijedna serija ne čeka personalizaciju.';

  @override
  String get stationChooseHint =>
      'Dodirnite seriju, pa prislanjajte prazne kartice uz telefon jednu po jednu.';

  @override
  String stationProgress(String done, String total) {
    return '$done od $total gotovo';
  }

  @override
  String get stationNoCard =>
      'Kartica nije prepoznata. Ponovo dodirnite seriju.';

  @override
  String get stationCompleteTitle => 'Serija gotova';

  @override
  String stationCompleteBody(String total) {
    return 'Svih $total kartica je personalizovano. Sada seriju oslobodite u dashboardu pod „Serije kartica“.';
  }

  @override
  String get stationWaiting => 'Prislonite praznu karticu uz telefon.';

  @override
  String get stationWorking => 'Personalizacija – ne pomičite karticu.';

  @override
  String stationDone(String number) {
    return 'Kartica $number gotova';
  }

  @override
  String get stationFailed => 'Kartica nije gotova. Prislonite je ponovo.';

  @override
  String get stationRejected => 'Kartica nije iz ove serije ili je već gotova.';

  @override
  String get stationUnknownChip => 'Nepoznata kartica – odvojite je.';

  @override
  String get stationBatchClosed =>
      'Ova serija više nije u proizvodnji – nema više kartica.';

  @override
  String get stationFinish => 'Završi seriju';

  @override
  String a11ySpokenAmount(int euros, String cents) {
    String _temp0 = intl.Intl.pluralLogic(
      euros,
      locale: localeName,
      other: '$euros eura',
      few: '$euros eura',
      one: '$euros euro',
    );
    return '$_temp0 $cents';
  }

  @override
  String a11yVoucherLoaded(String restaurant, String spokenAmount) {
    return '$restaurant. Stanje $spokenAmount.';
  }

  @override
  String a11yProblem(String title, String body) {
    return '$title. $body';
  }

  @override
  String get a11yReady => 'Spremno za sljedeći vaučer';

  @override
  String get a11yScanAvailable => 'Skeniranje ponovo moguće';

  @override
  String get a11yRedeemAvailable => 'Iskorištavanje ponovo moguće';
}
