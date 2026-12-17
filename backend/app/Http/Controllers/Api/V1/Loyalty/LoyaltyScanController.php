<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Requests\Loyalty\EarnRequest;
use App\Http\Requests\Loyalty\RedeemRequest;
use App\Http\Resources\LoyaltyCardResource;
use App\Http\Resources\LoyaltyEventResource;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Services\Loyalty\LoyaltyLedger;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * At the till: the guest shows their card's QR, staff look it up, give stamps or points, or redeem a reward.
 * Every write carries the scanned code again, so nothing is booked on a card that is not present.
 */
final class LoyaltyScanController extends Controller
{
    public function __construct(private readonly LoyaltyLedger $ledger) {}

    public function scan(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:100']]);
        $card = $this->ledger->scan(Actor::fromRequest($request), $request->string('code')->toString(), allowNumber: true);

        return response()->json(['data' => LoyaltyCardResource::make($card)->resolve()]);
    }

    public function earn(EarnRequest $request): JsonResponse
    {
        $event = $this->ledger->earn(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->filled('count') ? $request->integer('count') : null,
            $request->filled('spend') ? $request->integer('spend') : null,
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
        );

        return $this->answer($event);
    }

    public function redeem(RedeemRequest $request): JsonResponse
    {
        $event = $this->ledger->redeem(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->string('reward_id')->toString(),
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
        );

        return $this->answer($event);
    }

    private function answer(LoyaltyEvent $event): JsonResponse
    {
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->with(['program.rewards', 'customer'])->findOrFail($event->card_id);

        return response()->json([
            'data' => LoyaltyEventResource::make($event)->resolve(),
            'card' => LoyaltyCardResource::make($card)->resolve(),
        ]);
    }
}
