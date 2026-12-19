import 'dart:async';

import 'package:flutter_test/flutter_test.dart';
import 'package:giftcard_waiter/core/api/models.dart';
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

    final List<Object?> keys = app.backend
        .to('POST', '/loyalty/earn')
        .map((RecordedRequest r) => r.headers['Idempotency-Key'])
        .toList();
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
      ..on(
        'POST',
        '/loyalty/redeem',
        FakeReply(200, LoyaltyPayloads.booked(amount: -5, balance: 0, reward: 'Free coffee')),
      );
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);

    unawaited(c.redeem(c.card!.rewards.single));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.notEnough);
    unawaited(c.redeem(c.card!.rewards.single));
    await settle(tester);
    final List<RecordedRequest> sent = app.backend.to('POST', '/loyalty/redeem');
    expect(sent.last.body, <String, Object?>{'code': LoyaltyPayloads.qr, 'reward_id': LoyaltyPayloads.rewardId});
    expect(
      sent.first.headers['Idempotency-Key'],
      isNot(sent.last.headers['Idempotency-Key']),
      reason: 'a refusal ends the attempt',
    );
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
    app.backend.only(
      'GET',
      '/auth/me',
      FakeReply(200, <String, Object?>{'data': LoyaltyPayloads.waiter(loyalty: false)}),
    );
    final int before = app.backend.to('GET', '/auth/me').length;
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.off);
    expect(app.backend.to('GET', '/auth/me').length, before + 1);
    expect(app.session.user?.canLoyalty, isFalse);
    await finish(tester, c);
  });

  testWidgets('one card, typed number: every program and the money; stamps another program; top up yes, pay no', (
    WidgetTester tester,
  ) async {
    final LoyaltyController c = await started(tester, user: LoyaltyPayloads.waiter(reload: true));
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned(oneCard: LoyaltyPayloads.oneCard())))
      ..on(
        'POST',
        '/loyalty/earn',
        FakeReply(
          200,
          LoyaltyPayloads.booked(
            amount: 2,
            balance: 3,
            bookedCard: LoyaltyPayloads.card(
              balance: 3,
              id: 'c-2',
              programId: LoyaltyPayloads.beerProgram,
              name: 'Beer card',
            ),
            oneCard: LoyaltyPayloads.oneCard(beer: 3),
          ),
        ),
      )
      ..on(
        'POST',
        '/loyalty/one-card/top-up',
        FakeReply(201, LoyaltyPayloads.moneyBooked(<String, Object?>{'amount': 1000, 'replayed': false}, money: 3500)),
      );

    unawaited(c.find(LoyaltyPayloads.number));
    await settle(tester);
    expect(c.oneCard?.cards, hasLength(2));
    expect(c.oneCard?.money?.balance, 2500);
    expect(c.oneCard?.guestName, 'Ana Gast');

    final LoyaltyCardInfo beer = c.oneCard!.cards.last;
    unawaited(c.earn(stamps: 2, target: beer));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/earn').single.body, <String, Object?>{
      'code': LoyaltyPayloads.number,
      'count': 2,
      'program_id': LoyaltyPayloads.beerProgram,
    });
    expect(c.card?.id, 'c-1', reason: 'the scanned card stays the guest card');
    expect(c.oneCard?.cards.last.balance, 3);
    expect(c.done?.card.programName, 'Beer card');

    // Paying and paper vouchers need the QR: checked on the phone, nothing sent.
    unawaited(c.pay(500));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.moneyQrRequired);
    unawaited(c.addVoucher(Payloads.qr));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.moneyQrRequired);
    expect(app.backend.to('POST', '/loyalty/one-card/pay'), isEmpty);
    expect(app.backend.to('POST', '/loyalty/one-card/add-voucher'), isEmpty);

    // A card terminal top-up needs the receipt number.
    unawaited(c.topUp(1000, const PaymentInput(method: PaymentMethod.cardTerminal, reference: ' ')));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.referenceMissing);
    unawaited(c.topUp(1000, const PaymentInput(method: PaymentMethod.cash)));
    await settle(tester);
    final RecordedRequest topUp = app.backend.to('POST', '/loyalty/one-card/top-up').single;
    expect(topUp.body, <String, Object?>{
      'code': LoyaltyPayloads.number,
      'amount': 1000,
      'payment': <String, Object?>{'method': 'cash'},
    });
    expect(topUp.headers['Idempotency-Key'], isNotNull);
    expect(c.moneyDone?.action, OneCardAction.topUp);
    expect(c.moneyDone?.amount, 1000);
    expect(c.moneyDone?.balance, 3500);
    expect(c.oneCard?.money?.balance, 3500);
    await finish(tester, c);
  });

  testWidgets('one card, QR: pay keeps its key on no answer; too much and unknown vouchers say why', (
    WidgetTester tester,
  ) async {
    final LoyaltyController c = await started(tester);
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned(oneCard: LoyaltyPayloads.oneCard())))
      ..on('POST', '/loyalty/one-card/pay', FakeReply.transport())
      ..on(
        'POST',
        '/loyalty/one-card/pay',
        FakeReply(201, LoyaltyPayloads.moneyBooked(<String, Object?>{'paid': 1250, 'bookings': 1}, money: 1250)),
      )
      ..on('POST', '/loyalty/one-card/pay', FakeReply(422, Payloads.error('INSUFFICIENT_BALANCE')))
      ..on('POST', '/loyalty/one-card/add-voucher', FakeReply(422, Payloads.error('MEDIUM_NOT_RECOGNIZED')))
      ..on(
        'POST',
        '/loyalty/one-card/add-voucher',
        FakeReply(
          201,
          LoyaltyPayloads.moneyBooked(<String, Object?>{'voucher_number': 'GC-1234', 'balance': 2000}, money: 3250),
        ),
      );
    unawaited(c.find(LoyaltyPayloads.qr));
    await settle(tester);

    unawaited(c.pay(9999));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.notEnoughMoney, reason: 'more than the card holds: checked on the phone');
    expect(app.backend.to('POST', '/loyalty/one-card/pay'), isEmpty);

    unawaited(c.pay(1250));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.noAnswer);
    unawaited(c.pay(1250));
    await settle(tester);
    expect(c.moneyDone?.action, OneCardAction.pay);
    expect(c.moneyDone?.amount, 1250);
    expect(c.oneCard?.money?.balance, 1250);
    List<RecordedRequest> sent = app.backend.to('POST', '/loyalty/one-card/pay');
    expect(sent.first.body, <String, Object?>{'code': LoyaltyPayloads.qr, 'amount': 1250});
    expect(
      sent[0].headers['Idempotency-Key'],
      sent[1].headers['Idempotency-Key'],
      reason: 'the same payment, asked again',
    );

    // The server refuses (someone paid meanwhile): says why; the next try is a new attempt.
    unawaited(c.pay(1000));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.notEnoughMoney);
    sent = app.backend.to('POST', '/loyalty/one-card/pay');
    expect(sent.last.headers['Idempotency-Key'], isNot(sent[1].headers['Idempotency-Key']));

    unawaited(c.addVoucher(' ${Payloads.qr} '));
    await settle(tester);
    expect(c.problem, LoyaltyProblem.voucherNotRecognized);
    unawaited(c.addVoucher(Payloads.qr));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/one-card/add-voucher').last.body, <String, Object?>{
      'code': LoyaltyPayloads.qr,
      'voucher_code': Payloads.qr,
    });
    expect(c.moneyDone?.action, OneCardAction.addVoucher);
    expect(c.moneyDone?.voucherNumber, 'GC-1234');
    expect(c.moneyDone?.amount, 2000);
    expect(c.moneyDone?.balance, 3250);

    c.reset();
    expect(c.oneCard, isNull);
    expect(c.moneyDone, isNull);
    await finish(tester, c);
  });
}
