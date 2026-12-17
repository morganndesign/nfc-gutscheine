import '../../support/app_harness.dart';

/// Loyalty payloads for the controller and S27 tests.
abstract final class LoyaltyPayloads {
  static const String qr = 'GCPL1.AbCdEfGhIjKlMnOpQrStUvWxYz0123456789-_AbCdE';
  static const String number = '12345678';
  static const String rewardId = '5b0e8c1a-2f3d-4e5f-8a9b-0c1d2e3f4a5b';

  /// A waiter whose restaurant has Loyalty on.
  static Map<String, Object?> waiter({bool loyalty = true}) => <String, Object?>{
    ...Payloads.user(),
    'permissions': <String>['vouchers.redeem', 'loyalty.stamp'],
    'modules': <String>['vouchers', if (loyalty) 'loyalty'],
  };

  static Map<String, Object?> card({
    int balance = 3,
    String type = 'stamps',
    bool affordable = false,
    String status = 'active',
  }) => <String, Object?>{
    'id': 'c-1',
    'number': number,
    'status': status,
    'balance': balance,
    'lifetime_earned': balance,
    'rewards_redeemed': 0,
    'visits': 2,
    'program': <String, Object?>{
      'id': 'p-1',
      'type': type,
      'name': 'Coffee card',
      'stamps_required': type == 'stamps' ? 5 : null,
      'points_per_unit': type == 'points' ? 10 : null,
      'color': '#0F172A',
      'status': 'active',
    },
    'customer': <String, Object?>{'id': 'g-1', 'full_name': 'Ana Gast', 'email': null, 'phone': null},
    'available_rewards': <Object?>[
      <String, Object?>{'id': rewardId, 'name': 'Free coffee', 'description': null, 'cost': 5, 'active': true, 'affordable': affordable},
    ],
  };

  static Map<String, Object?> scanned({int balance = 3, String type = 'stamps', bool affordable = false}) =>
      <String, Object?>{'data': card(balance: balance, type: type, affordable: affordable)};

  static Map<String, Object?> booked({required int amount, required int balance, String? reward, String type = 'stamps'}) =>
      <String, Object?>{
        'data': <String, Object?>{
          'id': 'e-1',
          'type': reward == null ? 'earn' : 'redeem',
          'amount': amount,
          'balance_before': balance - amount,
          'balance_after': balance,
          'reward_id': reward == null ? null : rewardId,
          'reward_name': reward,
          'spend': null,
          'note': null,
          'created_at': '2026-12-17T10:00:00+00:00',
        },
        'card': card(balance: balance, type: type, affordable: balance >= 5),
      };
}
