<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Requests\Loyalty\EarnRequest;
use App\Http\Requests\Loyalty\RedeemRequest;
use App\Http\Resources\LoyaltyCardResource;
use App\Http\Resources\LoyaltyEventResource;
use App\Http\Resources\OneCardResource;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Loyalty\LoyaltyLedger;
use App\Services\Loyalty\OneCardService;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * At the till: the guest shows their card's QR, staff look it up, give stamps or points, or redeem a reward.
 * Every write carries the scanned code again, so nothing is booked on a card that is not present. With one card for
 * everything on, the answers also carry all the guest's programs and the money on the card (`one_card`).
 */
final class LoyaltyScanController extends Controller
{
    public function __construct(
        private readonly LoyaltyLedger $ledger,
        private readonly LoyaltyCardService $cards,
        private readonly OneCardService $oneCard,
    ) {}

    public function scan(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:100']]);
        $actor = Actor::fromRequest($request);
        $card = $this->ledger->scan($actor, $request->string('code')->toString(), allowNumber: true);
        // One card for everything: the guest is in every open program, so staff can stamp any of them here.
        $this->cards->joinAllPrograms($actor, $card, 'one_card_scan');

        return response()->json([
            'data' => LoyaltyCardResource::make($card)->resolve(),
            'one_card' => OneCardResource::view($this->oneCard->staffView($card)),
        ]);
    }

    public function earn(EarnRequest $request): JsonResponse
    {
        $event = $this->ledger->earn(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->filled('count') ? $request->integer('count') : null,
            $request->filled('spend') ? $request->integer('spend') : null,
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
            $request->filled('program_id') ? $request->string('program_id')->toString() : null,
        );

        return $this->answer($event, $request);
    }

    public function redeem(RedeemRequest $request): JsonResponse
    {
        $event = $this->ledger->redeem(
            Actor::fromRequest($request),
            $request->string('code')->toString(),
            $request->string('reward_id')->toString(),
            (string) $request->attributes->get(RequireIdempotencyKey::ATTRIBUTE),
            $request->filled('program_id') ? $request->string('program_id')->toString() : null,
        );

        return $this->answer($event, $request);
    }

    private function answer(LoyaltyEvent $event, Request $request): JsonResponse
    {
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->with(['program.rewards', 'customer'])->findOrFail($event->card_id);
        // The scanned card (another program's card may have been booked through it).
        $scanned = $this->ledger->scan(Actor::fromRequest($request), $request->string('code')->toString(), allowNumber: true);

        return response()->json([
            'data' => LoyaltyEventResource::make($event)->resolve(),
            'card' => LoyaltyCardResource::make($card)->resolve(),
            'one_card' => OneCardResource::view($this->oneCard->staffView($scanned)),
        ]);
    }
}
