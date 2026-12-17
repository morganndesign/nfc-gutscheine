import 'dart:async';
import 'dart:math' as math;

import 'package:flutter/material.dart' show MaterialPageRoute;
import 'package:flutter/widgets.dart';

import '../../app/app_scope.dart';
import '../../app/money.dart';
import '../../components/components.dart';
import '../../core/loyalty/loyalty_controller.dart';
import '../../core/loyalty/loyalty_models.dart';
import '../../core/theme/theme.dart';
import '../../l10n/app_localizations.dart';
import '../cards/qr_capture.dart';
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
    if (_c.done != null && _bill.text.isNotEmpty) _bill.clear();
  }

  @override
  void dispose() {
    _controller?.removeListener(_onChange);
    _controller?.dispose();
    _number.dispose();
    _bill.dispose();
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
    if (choice == DialogChoice.confirm && mounted) await _c.redeem(reward);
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
    return StatusBanner(
      tone: BannerTone.success,
      title: reward != null
          ? l10n.loyaltyDoneRedeemed(reward, total)
          : l10n.loyaltyDoneEarned(_amountOf(done.card, done.amount, l10n), total),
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
      children: card == null ? _findCard(context, l10n, busy) : _cardView(context, l10n, card, busy),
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

  Widget _rewardRow(BuildContext context, AppLocalizations l10n, LoyaltyCardInfo card, LoyaltyReward reward, bool busy) {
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
                  ScaledText(_amountOf(card, reward.cost, l10n), type: TypeTokens.bodyM, color: context.colors.fgSecondary),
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
}
