<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Data\IssueVoucherData;
use App\Data\PaymentData;
use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\Module;
use App\Enums\PaymentMethod;
use App\Enums\PresentmentMethod;
use App\Enums\PresentmentPurpose;
use App\Enums\TransactionType;
use App\Enums\VoucherKind;
use App\Enums\VoucherStatus;
use App\Exceptions\Domain\InsufficientBalanceException;
use App\Exceptions\Domain\InvalidAmountException;
use App\Exceptions\Domain\InvalidVoucherStateException;
use App\Exceptions\Domain\LoyaltyCardBlockedException;
use App\Exceptions\Domain\MediumNotRecognizedException;
use App\Exceptions\Domain\ModuleDisabledException;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Voucher;
use App\Models\VoucherTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Media\PrintableQrService;
use App\Services\Modules\ModuleService;
use App\Services\Presentments\PresentmentService;
use App\Services\Vouchers\VoucherService;
use App\Support\Actor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * One card for everything (decision 2026-12-18, a trial behind the restaurant's `one_card` switch): money on the
 * guest's loyalty card. The money is ordinary vouchers (same ledger, payments, expiry, reversals and refunds as every
 * voucher); the card's QR stands in for their printed QR.
 *
 * - Top up: the card's own voucher is reloaded, or a first one is sold onto the card.
 * - Pay: the vouchers the card carries are used one after the other, the one that runs out first first.
 * - Add a gift voucher: a printed voucher moves onto the card; its paper QR stops working.
 *
 * Every write needs an Idempotency-Key; paying and adding a voucher need the card's QR, a top-up also takes the typed number.
 */
final class OneCardService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
        private readonly LoyaltyLedger $ledger,
        private readonly VoucherService $vouchers,
        private readonly PresentmentService $presentments,
        private readonly PrintableQrService $printables,
        private readonly ModuleService $modules,
    ) {}

    /**
     * Puts money on the card: reloads the card's own voucher (paid, or a loyalty voucher for complimentary value),
     * or sells a first one onto the card.
     *
     * @return array{voucher: Voucher, transaction: VoucherTransaction, replayed: bool}
     */
    public function topUp(Actor $actor, #[SensitiveParameter] string $code, int $amount, PaymentData $payment, string $idempotencyKey): array
    {
        // Adding money is safe with the typed card number too (the guest only gains); paying needs the QR.
        $card = $this->moneyCard($actor, $code, allowNumber: true);

        // A retry answers what the first attempt booked, whether that was a sale or a reload.
        /** @var VoucherTransaction|null $done */
        $done = VoucherTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
        $target = $done !== null
            ? ($done->type === TransactionType::Issue ? null : $done->voucher()->firstOrFail())
            : OneCard::vouchers($card)->first(static fn (Voucher $v): bool => $v->status === VoucherStatus::Active
                && $v->kind === VoucherKind::Digital
                && $v->is_loyalty === ($payment->method === PaymentMethod::Complimentary));

        // Reloading switched off (Settings → Vouchers): the money goes on the card as a new voucher instead, so a
        // top-up never fails because the card already carries one.
        if ($target !== null && $done === null && ! $this->tenant->require()->settings->allow_reload) {
            $target = null;
        }

        if ($target !== null) {
            $result = $this->vouchers->reload($actor, $target, $amount, $payment, $idempotencyKey, 'one_card');

            return ['voucher' => $result->voucher, 'transaction' => $result->transaction, 'replayed' => $result->replayed];
        }

        $home = OneCard::siblings($card)->first() ?? $card;
        $sale = $this->vouchers->sell($actor, new IssueVoucherData(
            value: $amount,
            payment: $payment,
            idempotencyKey: $idempotencyKey,
            customerId: $card->customer_id,
            notes: 'one_card',
            walletCardId: (string) $home->getKey(),
        ));

        return ['voucher' => $sale->voucher, 'transaction' => $sale->transaction, 'replayed' => $sale->replayed];
    }

    /**
     * Pays `$amount` with the money on the card, taking the vouchers one after the other. Refused as a whole when the
     * card does not hold enough (the till can pay the rest another way and book only the balance).
     *
     * @return array{paid: int, transactions: list<VoucherTransaction>}
     */
    public function pay(Actor $actor, #[SensitiveParameter] string $code, int $amount, string $idempotencyKey): array
    {
        if ($amount < 1) {
            throw new InvalidAmountException('Enter the amount to pay.');
        }
        $card = $this->moneyCard($actor, $code);
        // One booking per voucher, each with its own key: "<prefix>:<voucher id>" (fits the 100-character column).
        $prefix = 'oc.'.substr(hash('sha256', $idempotencyKey), 0, 40);

        // A retry: what each voucher already paid under this key stays paid; only the rest is taken.
        /** @var list<VoucherTransaction> $booked */
        $booked = VoucherTransaction::query()
            ->where('type', TransactionType::Redemption->value)
            ->where('idempotency_key', 'like', $prefix.':%')
            ->get()->all();
        $paid = (int) array_sum(array_map(static fn (VoucherTransaction $tx): int => -$tx->amount, $booked));
        $usedVouchers = array_map(static fn (VoucherTransaction $tx): string => (string) $tx->voucher_id, $booked);
        $remaining = $amount - $paid;
        if ($remaining < 0) {
            throw new InvalidAmountException('This payment was already booked with another amount.');
        }

        $available = OneCard::vouchers($card, spendableOnly: true)
            ->reject(static fn (Voucher $v): bool => in_array((string) $v->getKey(), $usedVouchers, true))
            ->values();
        if ($remaining > (int) $available->sum('balance')) {
            throw new InsufficientBalanceException('', ['balance' => $paid + (int) $available->sum('balance'), 'requested' => $amount]);
        }

        $transactions = $booked;
        foreach ($available as $voucher) {
            if ($remaining === 0) {
                break;
            }
            $part = min($remaining, $voucher->balance);
            $presentment = $this->presentments->present($actor, PresentmentPurpose::Spend, PresentmentMethod::WalletQr, trim($code).'|'.$voucher->getKey());
            $result = $this->vouchers->redeem($actor, $voucher, $part, (string) $presentment->getKey(), $prefix.':'.$voucher->getKey(), null, 'one_card');
            $transactions[] = $result->transaction;
            $remaining -= $part;
            $paid += $part;
        }

        return ['paid' => $paid, 'transactions' => $transactions];
    }

    /**
     * Moves a printed gift voucher onto the guest's card: both QRs are shown at the till. The paper QR stops working;
     * the money keeps its expiry and history.
     */
    public function addVoucher(Actor $actor, #[SensitiveParameter] string $code, #[SensitiveParameter] string $voucherCode): Voucher
    {
        $card = $this->moneyCard($actor, $code);
        $restaurant = $this->tenant->require();

        $hash = PrintableQrService::hashOf(trim($voucherCode));
        /** @var Medium|null $medium */
        $medium = $hash === null ? null : Medium::query()
            ->forRestaurant($restaurant)
            ->where('secret_hash', $hash)
            ->where('type', MediumType::PrintableQr->value)
            ->where('status', MediumStatus::Active->value)
            ->first();
        if ($medium === null) {
            $this->audit->log('presentment.failed', $actor, null, null, null, ['method' => PresentmentMethod::PrintableQr->value, 'purpose' => 'one_card_add', 'reason' => 'medium_not_recognized']);

            throw new MediumNotRecognizedException;
        }

        $home = OneCard::siblings($card)->first() ?? $card;

        return DB::transaction(function () use ($actor, $medium, $card, $home): Voucher {
            /** @var Voucher $voucher */
            $voucher = Voucher::query()->whereKey($medium->voucher_id)->lockForUpdate()->firstOrFail();
            if ($voucher->kind !== VoucherKind::Digital || $voucher->status !== VoucherStatus::Active) {
                throw new InvalidVoucherStateException('This voucher cannot go on a card.', ['status' => $voucher->status->value]);
            }
            $this->printables->putOnWalletCard($actor, $voucher, (string) $home->getKey(), 'added_to_card');
            if ($voucher->customer_id === null) {
                $voucher->customer_id = $card->customer_id;
                $voucher->save();
            }
            $this->audit->log('voucher.added_to_card', $actor, $voucher, null, [
                'loyalty_card_id' => $home->getKey(),
                'balance' => $voucher->balance,
            ]);

            return $voucher;
        });
    }

    /**
     * What staff see after scanning a card with one card on: all the guest's programs and the money.
     *
     * @return array<string, mixed>|null Null when one card is off
     */
    public function staffView(LoyaltyCard $card): ?array
    {
        $restaurant = $this->tenant->require();
        if (! OneCard::enabled($restaurant)) {
            return null;
        }
        $siblings = OneCard::siblings($card, true)->each(static fn (LoyaltyCard $c): LoyaltyCard => $c->load(['program.rewards', 'customer']));
        $money = $this->modules->enabled(Module::Vouchers, $restaurant);
        $vouchers = $money ? OneCard::vouchers($card, true, true) : collect();

        return [
            'cards' => $siblings->filter(static fn (LoyaltyCard $c): bool => $c->program->isActive())->values(),
            'money' => $money ? [
                'balance' => (int) $vouchers->sum('balance'),
                'currency' => $restaurant->currency,
                'vouchers' => $vouchers->map(static fn (Voucher $v): array => [
                    'id' => $v->id,
                    'voucher_number' => $v->voucher_number,
                    'balance' => $v->balance,
                    'is_loyalty' => $v->is_loyalty,
                    'expires_at' => $v->expires_at?->toIso8601String(),
                ])->values()->all(),
            ] : null,
        ];
    }

    /** The scanned card, for money: QR (or the typed number where allowed), one card and vouchers on, not blocked. */
    private function moneyCard(Actor $actor, #[SensitiveParameter] string $code, bool $allowNumber = false): LoyaltyCard
    {
        $restaurant = $this->tenant->require();
        if (! OneCard::enabled($restaurant)) {
            throw new ModuleDisabledException(Module::Loyalty);
        }
        if (! $this->modules->enabled(Module::Vouchers, $restaurant)) {
            throw new ModuleDisabledException(Module::Vouchers);
        }
        $card = $this->ledger->scan($actor, $code, $allowNumber);
        if (! OneCard::usable($card)) {
            throw new LoyaltyCardBlockedException;
        }

        return $card;
    }
}
