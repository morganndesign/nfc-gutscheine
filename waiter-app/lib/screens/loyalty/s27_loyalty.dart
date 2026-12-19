import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart' show MaterialPageRoute;
import 'package:flutter/widgets.dart';

import '../../app/app_scope.dart';
import '../../app/money.dart';
import '../../components/components.dart';
import '../../core/api/models.dart';
import '../../core/loyalty/loyalty_controller.dart';
import '../../core/loyalty/loyalty_models.dart';
import '../../core/theme/theme.dart';
import '../../l10n/app_localizations.dart';
import '../cards/qr_capture.dart';
import '../payment_method_row.dart';
import '../scan/qr_camera.dart';

/// Opens S27 over the home screen (the Loyalty module is on and this sign-in may stamp).
/// [initialCode]: a loyalty QR the voucher scanner read, looked up at once.
Future<void> openLoyalty(BuildContext context, {String? initialCode}) =>
    openLoyaltyWith(Navigator.of(context), initialCode: initialCode);

/// As [openLoyalty], from a navigator kept while the calling screen goes away (S12 hands a loyalty QR over).
Future<void> openLoyaltyWith(NavigatorState navigator, {String? initialCode}) => navigator.push<void>(
  MaterialPageRoute<void>(fullscreenDialog: true, builder: (_) => LoyaltyScreen(initialCode: initialCode)),
);

/// S27 · Loyalty card (decision 2026-12-17), Android and iPhone alike: scan the QR of the guest's member card (or
/// type its 8-digit number), give stamps or points, redeem a reward. Rewards need the QR; the typed number gives
/// stamps and points only.
///
/// With one card for everything on (decision 2026-12-18, the restaurant's switch) the same scan shows the money on
/// the card and every program of the guest: pay with the card, top it up, move a paper voucher onto it, and stamp or
/// redeem in each program. Paying and paper vouchers need the QR; a top-up works with the typed number too.
class LoyaltyScreen extends StatefulWidget {
  const LoyaltyScreen({super.key, this.initialCode, this.cameraFactory = MobileScannerQrCamera.new});

  /// A code already read (the voucher scanner saw a loyalty QR): looked up on opening.
  final String? initialCode;
  final QrCameraFactory cameraFactory;

  @override
  State<LoyaltyScreen> createState() => _LoyaltyScreenState();
}

class _LoyaltyScreenState extends State<LoyaltyScreen> {
  LoyaltyController? _controller;
  final TextEditingController _number = TextEditingController();
  final TextEditingController _bill = TextEditingController();

  // One card for everything.
  final TextEditingController _pay = TextEditingController();
  final TextEditingController _topUp = TextEditingController();
  final TextEditingController _reference = TextEditingController();
  final TextEditingController _reason = TextEditingController();
  final Map<String, TextEditingController> _bills = <String, TextEditingController>{};
  PaymentMethod _method = PaymentMethod.cash;

  LoyaltyController get _c => _controller!;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_controller != null) return;
    final AppServices s = context.services;
    _controller = LoyaltyController(api: s.api, session: s.session)..addListener(_onChange);
    final String? code = widget.initialCode;
    if (code != null) unawaited(_c.find(code));
  }

  /// A finished booking clears the bill, so the next guest's amount starts empty.
  void _onChange() {
    if (_c.done != null) {
      if (_bill.text.isNotEmpty) _bill.clear();
      for (final TextEditingController b in _bills.values) {
        if (b.text.isNotEmpty) b.clear();
      }
    }
    final OneCardDone? money = _c.moneyDone;
    if (money != null) {
      if (money.action == OneCardAction.pay && _pay.text.isNotEmpty) _pay.clear();
      if (money.action == OneCardAction.topUp && (_topUp.text.isNotEmpty || _method != PaymentMethod.cash)) {
        _topUp.clear();
        _reference.clear();
        _reason.clear();
        _method = PaymentMethod.cash;
      }
    }
  }

  @override
  void dispose() {
    _controller?.removeListener(_onChange);
    _controller?.dispose();
    _number.dispose();
    _bill.dispose();
    _pay.dispose();
    _topUp.dispose();
    _reference.dispose();
    _reason.dispose();
    for (final TextEditingController b in _bills.values) {
      b.dispose();
    }
    super.dispose();
  }

  Future<void> _scan() async {
    final String? raw = await Navigator.of(context).push<String>(
      MaterialPageRoute<String>(
        fullscreenDialog: true,
        builder: (BuildContext context) =>
            QrCaptureScreen(title: AppLocalizations.of(context).loyaltyScanTitle, cameraFactory: widget.cameraFactory),
      ),
    );
    if (raw != null && mounted) await _c.find(raw);
  }

  void _next() {
    _number.clear();
    _bill.clear();
    _pay.clear();
    _topUp.clear();
    _reference.clear();
    _reason.clear();
    _method = PaymentMethod.cash;
    for (final TextEditingController b in _bills.values) {
      b.clear();
    }
    _c.reset();
  }

  String _amountOf(LoyaltyCardInfo card, int n, AppLocalizations l10n) =>
      card.isStamps ? l10n.loyaltyStampsCount(n) : l10n.loyaltyPointsCount(n);

  Future<void> _redeem(LoyaltyCardInfo card, LoyaltyReward reward) async {
    final AppLocalizations l10n = AppLocalizations.of(context);
    final DialogChoice choice = await showWaiterDialog(
      context: context,
      title: l10n.loyaltyRedeemConfirmTitle(reward.name),
      body: l10n.loyaltyRedeemConfirmBody(_amountOf(card, reward.cost, l10n)),
      confirmLabel: l10n.loyaltyRedeem,
      cancelLabel: l10n.commonCancel,
    );
    if (choice == DialogChoice.confirm && mounted) await _c.redeem(reward, target: _c.oneCard == null ? null : card);
  }

  static String? _problemText(AppLocalizations l10n, LoyaltyProblem? p) => switch (p) {
    null => null,
    LoyaltyProblem.notACard => l10n.loyaltyErrorNotACard,
    LoyaltyProblem.notRecognized => l10n.loyaltyErrorNotRecognized,
    LoyaltyProblem.blocked => l10n.loyaltyErrorBlocked,
    LoyaltyProblem.unavailable => l10n.loyaltyErrorUnavailable,
    LoyaltyProblem.notEnough => l10n.loyaltyErrorNotEnough,
    LoyaltyProblem.qrRequired => l10n.loyaltyErrorQrRequired,
    LoyaltyProblem.invalidAmount => l10n.loyaltyErrorAmount,
    LoyaltyProblem.throttled => l10n.loyaltyErrorThrottled,
    LoyaltyProblem.off => l10n.loyaltyErrorOff,
    LoyaltyProblem.noAnswer => l10n.loyaltyErrorNoAnswer,
    LoyaltyProblem.moneyQrRequired => l10n.onecardErrorQrRequired,
    LoyaltyProblem.notEnoughMoney => l10n.onecardErrorNotEnoughMoney,
    LoyaltyProblem.voucherNotRecognized => l10n.onecardErrorVoucherNotRecognized,
    LoyaltyProblem.voucherState => l10n.onecardErrorVoucherState,
    LoyaltyProblem.referenceMissing => l10n.saleReferenceRequired,
    LoyaltyProblem.reasonMissing => l10n.saleReasonRequired,
    LoyaltyProblem.failed => l10n.cardsFailed,
  };

  @override
  Widget build(BuildContext context) {
    final AppLocalizations l10n = AppLocalizations.of(context);
    return ListenableBuilder(
      listenable: _c,
      builder: (BuildContext context, _) {
        final bool busy = _c.phase == LoyaltyPhase.busy;
        final String? problem = _problemText(l10n, _c.problem);
        return PopScope<Object?>(
          canPop: !busy,
          child: ColoredBox(
            color: context.colors.bgCanvas,
            child: Column(
              children: <Widget>[
                TopBar.task(onClose: busy ? null : () => Navigator.of(context).pop(), title: l10n.readyLoyalty),
                if (problem != null) StatusBanner(tone: BannerTone.warning, title: problem),
                if (_c.done case final LoyaltyBooking done) _doneBanner(l10n, done),
                if (_c.moneyDone case final OneCardDone done) _moneyDoneBanner(context, l10n, done),
                Expanded(child: _content(context, l10n, busy)),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _doneBanner(AppLocalizations l10n, LoyaltyBooking done) {
    final String total = _amountOf(done.card, done.card.balance, l10n);
    final String? reward = done.rewardName;
    final String text = reward != null
        ? l10n.loyaltyDoneRedeemed(reward, total)
        : l10n.loyaltyDoneEarned(_amountOf(done.card, done.amount, l10n), total);
    // With one card several programs are on screen: the banner names the one that was booked.
    return StatusBanner(
      tone: BannerTone.success,
      title: done.oneCard == null ? text : l10n.onecardDoneProgram(done.card.programName, text),
    );
  }

  Widget _moneyDoneBanner(BuildContext context, AppLocalizations l10n, OneCardDone done) {
    final MoneyContext m = context.moneyFor(_c.oneCard?.money?.currency ?? 'EUR');
    final String amount = m.format(done.amount);
    final String balance = m.format(done.balance);
    return StatusBanner(
      tone: BannerTone.success,
      title: switch (done.action) {
        OneCardAction.pay => l10n.onecardDonePaid(amount, balance),
        OneCardAction.topUp => l10n.onecardDoneToppedUp(amount, balance),
        OneCardAction.addVoucher => l10n.onecardDoneVoucherAdded(done.voucherNumber ?? '', balance),
      },
    );
  }

  Widget _content(BuildContext context, AppLocalizations l10n, bool busy) {
    final WaiterLayout layout = context.layout;
    final LoyaltyCardInfo? card = _c.card;
    return ListView(
      // Ends above the keyboard, so the actions stay reachable while a number is typed.
      padding: EdgeInsets.fromLTRB(
        layout.margin,
        Space.s4,
        layout.margin,
        math.max(layout.viewPadding.bottom, MediaQuery.viewInsetsOf(context).bottom) + Space.s6,
      ),
      children: switch ((card, _c.oneCard)) {
        (null, _) => _findCard(context, l10n, busy),
        (final LoyaltyCardInfo card, final OneCardView one) => _oneCardView(context, l10n, card, one, busy),
        (final LoyaltyCardInfo card, null) => _cardView(context, l10n, card, busy),
      },
    );
  }

  List<Widget> _findCard(BuildContext context, AppLocalizations l10n, bool busy) => <Widget>[
    ScaledText(l10n.loyaltyScan, type: TypeTokens.bodyL),
    const SizedBox(height: Space.s6),
    PrimaryButton(
      label: l10n.loyaltyScanAction,
      icon: WaiterIcon.scanQrCode,
      status: busy ? ButtonStatus.loading : ButtonStatus.idle,
      onPressed: busy ? null : () => unawaited(_scan()),
    ),
    const SizedBox(height: Space.s8),
    WaiterTextField(
      kind: TextFieldKind.number,
      label: l10n.loyaltyNumberLabel,
      controller: _number,
      maxLength: 8,
      enabled: !busy,
      helperText: l10n.loyaltyNumberHelper,
      onSubmitted: (String value) => unawaited(_c.find(value)),
    ),
    const SizedBox(height: Space.s2),
    SecondaryButton(label: l10n.loyaltyFind, onPressed: busy ? null : () => unawaited(_c.find(_number.text))),
  ];

  List<Widget> _cardView(BuildContext context, AppLocalizations l10n, LoyaltyCardInfo card, bool busy) {
    final WaiterColors c = context.colors;
    final bool usable = card.programActive && !card.blocked;
    return <Widget>[
      MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            ScaledText(card.programName, type: TypeTokens.titleM),
            const SizedBox(height: Space.s1),
            ScaledText(
              <String>[?card.guestName, l10n.loyaltyCardNumber(card.displayNumber)].join(' · '),
              type: TypeTokens.bodyM,
              color: c.fgSecondary,
            ),
            const SizedBox(height: Space.s3),
            Semantics(
              liveRegion: true,
              child: ScaledText(
                card.isStamps && card.stampsRequired != null
                    ? l10n.loyaltyStampsProgress(card.balance, '${card.stampsRequired}')
                    : _amountOf(card, card.balance, l10n),
                type: TypeTokens.titleL,
              ),
            ),
          ],
        ),
      ),
      if (card.blocked) ...<Widget>[
        const SizedBox(height: Space.s4),
        StatusBanner(tone: BannerTone.warning, title: l10n.loyaltyErrorBlocked),
      ] else if (!card.programActive) ...<Widget>[
        const SizedBox(height: Space.s4),
        StatusBanner(tone: BannerTone.info, title: l10n.loyaltyProgramEnded),
      ],
      if (usable) ...<Widget>[
        const SizedBox(height: Space.s6),
        if (card.isStamps) ..._stamps(l10n, busy) else ..._points(context, l10n, card, busy),
      ],
      if (usable && card.rewards.isNotEmpty) ...<Widget>[
        const SizedBox(height: Space.s8),
        Semantics(header: true, child: ScaledText(l10n.loyaltyRewards, type: TypeTokens.titleM)),
        if (!_c.viaQr) ...<Widget>[
          const SizedBox(height: Space.s2),
          StatusBanner(
            tone: BannerTone.info,
            title: l10n.loyaltyErrorQrRequired,
            actionLabel: l10n.loyaltyScanAction,
            onAction: busy ? null : () => unawaited(_scan()),
          ),
        ],
        for (final LoyaltyReward reward in card.rewards) _rewardRow(context, l10n, card, reward, busy),
      ],
      const SizedBox(height: Space.s8),
      TertiaryButton(label: l10n.loyaltyNext, large: true, onPressed: busy ? null : _next),
    ];
  }

  List<Widget> _stamps(AppLocalizations l10n, bool busy) => <Widget>[
    Row(
      children: <Widget>[
        Expanded(
          child: SecondaryButton(
            label: '−',
            semanticLabel: l10n.loyaltyStampsFewer,
            onPressed: busy || _c.count <= 1 ? null : () => _c.setCount(_c.count - 1),
          ),
        ),
        Expanded(
          child: ScaledText('${_c.count}', type: TypeTokens.titleL, textAlign: TextAlign.center),
        ),
        Expanded(
          child: SecondaryButton(
            label: '+',
            semanticLabel: l10n.loyaltyStampsMore,
            onPressed: busy || _c.count >= LoyaltyController.maxStamps ? null : () => _c.setCount(_c.count + 1),
          ),
        ),
      ],
    ),
    const SizedBox(height: Space.s4),
    PrimaryButton(
      label: l10n.loyaltyStampsGive(_c.count),
      status: busy ? ButtonStatus.loading : ButtonStatus.idle,
      onPressed: busy ? null : () => unawaited(_c.earn()),
    ),
  ];

  List<Widget> _points(BuildContext context, AppLocalizations l10n, LoyaltyCardInfo card, bool busy) {
    final String currency = context.services.session.user?.restaurant?.currency ?? 'EUR';
    final int? rate = card.pointsPerUnit;
    return <Widget>[
      WaiterTextField(
        kind: TextFieldKind.decimal,
        label: l10n.loyaltyBillLabel,
        controller: _bill,
        enabled: !busy,
        helperText: rate == null ? null : l10n.loyaltyBillHelper(rate, context.moneyFor(currency).format(100)),
        onSubmitted: (String value) => unawaited(_givePoints()),
      ),
      const SizedBox(height: Space.s4),
      PrimaryButton(
        label: l10n.loyaltyPointsGive,
        status: busy ? ButtonStatus.loading : ButtonStatus.idle,
        onPressed: busy ? null : () => unawaited(_givePoints()),
      ),
    ];
  }

  Future<void> _givePoints() async {
    final int? spend = parseBill(_bill.text);
    await _c.earn(spend: spend ?? 0);
  }

  Widget _rewardRow(
    BuildContext context,
    AppLocalizations l10n,
    LoyaltyCardInfo card,
    LoyaltyReward reward,
    bool busy,
  ) {
    final bool ready = reward.affordable && _c.viaQr;
    return Padding(
      padding: const EdgeInsets.only(top: Space.s4),
      child: Row(
        children: <Widget>[
          Expanded(
            child: MergeSemantics(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  ScaledText(reward.name, type: TypeTokens.bodyL),
                  ScaledText(
                    _amountOf(card, reward.cost, l10n),
                    type: TypeTokens.bodyM,
                    color: context.colors.fgSecondary,
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(width: Space.s4),
          SecondaryButton(
            label: l10n.loyaltyRedeem,
            fullWidth: false,
            disabledReason: reward.affordable ? l10n.loyaltyErrorQrRequired : l10n.loyaltyRedeemNotYet,
            onPressed: busy || !ready ? null : () => unawaited(_redeem(card, reward)),
          ),
        ],
      ),
    );
  }

  // ------------------------------------------------------------------ one card for everything

  List<Widget> _oneCardView(
    BuildContext context,
    AppLocalizations l10n,
    LoyaltyCardInfo scanned,
    OneCardView one,
    bool busy,
  ) {
    final WaiterColors c = context.colors;
    final SessionUser? user = context.services.session.user;
    final OneCardMoney? money = one.money;
    return <Widget>[
      MergeSemantics(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            ScaledText(one.guestName ?? l10n.loyaltyCardNumber(scanned.displayNumber), type: TypeTokens.titleM),
            if (one.guestName != null) ...<Widget>[
              const SizedBox(height: Space.s1),
              ScaledText(l10n.loyaltyCardNumber(scanned.displayNumber), type: TypeTokens.bodyM, color: c.fgSecondary),
            ],
            if (money != null) ...<Widget>[
              const SizedBox(height: Space.s4),
              ScaledText(l10n.onecardMoney, type: TypeTokens.caption, color: c.fgSecondary),
              Semantics(
                liveRegion: true,
                child: ScaledText(context.moneyFor(money.currency).format(money.balance), type: TypeTokens.titleL),
              ),
              if (money.balance == 0) ScaledText(l10n.onecardNoMoney, type: TypeTokens.bodyM, color: c.fgSecondary),
            ],
          ],
        ),
      ),
      if (scanned.blocked) ...<Widget>[
        const SizedBox(height: Space.s4),
        StatusBanner(tone: BannerTone.warning, title: l10n.loyaltyErrorBlocked),
      ] else if (money != null) ...<Widget>[
        if (!_c.viaQr) ...<Widget>[
          const SizedBox(height: Space.s4),
          StatusBanner(
            tone: BannerTone.info,
            title: l10n.onecardErrorQrRequired,
            actionLabel: l10n.loyaltyScanAction,
            onAction: busy ? null : () => unawaited(_scan()),
          ),
        ],
        if (user?.canRedeem ?? false) ..._paySection(context, l10n, money, busy),
        if (user?.canReload ?? false) ..._topUpSection(context, l10n, money, user!, busy),
        if (user?.canRedeem ?? false) ..._addVoucherSection(context, l10n, busy),
      ],
      const SizedBox(height: Space.s8),
      Semantics(header: true, child: ScaledText(l10n.onecardPrograms, type: TypeTokens.titleM)),
      for (final LoyaltyCardInfo program in one.cards) _programCard(context, l10n, program, busy),
      const SizedBox(height: Space.s8),
      TertiaryButton(label: l10n.loyaltyNext, large: true, onPressed: busy ? null : _next),
    ];
  }

  Widget _sectionTitle(String title) => Padding(
    padding: const EdgeInsets.only(top: Space.s8, bottom: Space.s2),
    child: Semantics(header: true, child: ScaledText(title, type: TypeTokens.titleM)),
  );

  List<Widget> _paySection(BuildContext context, AppLocalizations l10n, OneCardMoney money, bool busy) {
    final MoneyContext m = context.moneyFor(money.currency);
    final int? amount = parseBill(_pay.text);
    final bool qr = _c.viaQr;
    return <Widget>[
      _sectionTitle(l10n.onecardPay),
      WaiterTextField(
        kind: TextFieldKind.decimal,
        label: l10n.onecardAmountLabel,
        controller: _pay,
        enabled: !busy && qr && money.balance > 0,
        onChanged: (_) => setState(() {}),
        onSubmitted: (_) => unawaited(_confirmPay(money)),
      ),
      if (money.balance > 0)
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: TertiaryButton(
            label: l10n.onecardPayAll(m.format(money.balance)),
            onPressed: busy || !qr ? null : () => setState(() => _pay.text = _decimal(money.balance)),
          ),
        ),
      const SizedBox(height: Space.s2),
      PrimaryButton(
        label: amount == null ? l10n.onecardPay : l10n.onecardPaySubmit(m.format(amount)),
        icon: WaiterIcon.wallet,
        status: busy ? ButtonStatus.loading : ButtonStatus.idle,
        onPressed: busy || !qr || amount == null || amount > money.balance ? null : () => unawaited(_confirmPay(money)),
      ),
    ];
  }

  /// [cents] as the field shows it: `12,50`.
  static String _decimal(int cents) => '${cents ~/ 100},${(cents % 100).toString().padLeft(2, '0')}';

  Future<void> _confirmPay(OneCardMoney money) async {
    final int? amount = parseBill(_pay.text);
    if (amount == null || amount > money.balance) {
      await _c.pay(amount);
      return;
    }
    final AppLocalizations l10n = AppLocalizations.of(context);
    final MoneyContext m = context.moneyFor(money.currency);
    final DialogChoice choice = await showWaiterDialog(
      context: context,
      title: l10n.onecardPayConfirmTitle(m.format(amount)),
      body: l10n.onecardPayConfirmBody(m.format(money.balance - amount)),
      confirmLabel: l10n.onecardPaySubmit(m.format(amount)),
      cancelLabel: l10n.commonCancel,
    );
    if (choice == DialogChoice.confirm && mounted) await _c.pay(amount);
  }

  List<Widget> _topUpSection(
    BuildContext context,
    AppLocalizations l10n,
    OneCardMoney money,
    SessionUser user,
    bool busy,
  ) {
    final MoneyContext m = context.moneyFor(money.currency);
    final int? amount = parseBill(_topUp.text);
    final List<PaymentMethod> methods = <PaymentMethod>[
      PaymentMethod.cash,
      PaymentMethod.cardTerminal,
      PaymentMethod.bankTransfer,
      if (user.canSellComplimentary) PaymentMethod.complimentary,
    ];
    return <Widget>[
      _sectionTitle(l10n.onecardTopUp),
      WaiterTextField(
        kind: TextFieldKind.decimal,
        label: l10n.onecardAmountLabel,
        controller: _topUp,
        enabled: !busy,
        onChanged: (_) => setState(() {}),
      ),
      const SizedBox(height: Space.s4),
      Semantics(
        header: true,
        child: ScaledText(l10n.salePaymentLabel, type: TypeTokens.caption, color: context.colors.fgSecondary),
      ),
      const SizedBox(height: Space.s2),
      for (final PaymentMethod method in methods)
        PaymentMethodRow(
          label: paymentMethodLabel(l10n, method),
          selected: method == _method,
          enabled: !busy,
          onSelected: () => setState(() => _method = method),
        ),
      if (_method.needsReference) ...<Widget>[
        const SizedBox(height: Space.s4),
        WaiterTextField(
          kind: TextFieldKind.text,
          label: l10n.saleReferenceLabel,
          controller: _reference,
          maxLength: 120,
          enabled: !busy,
          errorText: _c.problem == LoyaltyProblem.referenceMissing ? l10n.saleReferenceRequired : null,
        ),
      ],
      if (_method.needsReason) ...<Widget>[
        const SizedBox(height: Space.s4),
        WaiterTextField(
          kind: TextFieldKind.text,
          label: l10n.saleReasonLabel,
          controller: _reason,
          maxLength: 500,
          enabled: !busy,
          errorText: _c.problem == LoyaltyProblem.reasonMissing ? l10n.saleReasonRequired : null,
        ),
      ],
      const SizedBox(height: Space.s4),
      SecondaryButton(
        label: amount == null ? l10n.onecardTopUp : l10n.onecardTopUpSubmit(m.format(amount)),
        status: busy ? ButtonStatus.loading : ButtonStatus.idle,
        onPressed: busy || amount == null
            ? null
            : () => unawaited(
                _c.topUp(
                  amount,
                  PaymentInput(method: _method, reference: _reference.text.trim(), reason: _reason.text.trim()),
                ),
              ),
      ),
    ];
  }

  List<Widget> _addVoucherSection(BuildContext context, AppLocalizations l10n, bool busy) => <Widget>[
    _sectionTitle(l10n.onecardAddVoucher),
    ScaledText(l10n.onecardAddVoucherBody, type: TypeTokens.bodyM, color: context.colors.fgSecondary),
    const SizedBox(height: Space.s4),
    SecondaryButton(
      label: l10n.onecardAddVoucher,
      icon: WaiterIcon.scanQrCode,
      onPressed: busy || !_c.viaQr ? null : () => unawaited(_scanVoucher()),
    ),
  ];

  Future<void> _scanVoucher() async {
    final String? raw = await Navigator.of(context).push<String>(
      MaterialPageRoute<String>(
        fullscreenDialog: true,
        builder: (BuildContext context) => QrCaptureScreen(
          title: AppLocalizations.of(context).onecardAddVoucherScanTitle,
          cameraFactory: widget.cameraFactory,
        ),
      ),
    );
    if (raw != null && mounted) await _c.addVoucher(raw);
  }

  Widget _programCard(BuildContext context, AppLocalizations l10n, LoyaltyCardInfo program, bool busy) {
    final WaiterColors c = context.colors;
    final bool usable = program.programActive && !program.blocked;
    final TextEditingController bill = _bills.putIfAbsent(program.id, TextEditingController.new);
    return Padding(
      padding: const EdgeInsets.only(top: Space.s4),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: c.bgSurface,
          borderRadius: BorderRadius.circular(Radii.m),
          border: Border.all(color: c.borderSubtle),
        ),
        child: Padding(
          padding: const EdgeInsets.all(Space.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              MergeSemantics(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Expanded(child: ScaledText(program.programName, type: TypeTokens.bodyL)),
                    const SizedBox(width: Space.s2),
                    ScaledText(
                      program.isStamps && program.stampsRequired != null
                          ? l10n.loyaltyStampsProgress(program.balance, '${program.stampsRequired}')
                          : _amountOf(program, program.balance, l10n),
                      type: TypeTokens.bodyL,
                    ),
                  ],
                ),
              ),
              if (program.blocked) ...<Widget>[
                const SizedBox(height: Space.s2),
                StatusBanner(tone: BannerTone.warning, title: l10n.loyaltyErrorBlocked),
              ] else if (!program.programActive) ...<Widget>[
                const SizedBox(height: Space.s2),
                StatusBanner(tone: BannerTone.info, title: l10n.loyaltyProgramEnded),
              ],
              if (usable && program.isStamps) ...<Widget>[
                const SizedBox(height: Space.s4),
                Row(
                  children: <Widget>[
                    for (final int n in const <int>[1, 2, 3]) ...<Widget>[
                      if (n > 1) const SizedBox(width: Space.s2),
                      Expanded(
                        child: SecondaryButton(
                          label: '+$n',
                          semanticLabel: '${program.programName}: ${l10n.loyaltyStampsGive(n)}',
                          onPressed: busy ? null : () => unawaited(_c.earn(stamps: n, target: program)),
                        ),
                      ),
                    ],
                  ],
                ),
              ],
              if (usable && !program.isStamps) ...<Widget>[
                const SizedBox(height: Space.s4),
                WaiterTextField(
                  kind: TextFieldKind.decimal,
                  label: l10n.loyaltyBillLabel,
                  controller: bill,
                  enabled: !busy,
                  helperText: program.pointsPerUnit == null
                      ? null
                      : l10n.loyaltyBillHelper(program.pointsPerUnit!, context.money.format(100)),
                  onSubmitted: (String value) => unawaited(_c.earn(spend: parseBill(value) ?? 0, target: program)),
                ),
                const SizedBox(height: Space.s2),
                SecondaryButton(
                  label: l10n.loyaltyPointsGive,
                  onPressed: busy ? null : () => unawaited(_c.earn(spend: parseBill(bill.text) ?? 0, target: program)),
                ),
              ],
              if (usable)
                for (final LoyaltyReward reward in program.rewards) _rewardRow(context, l10n, program, reward, busy),
            ],
          ),
        ),
      ),
    );
  }
}
