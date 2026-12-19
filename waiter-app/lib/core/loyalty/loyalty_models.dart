import 'package:flutter/foundation.dart';

/// The QR text of a guest's loyalty card: `GCPL1.` + 32 random bytes in base64url (never a voucher's `GCPV1.`).
final RegExp loyaltyQrPattern = RegExp(r'^GCPL1\.[A-Za-z0-9_-]{43}$');

/// The printed card number: 8 digits, spaces allowed (typed when the camera cannot read the QR).
final RegExp loyaltyNumberPattern = RegExp(r'^\d{8}$');

/// The card number without spaces, or null when [text] is not one.
String? loyaltyCardNumber(String text) {
  final String digits = text.replaceAll(RegExp(r'\s+'), '');
  return loyaltyNumberPattern.hasMatch(digits) ? digits : null;
}

/// `stamps` (a stamp card) or `points` (points for the bill).
enum LoyaltyProgramType { stamps, points }

/// What the till sees of a guest's member card (`LoyaltyCardResource`).
@immutable
class LoyaltyCardInfo {
  const LoyaltyCardInfo({
    required this.id,
    this.programId,
    required this.number,
    required this.blocked,
    required this.balance,
    required this.visits,
    required this.programName,
    required this.programType,
    required this.programActive,
    required this.stampsRequired,
    required this.pointsPerUnit,
    required this.guestName,
    required this.rewards,
  });

  factory LoyaltyCardInfo.fromJson(Map<String, Object?> json) {
    final Map<String, Object?> program = _map(json['program'], 'program');
    final Object? customer = json['customer'];
    final Object? rewards = json['available_rewards'];
    return LoyaltyCardInfo(
      id: _string(json, 'id'),
      programId: program['id'] as String?,
      number: _string(json, 'number'),
      blocked: json['status'] == 'blocked',
      balance: _int(json, 'balance'),
      visits: _intOrNull(json, 'visits') ?? 0,
      programName: _string(program, 'name'),
      programType: program['type'] == 'points' ? LoyaltyProgramType.points : LoyaltyProgramType.stamps,
      programActive: (program['status'] ?? 'active') == 'active',
      stampsRequired: _intOrNull(program, 'stamps_required'),
      pointsPerUnit: _intOrNull(program, 'points_per_unit'),
      guestName: customer is Map ? customer['full_name'] as String? : null,
      rewards: rewards is List
          ? rewards
                .whereType<Map<Object?, Object?>>()
                .map((Map<Object?, Object?> r) => LoyaltyReward.fromJson(r.cast<String, Object?>()))
                .toList()
          : const <LoyaltyReward>[],
    );
  }

  final String id;

  /// The program the card belongs to (one card for everything books a program through it).
  final String? programId;

  /// 8 digits, printed on the guest's card.
  final String number;
  final bool blocked;

  /// Stamps or points on the card now.
  final int balance;
  final int visits;
  final String programName;
  final LoyaltyProgramType programType;

  /// False once the restaurant archived the program: no more stamps or rewards.
  final bool programActive;

  /// Stamp cards: stamps for a full card.
  final int? stampsRequired;

  /// Points programs: points per 1 unit of money (per € 1).
  final int? pointsPerUnit;

  /// The guest's name, when they gave one.
  final String? guestName;

  /// The program's active rewards, cheapest first.
  final List<LoyaltyReward> rewards;

  bool get isStamps => programType == LoyaltyProgramType.stamps;

  /// The card number as printed: `1234 5678`.
  String get displayNumber => number.length == 8 ? '${number.substring(0, 4)} ${number.substring(4)}' : number;
}

@immutable
class LoyaltyReward {
  const LoyaltyReward({required this.id, required this.name, required this.cost, required this.affordable});

  factory LoyaltyReward.fromJson(Map<String, Object?> json) => LoyaltyReward(
    id: _string(json, 'id'),
    name: _string(json, 'name'),
    cost: _int(json, 'cost'),
    affordable: json['affordable'] == true,
  );

  final String id;
  final String name;

  /// Stamps or points it takes.
  final int cost;

  /// Whether the card has enough now.
  final bool affordable;
}

/// The answer of `POST /loyalty/earn` and `POST /loyalty/redeem`: what was booked and the card afterwards.
@immutable
class LoyaltyBooking {
  const LoyaltyBooking({required this.amount, required this.rewardName, required this.card, this.oneCard});

  factory LoyaltyBooking.fromJson(Map<String, Object?> json) {
    final Map<String, Object?> data = _map(json['data'], 'data');
    return LoyaltyBooking(
      amount: _int(data, 'amount'),
      rewardName: data['reward_name'] as String?,
      card: LoyaltyCardInfo.fromJson(_map(json['card'], 'card')),
      oneCard: OneCardView.fromAnswer(json),
    );
  }

  /// Stamps or points added (positive) or taken by a reward (negative).
  final int amount;
  final String? rewardName;

  /// The card that was booked (with one card on, maybe another program than the scanned one).
  final LoyaltyCardInfo card;

  /// One card for everything: the guest's programs and money afterwards; null when the restaurant has it off.
  final OneCardView? oneCard;
}

/// The answer of `POST /loyalty/scan`: the scanned card, and with one card on, everything else on it.
@immutable
class LoyaltyFound {
  const LoyaltyFound({required this.card, this.oneCard});

  factory LoyaltyFound.fromJson(Map<String, Object?> json) =>
      LoyaltyFound(card: LoyaltyCardInfo.fromJson(_map(json['data'], 'data')), oneCard: OneCardView.fromAnswer(json));

  final LoyaltyCardInfo card;
  final OneCardView? oneCard;
}

/// One card for everything (decision 2026-12-18, the restaurant's switch): every program of the guest on one card,
/// and the money on it (`one_card` of every loyalty answer for staff).
@immutable
class OneCardView {
  const OneCardView({required this.cards, required this.money});

  /// `one_card` of [json], or null when the restaurant has one card off.
  static OneCardView? fromAnswer(Map<String, Object?> json) {
    final Object? value = json['one_card'];
    if (value is! Map) return null;
    final Map<String, Object?> v = value.cast<String, Object?>();
    final Object? cards = v['cards'];
    final Object? money = v['money'];
    return OneCardView(
      cards: cards is List
          ? cards
                .whereType<Map<Object?, Object?>>()
                .map((Map<Object?, Object?> c) => LoyaltyCardInfo.fromJson(c.cast<String, Object?>()))
                .toList()
          : const <LoyaltyCardInfo>[],
      money: money is Map ? OneCardMoney.fromJson(money.cast<String, Object?>()) : null,
    );
  }

  /// The guest's open programs, one card each.
  final List<LoyaltyCardInfo> cards;

  /// Null when the restaurant has vouchers off (stamps only).
  final OneCardMoney? money;

  /// The guest's name, from any of the cards.
  String? get guestName {
    for (final LoyaltyCardInfo c in cards) {
      if (c.guestName != null && c.guestName!.trim().isNotEmpty) return c.guestName;
    }
    return null;
  }
}

/// The money on a guest's card: the vouchers it carries, added up.
@immutable
class OneCardMoney {
  const OneCardMoney({required this.balance, required this.currency});

  factory OneCardMoney.fromJson(Map<String, Object?> json) =>
      OneCardMoney(balance: _int(json, 'balance'), currency: (json['currency'] as String?) ?? 'EUR');

  /// Minor units (cents).
  final int balance;
  final String currency;
}

/// What a money booking on one card did (`POST /loyalty/one-card/top-up|pay|add-voucher`), and the card afterwards.
@immutable
class OneCardBooking {
  const OneCardBooking({required this.data, required this.oneCard});

  factory OneCardBooking.fromJson(Map<String, Object?> json) =>
      OneCardBooking(data: _map(json['data'], 'data'), oneCard: OneCardView.fromAnswer(json));

  /// `amount` (top-up), `paid` (pay) or `voucher_number` and `balance` (paper voucher).
  final Map<String, Object?> data;
  final OneCardView? oneCard;

  int get amount => _intOrNull(data, 'amount') ?? _intOrNull(data, 'paid') ?? _intOrNull(data, 'balance') ?? 0;
  String? get voucherNumber => data['voucher_number']?.toString();
}

Map<String, Object?> _map(Object? value, String key) {
  if (value is Map) return value.cast<String, Object?>();
  throw FormatException('Expected an object for "$key".');
}

String _string(Map<String, Object?> json, String key) {
  final Object? value = json[key];
  if (value is String) return value;
  throw FormatException('Expected a string for "$key".');
}

int _int(Map<String, Object?> json, String key) =>
    _intOrNull(json, key) ?? (throw FormatException('Expected a number for "$key".'));

int? _intOrNull(Map<String, Object?> json, String key) {
  final Object? value = json[key];
  return value is num ? value.toInt() : null;
}
