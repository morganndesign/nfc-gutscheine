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
          ? rewards.whereType<Map<Object?, Object?>>().map((Map<Object?, Object?> r) => LoyaltyReward.fromJson(r.cast<String, Object?>())).toList()
          : const <LoyaltyReward>[],
    );
  }

  /// `data` of `POST /loyalty/scan`.
  static LoyaltyCardInfo fromScan(Map<String, Object?> json) => LoyaltyCardInfo.fromJson(_map(json['data'], 'data'));

  final String id;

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
  const LoyaltyBooking({required this.amount, required this.rewardName, required this.card});

  factory LoyaltyBooking.fromJson(Map<String, Object?> json) {
    final Map<String, Object?> data = _map(json['data'], 'data');
    return LoyaltyBooking(
      amount: _int(data, 'amount'),
      rewardName: data['reward_name'] as String?,
      card: LoyaltyCardInfo.fromJson(_map(json['card'], 'card')),
    );
  }

  /// Stamps or points added (positive) or taken by a reward (negative).
  final int amount;
  final String? rewardName;
  final LoyaltyCardInfo card;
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

int _int(Map<String, Object?> json, String key) => _intOrNull(json, key) ?? (throw FormatException('Expected a number for "$key".'));

int? _intOrNull(Map<String, Object?> json, String key) {
  final Object? value = json[key];
  return value is num ? value.toInt() : null;
}
