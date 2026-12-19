import '../../support/app_harness.dart';

/// Loyalty payloads for the controller and S27 tests.
abstract final class LoyaltyPayloads {
  static const String qr = 'GCPL1.AbCdEfGhIjKlMnOpQrStUvWxYz0123456789-_AbCdE';
  static const String number = '12345678';
  static const String rewardId = '5b0e8c1a-2f3d-4e5f-8a9b-0c1d2e3f4a5b';

  /// A waiter whose restaurant has Loyalty on.
  static Map<String, Object?> waiter({bool loyalty = true, bool reload = false}) => <String, Object?>{
    ...Payloads.user(),
    'permissions': <String>['vouchers.redeem', 'loyalty.stamp', if (reload) 'vouchers.reload'],
    'modules': <String>['vouchers', if (loyalty) 'loyalty'],
  };

  static Map<String, Object?> card({
    int balance = 3,
    String type = 'stamps',
    bool affordable = false,
    String status = 'active',
    String id = 'c-1',
    String programId = 'p-1',
    String name = 'Coffee card',
  }) => <String, Object?>{
    'id': id,
    'number': number,
    'status': status,
    'balance': balance,
    'lifetime_earned': balance,
    'rewards_redeemed': 0,
    'visits': 2,
    'program': <String, Object?>{
      'id': programId,
      'type': type,
      'name': name,
      'stamps_required': type == 'stamps' ? 5 : null,
      'points_per_unit': type == 'points' ? 10 : null,
      'color': '#0F172A',
      'status': 'active',
    },
    'customer': <String, Object?>{'id': 'g-1', 'full_name': 'Ana Gast', 'email': null, 'phone': null},
    'available_rewards': <Object?>[
      <String, Object?>{
        'id': rewardId,
        'name': 'Free coffee',
        'description': null,
        'cost': 5,
        'active': true,
        'affordable': affordable,
      },
    ],
  };

  static Map<String, Object?> scanned({
    int balance = 3,
    String type = 'stamps',
    bool affordable = false,
    Map<String, Object?>? oneCard,
  }) => <String, Object?>{'data': card(balance: balance, type: type, affordable: affordable), 'one_card': oneCard};

  /// The second program of a guest with one card on.
  static const String beerProgram = 'p-2';

  /// `one_card` of an answer: coffee and beer stamp cards and [money] cents on the card.
  static Map<String, Object?> oneCard({int money = 2500, int coffee = 3, int beer = 1, bool vouchers = true}) =>
      <String, Object?>{
        'cards': <Object?>[
          card(balance: coffee),
          card(balance: beer, id: 'c-2', programId: beerProgram, name: 'Beer card'),
        ],
        'money': vouchers ? <String, Object?>{'balance': money, 'currency': 'EUR', 'vouchers': <Object?>[]} : null,
      };

  /// A money booking on one card.
  static Map<String, Object?> moneyBooked(Map<String, Object?> data, {required int money}) => <String, Object?>{
    'data': data,
    'one_card': oneCard(money: money),
  };

  static Map<String, Object?> booked({
    required int amount,
    required int balance,
    String? reward,
    String type = 'stamps',
    Map<String, Object?>? oneCard,
    Map<String, Object?>? bookedCard,
  }) => <String, Object?>{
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
    'card': bookedCard ?? card(balance: balance, type: type, affordable: balance >= 5),
    'one_card': oneCard,
  };
}
