import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:giftcard_waiter/components/components.dart';
import 'package:giftcard_waiter/l10n/app_localizations.dart';
import 'package:giftcard_waiter/screens/loyalty/s27_loyalty.dart';

import '../../core/loyalty/loyalty_fixtures.dart';
import '../../support/app_harness.dart';
import '../../support/screen_harness.dart' show finishApp, pumpWaiterApp;
import '../scan/scan_harness.dart';

final AppLocalizations en = lookupAppLocalizations(const Locale('en'));
final AppLocalizations bs = lookupAppLocalizations(const Locale('bs'));

/// S27 · Loyalty card (decision 2026-12-17), on a scripted camera: the home screen offers it only while the module is
/// on; the guest's QR, stamps, a reward after confirming.
void main() {
  Future<void> settle(WidgetTester tester) async {
    for (int i = 0; i < 8; i++) {
      await tester.pump(const Duration(milliseconds: 50));
    }
  }

  Finder secondary(String label) => find.ancestor(of: text(label), matching: find.byType(SecondaryButton));

  testWidgets('the home screen offers loyalty cards only while the module is on', (WidgetTester tester) async {
    final TestApp on = await TestApp.create(user: LoyaltyPayloads.waiter());
    await pumpWaiterApp(tester, on);
    expect(secondary(en.readyLoyalty), findsOneWidget);
    await finishApp(tester, on);

    final TestApp off = await TestApp.create(user: LoyaltyPayloads.waiter(loyalty: false));
    await pumpWaiterApp(tester, off);
    expect(text(en.readyLoyalty), findsNothing);
    await finishApp(tester, off);

    // An older profile without modules (cached before this version) shows nothing until the server says so.
    final TestApp old = await TestApp.create();
    await pumpWaiterApp(tester, old);
    expect(text(en.readyLoyalty), findsNothing);
    await finishApp(tester, old);
  });

  testWidgets('scan the guest QR, give two stamps, redeem the reward after confirming', (WidgetTester tester) async {
    final TestApp app = await TestApp.create(user: LoyaltyPayloads.waiter());
    unawaited(app.session.start());
    await settle(tester);
    app.backend
      ..on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned()))
      ..on('POST', '/loyalty/earn', FakeReply(200, LoyaltyPayloads.booked(amount: 2, balance: 5)))
      ..on(
        'POST',
        '/loyalty/redeem',
        FakeReply(200, LoyaltyPayloads.booked(amount: -5, balance: 0, reward: 'Free coffee')),
      );
    final FakeQrCamera camera = FakeQrCamera();
    await pumpHosted(tester, app, LoyaltyScreen(cameraFactory: ({required bool torch}) => camera));

    expect(text(en.readyLoyalty), findsOneWidget);
    await tester.tap(text(en.loyaltyScanAction));
    await settle(tester);
    expect(text(en.loyaltyScanTitle), findsOneWidget);
    camera.detect(LoyaltyPayloads.qr);
    await settle(tester);
    await tester.pump(const Duration(seconds: 1));

    expect(text('Coffee card'), findsOneWidget);
    expect(text(en.loyaltyStampsProgress(3, '5')), findsOneWidget);
    expect(text(en.loyaltyErrorQrRequired), findsNothing, reason: 'found by its QR: rewards are possible');

    await tester.tap(find.bySemanticsLabel(en.loyaltyStampsMore));
    await settle(tester);
    await tester.tap(text(en.loyaltyStampsGive(2)));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/earn').single.body, <String, Object?>{
      'code': LoyaltyPayloads.qr,
      'count': 2,
    });
    expect(text(en.loyaltyDoneEarned(en.loyaltyStampsCount(2), en.loyaltyStampsCount(5))), findsOneWidget);

    await tester.tap(text(en.loyaltyRedeem));
    await settle(tester);
    expect(text(en.loyaltyRedeemConfirmTitle('Free coffee')), findsOneWidget);
    await tester.tap(find.descendant(of: find.byType(WaiterDialog), matching: text(en.loyaltyRedeem)));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/redeem').single.body, <String, Object?>{
      'code': LoyaltyPayloads.qr,
      'reward_id': LoyaltyPayloads.rewardId,
    });
    expect(text(en.loyaltyDoneRedeemed('Free coffee', en.loyaltyStampsCount(0))), findsOneWidget);

    await tester.tap(text(en.loyaltyNext));
    await settle(tester);
    expect(text(en.loyaltyScanAction), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    app.dispose();
    await tester.pump(const Duration(minutes: 2));
  });

  testWidgets('typed number in Bosnian: stamps yes, the reward asks for the QR', (WidgetTester tester) async {
    final TestApp app = await TestApp.create(user: LoyaltyPayloads.waiter());
    unawaited(app.session.start());
    await settle(tester);
    app.backend.on('POST', '/loyalty/scan', FakeReply(200, LoyaltyPayloads.scanned(balance: 5, affordable: true)));
    await pumpHosted(
      tester,
      app,
      LoyaltyScreen(cameraFactory: ({required bool torch}) => FakeQrCamera()),
      locale: const Locale('bs'),
    );

    await tester.enterText(find.byType(EditableText), '12345678');
    await tester.tap(text(bs.loyaltyFind));
    await settle(tester);
    expect(text(bs.loyaltyStampsProgress(5, '5')), findsOneWidget);
    expect(text(bs.loyaltyStampsGive(1)), findsOneWidget);
    expect(text(bs.loyaltyErrorQrRequired), findsOneWidget);
    await tester.tap(text(bs.loyaltyRedeem));
    await settle(tester);
    expect(find.byType(WaiterDialog), findsNothing, reason: 'the reward button stays off without the QR');
    expect(app.backend.to('POST', '/loyalty/redeem'), isEmpty);

    await tester.pumpWidget(const SizedBox.shrink());
    app.dispose();
    await tester.pump(const Duration(minutes: 2));
  });

  testWidgets('one card: the money and every program after one scan; stamp the second program, pay after confirming', (
    WidgetTester tester,
  ) async {
    final TestApp app = await TestApp.create(user: LoyaltyPayloads.waiter(reload: true));
    unawaited(app.session.start());
    await settle(tester);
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
        '/loyalty/one-card/pay',
        FakeReply(201, LoyaltyPayloads.moneyBooked(<String, Object?>{'paid': 1250, 'bookings': 1}, money: 1250)),
      );
    final FakeQrCamera camera = FakeQrCamera();
    await pumpHosted(tester, app, LoyaltyScreen(cameraFactory: ({required bool torch}) => camera));

    await tester.tap(text(en.loyaltyScanAction));
    await settle(tester);
    camera.detect(LoyaltyPayloads.qr);
    await settle(tester);
    await tester.pump(const Duration(seconds: 1));

    expect(text('Ana Gast'), findsOneWidget);
    expect(text(en.onecardMoney), findsOneWidget);
    expect(text(en.onecardErrorQrRequired), findsNothing, reason: 'found by its QR: paying is possible');
    expect(text(en.onecardTopUp), findsWidgets, reason: 'this sign-in may top up');

    // Stamps on the second program, through the same QR.
    final Finder beerPlusTwo = find.byWidgetPredicate(
      (Widget w) => w is SecondaryButton && w.semanticLabel == 'Beer card: ${en.loyaltyStampsGive(2)}',
    );
    await tester.scrollUntilVisible(beerPlusTwo, 200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(beerPlusTwo);
    await settle(tester);
    await tester.tap(beerPlusTwo);
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/earn').single.body, <String, Object?>{
      'code': LoyaltyPayloads.qr,
      'count': 2,
      'program_id': LoyaltyPayloads.beerProgram,
    });
    expect(
      text(
        en.onecardDoneProgram('Beer card', en.loyaltyDoneEarned(en.loyaltyStampsCount(2), en.loyaltyStampsCount(3))),
      ),
      findsOneWidget,
    );

    // Pay 12,50 with the card, after confirming.
    final Finder payField = find.descendant(
      of: find.byWidgetPredicate((Widget w) => w is WaiterTextField && w.label == en.onecardAmountLabel).first,
      matching: find.byType(EditableText),
    );
    await tester.scrollUntilVisible(text(en.onecardMoney), -200, scrollable: find.byType(Scrollable).first);
    await tester.ensureVisible(payField);
    await settle(tester);
    await tester.enterText(payField, '12,50');
    await settle(tester);
    await tester.ensureVisible(find.byType(PrimaryButton));
    await settle(tester);
    await tester.tap(find.byType(PrimaryButton));
    await settle(tester);
    expect(find.byType(WaiterDialog), findsOneWidget);
    expect(app.backend.to('POST', '/loyalty/one-card/pay'), isEmpty, reason: 'nothing before confirming');
    await tester.tap(find.descendant(of: find.byType(WaiterDialog), matching: find.byType(PrimaryButton)));
    await settle(tester);
    expect(app.backend.to('POST', '/loyalty/one-card/pay').single.body, <String, Object?>{
      'code': LoyaltyPayloads.qr,
      'amount': 1250,
    });
    expect(find.byType(StatusBanner), findsOneWidget);

    await tester.pumpWidget(const SizedBox.shrink());
    app.dispose();
    await tester.pump(const Duration(minutes: 2));
  });

  testWidgets('one card, typed number in Bosnian: paying asks for the QR, a waiter without top-up sees no top-up', (
    WidgetTester tester,
  ) async {
    final TestApp app = await TestApp.create(user: LoyaltyPayloads.waiter());
    unawaited(app.session.start());
    await settle(tester);
    app.backend.on(
      'POST',
      '/loyalty/scan',
      FakeReply(200, LoyaltyPayloads.scanned(oneCard: LoyaltyPayloads.oneCard())),
    );
    await pumpHosted(
      tester,
      app,
      LoyaltyScreen(cameraFactory: ({required bool torch}) => FakeQrCamera()),
      locale: const Locale('bs'),
    );

    await tester.enterText(find.byType(EditableText), '12345678');
    await tester.tap(text(bs.loyaltyFind));
    await settle(tester);
    expect(text(bs.onecardMoney), findsOneWidget);
    expect(text(bs.onecardErrorQrRequired), findsOneWidget);
    expect(text(bs.onecardTopUp), findsNothing);
    final PrimaryButton pay = tester.widget<PrimaryButton>(find.byType(PrimaryButton));
    expect(pay.onPressed, isNull, reason: 'paying needs the QR');

    await tester.pumpWidget(const SizedBox.shrink());
    app.dispose();
    await tester.pump(const Duration(minutes: 2));
  });
}
