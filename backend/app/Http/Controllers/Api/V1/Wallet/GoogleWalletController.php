<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wallet;

use App\Enums\LoyaltyProgramType;
use App\Enums\Module;
use App\Enums\RestaurantStatus;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Restaurant;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Loyalty\OneCard;
use App\Services\Loyalty\StampDates;
use App\Services\Modules\ModuleService;
use App\Services\Wallet\GoogleWalletCredentials;
use App\Services\Wallet\GoogleWalletPassBuilder;
use App\Services\Wallet\WalletDesign;
use App\Services\Wallet\WalletImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Google Wallet for loyalty cards: the guest's "Add to Google Wallet" link (from the card page, with the card
 * link's token), and the two pictures Google fetches from us (program logo, stamp row), both behind signed URLs.
 */
final class GoogleWalletController extends Controller
{
    public function __construct(
        private readonly GoogleWalletCredentials $credentials,
        private readonly GoogleWalletPassBuilder $passes,
        private readonly LoyaltyCardService $cards,
        private readonly ModuleService $modules,
    ) {}

    public function link(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:100']]);
        $card = $this->cards->findByViewToken($request->string('token')->toString());
        abort_if($card === null || ! $this->available($card->restaurant_id), 404);

        if ($card->google_wallet_at === null) {
            $card->forceFill(['google_wallet_at' => Carbon::now()])->saveQuietly();
        }

        return response()->json(['data' => ['url' => $this->passes->saveUrl($card)]])->header('Cache-Control', 'no-store');
    }

    public function logo(string $program): Response
    {
        $model = LoyaltyProgram::query()->withoutGlobalScopes()->find($program);
        abort_if($model === null || ! $this->credentials->configured(), 404);
        $design = WalletDesign::for($model);

        return $this->png(WalletImages::squareLogo($design->background, $design->icon ?? $design->logo, 660, $design->foreground));
    }

    public function hero(string $card): Response
    {
        $model = LoyaltyCard::query()->withoutGlobalScopes()->find($card);
        $model = $model === null ? null : OneCard::shown($model);
        $program = $model === null ? null : LoyaltyProgram::query()->withoutGlobalScopes()->find($model->program_id);
        abort_if($model === null || $program === null || ! $this->credentials->configured(), 404);
        $required = $program->type === LoyaltyProgramType::Stamps ? (int) $program->stamps_required : null;
        $collected = $required === null ? 0 : min($model->balance, $required);
        $timezone = (string) (Restaurant::query()->whereKey($model->restaurant_id)->value('timezone') ?? 'Europe/Vienna');
        $png = WalletImages::strip(WalletDesign::for($program), $required, $collected, 1032, 336, StampDates::labels($model, $collected, $timezone));
        abort_if($png === null, 404);

        return $this->png($png);
    }

    private function png(string $bytes): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            // The URL changes with the picture (v=…), so it can be kept.
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function available(string $restaurantId): bool
    {
        if (! $this->credentials->configured()) {
            return false;
        }
        $restaurant = Restaurant::query()->with('settings')->find($restaurantId);

        return $restaurant !== null && $restaurant->status === RestaurantStatus::Active && $this->modules->enabled(Module::Loyalty, $restaurant);
    }
}
