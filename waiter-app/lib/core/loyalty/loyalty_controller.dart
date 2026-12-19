import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:uuid/uuid.dart';

import '../api/api_failure.dart';
import '../api/models.dart';
import '../api/waiter_api.dart';
import '../state/session_controller.dart';
import '../state/session_state.dart';
import 'loyalty_models.dart';

/// Why the last loyalty step did not happen (shown as a banner, the real reason).
enum LoyaltyProblem {
  /// Neither a loyalty QR nor an 8-digit card number (checked on the phone, nothing sent).
  notACard,

  /// LOYALTY_CARD_NOT_RECOGNIZED: no card of this restaurant behind the code.
  notRecognized,

  /// LOYALTY_CARD_BLOCKED.
  blocked,

  /// LOYALTY_PROGRAM_UNAVAILABLE: the program ended or the reward is gone.
  unavailable,

  /// LOYALTY_BALANCE_INSUFFICIENT.
  notEnough,

  /// LOYALTY_QR_REQUIRED: a reward needs the guest's QR, not the typed number.
  qrRequired,

  /// INVALID_AMOUNT (too many stamps at once, a bill out of range) or a bill that is not an amount.
  invalidAmount,

  /// PRESENTMENT_THROTTLED: too many unknown codes; wait.
  throttled,

  /// MODULE_DISABLED or no right to stamp: Loyalty is off for this restaurant or this sign-in.
  off,

  /// No answer (offline, timeout, server error): a retry is safe, it never books twice.
  noAnswer,

  /// One card: paying or adding a paper voucher needs the guest's QR, not the typed number.
  moneyQrRequired,

  /// One card: INSUFFICIENT_BALANCE, the card does not hold the amount.
  notEnoughMoney,

  /// One card: MEDIUM_NOT_RECOGNIZED, the paper voucher's QR is unknown or already on a card.
  voucherNotRecognized,

  /// One card: INVALID_VOUCHER_STATE, the paper voucher is blocked, expired or used up.
  voucherState,

  /// One card top-up by card terminal or bank transfer without the receipt or reference number.
  referenceMissing,

  /// One card top-up as Loyalty (complimentary) without the reason.
  reasonMissing,

  failed,
}

enum LoyaltyPhase { idle, busy }

/// A money booking on one card.
enum OneCardAction { topUp, pay, addVoucher }

/// What the last money booking on one card did (the screen confirms it).
@immutable
class OneCardDone {
  const OneCardDone({required this.action, required this.amount, required this.balance, this.voucherNumber});

  final OneCardAction action;

  /// Minor units topped up, paid or brought by the paper voucher.
  final int amount;

  /// The money on the card afterwards.
  final int balance;
  final String? voucherNumber;
}

/// S27 · Loyalty card at the till (decision 2026-12-17): the guest shows the QR of their member card (Wallet or the
/// card page), or staff type its 8-digit number; staff give stamps or points and redeem a reward. Every write carries
/// the code again, so nothing is booked on a card that is not here; rewards need the QR.
///
/// A write that got no answer keeps its Idempotency-Key: "try again" answers the first booking instead of stamping
/// twice. A changed input (another count, another reward) starts a new key.
class LoyaltyController extends ChangeNotifier {
  LoyaltyController({required WaiterApi api, required SessionController session, Uuid uuid = const Uuid()})
    : _api = api,
      _session = session,
      _uuid = uuid;

  final WaiterApi _api;
  final SessionController _session;
  final Uuid _uuid;
  bool _disposed = false;

  LoyaltyPhase phase = LoyaltyPhase.idle;

  /// The card found by the last scan or number.
  LoyaltyCardInfo? card;

  /// One card for everything (decision 2026-12-18): every program of the guest and the money on the card; null while
  /// the restaurant has it off (then [card] is all there is).
  OneCardView? oneCard;

  /// The code the card was found with (QR text or card number): sent again with every booking.
  String? _code;

  /// Whether [card] was found by its QR (rewards possible) or by the typed number (stamps and points only).
  bool get viaQr => _code != null && loyaltyQrPattern.hasMatch(_code!);

  /// Stamps to give at once (stamp cards).
  int count = 1;

  LoyaltyProblem? problem;

  /// The last booking (the screen confirms it).
  LoyaltyBooking? done;

  /// The last money booking on one card (the screen confirms it).
  OneCardDone? moneyDone;

  /// The open attempt: what it books and its key, kept until a definitive answer.
  String? _attempt;
  String? _attemptKey;

  /// The server's maximum stamps at a time (`giftcard.loyalty.max_stamps_per_visit`).
  static const int maxStamps = 10;

  /// Step 1: what the camera read or what was typed.
  Future<void> find(String raw) async {
    if (phase != LoyaltyPhase.idle) return;
    final String text = raw.trim();
    final String? number = loyaltyCardNumber(text);
    final String? code = loyaltyQrPattern.hasMatch(text) ? text : number;
    if (code == null) {
      _update(() {
        problem = LoyaltyProblem.notACard;
        done = null;
        moneyDone = null;
      });
      return;
    }
    _start();
    try {
      final LoyaltyFound found = await _api.loyaltyScan(code);
      _update(() {
        // A guest who shows the QR after the number was typed keeps the card, now with rewards.
        if (card?.id != found.card.id) count = 1;
        card = found.card;
        oneCard = found.oneCard;
        _code = code;
        _forget();
      });
    } on ApiFailure catch (e) {
      _fail(e);
    } finally {
      _update(() => phase = LoyaltyPhase.idle);
    }
  }

  void setCount(int value) => _update(() => count = value.clamp(1, maxStamps));

  /// Gives [count] stamps (or [stamps], one card's quick buttons), or points for a bill of [spend] minor units.
  /// [target]: with one card on, the guest's card of another program, booked through the scanned code.
  Future<void> earn({int? spend, int? stamps, LoyaltyCardInfo? target}) async {
    final LoyaltyCardInfo? c = target ?? card;
    final String? code = _code;
    if (c == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!c.isStamps && (spend == null || spend < 1)) {
      _update(() => problem = LoyaltyProblem.invalidAmount);
      return;
    }
    final int? given = c.isStamps ? (stamps ?? count).clamp(1, maxStamps) : null;
    final String? programId = target?.programId;
    final String key = _keyFor('earn|${c.id}|$given|$spend');
    await _book(
      () => _api.loyaltyEarn(
        code: code,
        count: given,
        spend: c.isStamps ? null : spend,
        programId: programId,
        idempotencyKey: key,
      ),
    );
  }

  /// Redeems [reward] (the card must have been found by its QR). [target]: as for [earn].
  Future<void> redeem(LoyaltyReward reward, {LoyaltyCardInfo? target}) async {
    final LoyaltyCardInfo? c = target ?? card;
    final String? code = _code;
    if (c == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!viaQr) {
      _update(() => problem = LoyaltyProblem.qrRequired);
      return;
    }
    final String key = _keyFor('redeem|${c.id}|${reward.id}');
    await _book(
      () => _api.loyaltyRedeem(code: code, rewardId: reward.id, programId: target?.programId, idempotencyKey: key),
    );
  }

  /// One card: puts [amount] minor units on the card, paid with [payment]. Works with the typed number too (the
  /// guest only gains).
  Future<void> topUp(int? amount, PaymentInput payment) async {
    final String? code = _code;
    if (oneCard?.money == null || code == null || phase != LoyaltyPhase.idle) return;
    final LoyaltyProblem? missing = switch (payment) {
      _ when amount == null || amount < 1 => LoyaltyProblem.invalidAmount,
      PaymentInput(:final PaymentMethod method, :final String? reference)
          when method.needsReference && (reference ?? '').trim().isEmpty =>
        LoyaltyProblem.referenceMissing,
      PaymentInput(:final PaymentMethod method, :final String? reason)
          when method.needsReason && (reason ?? '').trim().length < 3 =>
        LoyaltyProblem.reasonMissing,
      _ => null,
    };
    if (missing != null) {
      _update(() => problem = missing);
      return;
    }
    final String key = _keyFor('topup|$amount|${payment.method.wire}|${payment.reference}|${payment.reason}');
    await _bookMoney(
      OneCardAction.topUp,
      () => _api.oneCardTopUp(code: code, amount: amount!, payment: payment, idempotencyKey: key),
    );
  }

  /// One card: pays [amount] minor units with the money on the card (needs the QR).
  Future<void> pay(int? amount) async {
    final String? code = _code;
    final OneCardMoney? money = oneCard?.money;
    if (money == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!viaQr) {
      _update(() => problem = LoyaltyProblem.moneyQrRequired);
      return;
    }
    if (amount == null || amount < 1) {
      _update(() => problem = LoyaltyProblem.invalidAmount);
      return;
    }
    if (amount > money.balance) {
      _update(() => problem = LoyaltyProblem.notEnoughMoney);
      return;
    }
    final String key = _keyFor('pay|$amount');
    await _bookMoney(OneCardAction.pay, () => _api.oneCardPay(code: code, amount: amount, idempotencyKey: key));
  }

  /// One card: moves the paper voucher whose QR the camera read ([voucherCode]) onto the card (needs the guest's QR).
  Future<void> addVoucher(String voucherCode) async {
    final String? code = _code;
    if (oneCard?.money == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!viaQr) {
      _update(() => problem = LoyaltyProblem.moneyQrRequired);
      return;
    }
    await _bookMoney(
      OneCardAction.addVoucher,
      () => _api.oneCardAddVoucher(code: code, voucherCode: voucherCode.trim()),
    );
  }

  /// Next guest: forgets the card and the code.
  void reset() => _update(() {
    card = null;
    oneCard = null;
    _code = null;
    count = 1;
    problem = null;
    done = null;
    moneyDone = null;
    _forget();
  });

  void _start() => _update(() {
    phase = LoyaltyPhase.busy;
    problem = null;
    done = null;
    moneyDone = null;
  });

  Future<void> _book(Future<LoyaltyBooking> Function() request) async {
    _start();
    try {
      final LoyaltyBooking booking = await request();
      _update(() {
        done = booking;
        // With one card on the scanned card stays the guest's card; the booked program shows in [oneCard].
        if (booking.oneCard == null || card?.id == booking.card.id) card = booking.card;
        oneCard = booking.oneCard;
        count = 1;
        _forget();
      });
    } on ApiFailure catch (e) {
      _fail(e);
    } finally {
      _update(() => phase = LoyaltyPhase.idle);
    }
  }

  Future<void> _bookMoney(OneCardAction action, Future<OneCardBooking> Function() request) async {
    _start();
    try {
      final OneCardBooking booking = await request();
      _update(() {
        oneCard = booking.oneCard ?? oneCard;
        moneyDone = OneCardDone(
          action: action,
          amount: booking.amount,
          balance: oneCard?.money?.balance ?? 0,
          voucherNumber: booking.voucherNumber,
        );
        _forget();
      });
    } on ApiFailure catch (e) {
      _fail(e, money: true);
    } finally {
      _update(() => phase = LoyaltyPhase.idle);
    }
  }

  String _keyFor(String attempt) {
    if (_attempt != attempt || _attemptKey == null) {
      _attempt = attempt;
      _attemptKey = _uuid.v4();
    }
    return _attemptKey!;
  }

  void _forget() {
    _attempt = null;
    _attemptKey = null;
  }

  void _fail(ApiFailure e, {bool money = false}) {
    final LoyaltyProblem kind;
    switch (e) {
      case ApiRejected(:final String code, :final int status):
        if (code == 'MODULE_DISABLED' || code == 'FORBIDDEN') {
          // Switched off meanwhile, or this sign-in may not stamp: the home screen follows with the profile.
          unawaited(_session.refreshUser());
          kind = LoyaltyProblem.off;
        } else if (_session.handleFailure(e, SessionContext.lookup)) {
          return;
        } else {
          kind = switch (code) {
            'LOYALTY_CARD_NOT_RECOGNIZED' => LoyaltyProblem.notRecognized,
            'LOYALTY_CARD_BLOCKED' => LoyaltyProblem.blocked,
            'LOYALTY_PROGRAM_UNAVAILABLE' => LoyaltyProblem.unavailable,
            'LOYALTY_BALANCE_INSUFFICIENT' => LoyaltyProblem.notEnough,
            'LOYALTY_QR_REQUIRED' => money ? LoyaltyProblem.moneyQrRequired : LoyaltyProblem.qrRequired,
            'INSUFFICIENT_BALANCE' => LoyaltyProblem.notEnoughMoney,
            'MEDIUM_NOT_RECOGNIZED' => LoyaltyProblem.voucherNotRecognized,
            'INVALID_VOUCHER_STATE' || 'VOUCHER_EXPIRED' || 'VOUCHER_BLOCKED' => LoyaltyProblem.voucherState,
            'INVALID_AMOUNT' || 'VALIDATION_FAILED' => LoyaltyProblem.invalidAmount,
            'PRESENTMENT_THROTTLED' => LoyaltyProblem.throttled,
            _ => status == 403 ? LoyaltyProblem.off : LoyaltyProblem.failed,
          };
        }
        // A definitive answer: nothing was booked, the next try is a new attempt.
        _forget();
      case ApiTransportFailure() || ApiServerFault():
        // Maybe booked: the retry reuses the key and gets the first answer.
        kind = LoyaltyProblem.noAnswer;
      case ApiUnauthorized() || ApiCancelled():
        _session.handleFailure(e, SessionContext.lookup);
        return;
    }
    _update(() => problem = kind);
  }

  void _update(VoidCallback change) {
    if (_disposed) return;
    change();
    notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

/// The bill typed for points (`12,50`, `12.50`, `12`) in minor units, or null when it is not an amount.
int? parseBill(String text) {
  final String t = text.trim().replaceAll(',', '.');
  final RegExpMatch? m = RegExp(r'^(\d{1,6})(?:\.(\d{1,2}))?$').firstMatch(t);
  if (m == null) return null;
  final int whole = int.parse(m.group(1)!);
  final String fraction = (m.group(2) ?? '').padRight(2, '0');
  final int cents = whole * 100 + int.parse(fraction);
  return cents > 0 ? cents : null;
}
