<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Data\PaymentData;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Requests\Loyalty\OneCardAddVoucherRequest;
use App\Http\Requests\Loyalty\OneCardPayRequest;
use App\Http\Requests\Loyalty\OneCardTopUpRequest;
use App\Http\Resources\OneCardResource;
use App\Http\Resources\RestaurantSettingsResource;
use App\Models\LoyaltyCard;
use App\Services\Audit\AuditLogger;
use App\Services\Loyalty\LoyaltyLedger;
use App\Services\Loyalty\OneCardService;
use App\Services\Wallet\WalletUpdates;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One card for everything (decision 2026-12-18, a trial): the restaurant's switch, and money on the guest's card at
 * the till (top up, pay, add a printed gift voucher). Every answer carries the card as staff see it again.
 */
final class OneCardController extends Controller
{
    public function __construct(
        private readonly OneCardService $oneCard,
        private readonly LoyaltyLedger $ledger,
    ) {}

    /** The owner switches it on or off. Off, cards work exactly as before; nothing is deleted either way. */
    public function setting(Request $request, AuditLogger $audit): RestaurantSettingsResource
    {
        $request->validate(['enabled' => ['required', 'boolean:strict']]);
        $settings = $this->tenant()->require()->settings;
        $old = (bool) $settings->one_card;
        $settings->one_card = $request->boolean('enabled');
        $settings->save();
        if ($old !== $settings->one_card) {
            $audit->log('settings.one_card', Actor::fromRequest($request), $settings, ['one_card' => $old], ['one_card' => $settings->one_card]);
            // Every pass in the guests' phones changes look (combined, or back to one program each).
            LoyaltyCard::query()->select('id')->chunkById(200, static function ($cards): void {
                WalletUpdates::cardsChanged(array_values($cards->map(static fn (LoyaltyCard $c): string => (string) $c->getKey())->all()));
            });
        }

        return RestaurantSettingsResource::make($settings);
    }

    public function topUp(OneCardTopUpRequest $request): JsonResponse
    {
        /** @var array{method: string, reference?: string|null, reason?: string|null} $payment */
        $payment = $request->validated('payment');
        $result = $this->oneCard->topUp(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->integer('amount'),
            PaymentData::fromArray($payment),
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
        );

        return $this->answer($request, ['amount' => $result['transaction']->amount, 'replayed' => $result['replayed']], $result['replayed'] ? 200 : 201);
    }

    public function pay(OneCardPayRequest $request): JsonResponse
    {
        $result = $this->oneCard->pay(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->integer('amount'),
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
        );

        return $this->answer($request, ['paid' => $result['paid'], 'bookings' => count($result['transactions'])], 201);
    }

    public function addVoucher(OneCardAddVoucherRequest $request): JsonResponse
    {
        $voucher = $this->oneCard->addVoucher(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->string('voucher_code')->toString(),
        );

        return $this->answer($request, ['voucher_number' => $voucher->voucher_number, 'balance' => $voucher->balance], 201);
    }

    /** @param  array<string, mixed>  $data */
    private function answer(Request $request, array $data, int $status): JsonResponse
    {
        // Only reached after the booking succeeded, so the typed number (allowed for a top-up) may find the card here.
        $card = $this->ledger->scan(Actor::fromRequest($request), $request->string('code')->toString(), allowNumber: true);

        return response()->json([
            'data' => $data,
            'one_card' => OneCardResource::view($this->oneCard->staffView($card)),
        ], $status);
    }
}
