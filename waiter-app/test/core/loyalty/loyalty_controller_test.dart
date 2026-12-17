import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:giftcard_waiter/core/loyalty/loyalty_controller.dart';
import 'package:giftcard_waiter/core/loyalty/loyalty_models.dart';

import '../../support/app_harness.dart';
import 'loyalty_fixtures.dart';

/// Loyalty at the till (decision 2026-12-17): a guest's member card by QR or typed number, stamps or points, rewards
/// with the QR only. A write without an answer is retried with the same key, so nothing is booked twice.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late TestApp app;

  Future<void> settle(WidgetTester tester) async {
    for (int i = 0; i < 6; i++) {
      await tester.pump(const Duration(milliseconds: 1));
    }
  }

  Future<LoyaltyController> started(WidgetTester tester, {Map<String, Object?>? user}) async {
    app = await TestApp.create(user: user ?? LoyaltyPayloads.waiter());
    unawaited(app.session.start());
    await settle(tester);
    return LoyaltyController(api: app.services.api, session: app.session);
  }

  Future<void> finish(WidgetTester tester, LoyaltyController c) async {
    c.dispose();
    app.dispose();
    await tester.pump(const Duration(minutes: 2));
  }

  test('the profile carries the modules; Loyalty needs the module and the permission', () {
    expect(LoyaltyPayloads.waiter().containsKey('modules'), isTrue);
    expect(loyaltyCardNumber('1234 5678'), '12345678');
    expect(loyaltyCardNumber('1234567'), isNull);
    expect(loyaltyQrPattern.hasMatch(LoyaltyPayloads.qr), isTrue);
    expect(loyaltyQrPattern.hasMatch(Payloads.qr), isFalse, reason: 'a voucher QR is never a loyalty card');
  });

  test('the bill for points: comma or point, at most two decimals', () {
    expect(parseBill('12,50'), 1250);
    expect(parseBill('12.5'), 1250);
    expect(parseBill('7'), 700);
    expect(parseBill('0'), isNull);
    expect(parseBill('1,234'), isNull);
    expect(parseBill('abc'), isNull);
  });

  testWidgets('typed number: the card, two stamps with a key; rewards ask for the QR', (WidgetTester tester) async {
    final LoyaltyController c = await started(tester);
    expect(app.session.user?.canLoyalty, isTrue);
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned()))
      ..on('POST', '/loyalty/earn', FakeReply(200, LoyaltyPayloads.booked(amount: 2, balance: 5)));

    unawaited(c.find('1234 5678'));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/scan').single.body, <String, Object?>{'code': LoyaltyPayloads.number});
    expect(c.card?.balance, 3);
    expect(c.card?.guestName, 'Ana Gast');
    expect(c.viaQr, isFalse);

    c
      ..setCount(2)
      ..setCount(99);
    expect(c.count, LoyaltyController.maxStamps);
    c.setCount(2);
    unawaited(c.earn());
    await settle(tester);
    final RecordedRequest earn = app.backend.to('POST', '/loyalty/earn').single;
    expect(earn.body, <String, Object?>{'code': LoyaltyPayloads.number, 'count': 2});
    expect(earn.headers['Idempotency-Key'], isNotNull);
    expect(c.done?.amount, 2);
    expect(c.card?.balance, 5);
    expect(c.count, 1);

    unawaited(c.redeem(c.card!.rewards.single));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.qrRequired);
    expect(app.backend.to('POST', '/loyalty/redeem'), isEmpty, reason: 'checked on the phone first');
    await finish(tester, c);
  });

  testWidgets('no answer: the retry reuses the key; another count is a new attempt', (WidgetTester tester) async {
    final LoyaltyController c = await started(tester);
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned()))
      ..on('POST', '/loyalty/earn', FakeReply.transport())
      ..on('POST', '/loyalty/earn', FakeReply.transport())
      ..on('POST', '/loyalty/earn', FakeReply(200, LoyaltyPayloads.booked(amount: 2, balance: 5)));
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);
    expect(c.viaQr, isTrue);

    unawaited(c.earn());
    await settle(tester);
    expect(c.problem, LoyaltyProblem.noAnswer);
    unawaited(c.earn());
    await settle(tester);
    c.setCount(2);
    unawaited(c.earn());
    await settle(tester);

    final List<Object?> keys = app.backend.to('POST', '/loyalty/earn').map((RecordedRequest r) => r.headers['Idempotency-Key']).toList();
    expect(keys, hasLength(3));
    expect(keys[0], keys[1], reason: 'the same stamp, asked again');
    expect(keys[2], isNot(keys[1]), reason: 'two stamps is another booking');
    expect(c.problem, isNull);
    expect(c.done?.amount, 2);
    await finish(tester, c);
  });

  testWidgets('a reward with the QR; refusals say why', (WidgetTester tester) async {
    final LoyaltyController c = await started(tester);
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned(balance: 5, affordable: true)))
      ..on('POST', '/loyalty/redeem', FakeReply(422, Payloads.error('LOYALTY_BALANCE_INSUFFICIENT')))
      ..on('POST', '/loyalty/redeem', FakeReply(200, LoyaltyPayloads.booked(amount: -5, balance: 0, reward: 'Free coffee')));
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);

    unawaited(c.redeem(c.card!.rewards.single));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.notEnough);
    unawaited(c.redeem(c.card!.rewards.single));
    await settle(tester);
    final List<RecordedRequest> sent = app.backend.to('POST', '/loyalty/redeem');
    expect(sent.last.body, <String, Object?>{'code': LoyaltyPayloads.qr, 'reward_id': LoyaltyPayloads.rewardId});
    expect(sent.first.headers['Idempotency-Key'], isNot(sent.last.headers['Idempotency-Key']), reason: 'a refusal ends the attempt');
    expect(c.done?.rewardName, 'Free coffee');
    expect(c.card?.balance, 0);

    unawaited(c.find('not a card'));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.notACard);
    expect(app.backend.to('POST', '/loyalty/scan'), hasLength(1));
    await finish(tester, c);
  });

  testWidgets('switched off meanwhile: says so and reloads the profile', (WidgetTester tester) async {
    final LoyaltyController c = await started(tester);
    app.backend.on('POST', '/loyalty/scan', FakeReply(403, Payloads.error('MODULE_DISABLED')));
    app.backend.only('GET', '/auth/me', FakeReply(200, <String, Object?>{'data': LoyaltyPayloads.waiter(loyalty: false)}));
    final int before = app.backend.to('GET', '/auth/me').length;
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.off);
    expect(app.backend.to('GET', '/auth/me').length, before + 1);
    expect(app.session.user?.canLoyalty, isFalse);
    await finish(tester, c);
  });
}
