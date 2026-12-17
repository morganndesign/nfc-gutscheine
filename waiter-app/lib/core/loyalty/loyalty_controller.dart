import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:uuid/uuid.dart';

import '../api/api_failure.dart';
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

  failed,
}

enum LoyaltyPhase { idle, busy }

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

  /// The code the card was found with (QR text or card number): sent again with every booking.
  String? _code;

  /// Whether [card] was found by its QR (rewards possible) or by the typed number (stamps and points only).
  bool get viaQr => _code != null && loyaltyQrPattern.hasMatch(_code!);

  /// Stamps to give at once (stamp cards).
  int count = 1;

  LoyaltyProblem? problem;

  /// The last booking (the screen confirms it).
  LoyaltyBooking? done;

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
      });
      return;
    }
    _update(() {
      phase = LoyaltyPhase.busy;
      problem = null;
      done = null;
    });
    try {
      final LoyaltyCardInfo found = await _api.loyaltyScan(code);
      _update(() {
        // A guest who shows the QR after the number was typed keeps the card, now with rewards.
        if (card?.id != found.id) count = 1;
        card = found;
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

  /// Gives [count] stamps, or points for a bill of [spend] minor units.
  Future<void> earn({int? spend}) async {
    final LoyaltyCardInfo? c = card;
    final String? code = _code;
    if (c == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!c.isStamps && (spend == null || spend < 1)) {
      _update(() => problem = LoyaltyProblem.invalidAmount);
      return;
    }
    final int? stamps = c.isStamps ? count : null;
    final String key = _keyFor('earn|${c.id}|$stamps|$spend');
    await _book(() => _api.loyaltyEarn(code: code, count: stamps, spend: c.isStamps ? null : spend, idempotencyKey: key));
  }

  /// Redeems [reward] (the card must have been found by its QR).
  Future<void> redeem(LoyaltyReward reward) async {
    final LoyaltyCardInfo? c = card;
    final String? code = _code;
    if (c == null || code == null || phase != LoyaltyPhase.idle) return;
    if (!viaQr) {
      _update(() => problem = LoyaltyProblem.qrRequired);
      return;
    }
    final String key = _keyFor('redeem|${c.id}|${reward.id}');
    await _book(() => _api.loyaltyRedeem(code: code, rewardId: reward.id, idempotencyKey: key));
  }

  /// Next guest: forgets the card and the code.
  void reset() => _update(() {
    card = null;
    _code = null;
    count = 1;
    problem = null;
    done = null;
    _forget();
  });

  Future<void> _book(Future<LoyaltyBooking> Function() request) async {
    _update(() {
      phase = LoyaltyPhase.busy;
      problem = null;
      done = null;
    });
    try {
      final LoyaltyBooking booking = await request();
      _update(() {
        done = booking;
        card = booking.card;
        count = 1;
        _forget();
      });
    } on ApiFailure catch (e) {
      _fail(e);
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

  void _fail(ApiFailure e) {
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
            'LOYALTY_QR_REQUIRED' => LoyaltyProblem.qrRequired,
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
