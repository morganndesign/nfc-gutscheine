<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Wallet;

use App\Enums\Module;
use App\Enums\RestaurantStatus;
use App\Http\Controllers\Controller;
use App\Models\LoyaltyCard;
use App\Models\Restaurant;
use App\Models\WalletRegistration;
use App\Services\Loyalty\LoyaltyCardService;
use App\Services\Modules\ModuleService;
use App\Services\Wallet\AppleWalletCredentials;
use App\Services\Wallet\AppleWalletPassBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Apple Wallet for loyalty cards: the guest's download (from the card page, with the card link's token) and the
 * PassKit web service that Wallet itself calls (register, unregister, what changed, latest pass, log), as Apple
 * specifies it. Wallet authenticates with "ApplePass <authenticationToken>" from the pass.
 */
final class AppleWalletController extends Controller
{
    public function __construct(
        private readonly AppleWalletCredentials $credentials,
        private readonly AppleWalletPassBuilder $passes,
        private readonly LoyaltyCardService $cards,
        private readonly ModuleService $modules,
    ) {}

    /** The guest's card page asks for a download link: valid five minutes, the card link's token never in a URL. */
    public function link(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:100']]);
        $card = $this->cards->findByViewToken($request->string('token')->toString());
        abort_if($card === null || ! $this->available($card), 404);

        $url = URL::temporarySignedRoute('wallet.apple.download', Carbon::now()->addMinutes(5), ['card' => $card->getKey()], absolute: false);

        return response()->json(['data' => ['url' => $url]])->header('Cache-Control', 'no-store');
    }

    public function download(string $card): Response
    {
        $model = $this->card($card);
        abort_if($model === null || ! $this->available($model), 404);

        return $this->pkpass($model, 'attachment');
    }

    public function register(Request $request, string $deviceLibraryId, string $passType, string $serial): Response
    {
        $card = $this->authorised($request, $passType, $serial);
        $request->validate(['pushToken' => ['required', 'string', 'max:255', 'regex:/^[0-9a-fA-F]+$/']]);
        abort_unless(preg_match('/^[A-Za-z0-9._-]{1,128}$/', $deviceLibraryId) === 1, 400);

        $registration = WalletRegistration::query()->firstOrNew(['device_library_id' => $deviceLibraryId, 'card_id' => $card->getKey()]);
        $new = ! $registration->exists;
        $registration->forceFill([
            'restaurant_id' => $card->restaurant_id,
            'push_token' => $request->string('pushToken')->toString(),
        ])->save();

        return response('', $new ? 201 : 200);
    }

    public function unregister(Request $request, string $deviceLibraryId, string $passType, string $serial): Response
    {
        $card = $this->authorised($request, $passType, $serial);
        WalletRegistration::query()->where('device_library_id', $deviceLibraryId)->where('card_id', $card->getKey())->delete();

        return response('', 200);
    }

    /** Which of this iPhone's cards changed since Wallet last asked (the tag is a Unix time we gave it). */
    public function updated(Request $request, string $deviceLibraryId, string $passType): Response|JsonResponse
    {
        abort_unless($passType === $this->credentials->passTypeId() && $this->credentials->configured(), 404);
        $since = $request->query('passesUpdatedSince');
        $query = LoyaltyCard::query()->withoutGlobalScopes()
            ->whereIn('id', WalletRegistration::query()->where('device_library_id', $deviceLibraryId)->select('card_id'));
        if (is_string($since) && ctype_digit($since)) {
            $query->where('updated_at', '>', Carbon::createFromTimestamp((int) $since));
        }
        $cards = $query->get(['id', 'updated_at']);
        if ($cards->isEmpty()) {
            return response('', 204);
        }

        return response()->json([
            'serialNumbers' => $cards->pluck('id')->map(static fn (mixed $id): string => (string) $id)->values()->all(),
            'lastUpdated' => (string) $cards->max(static fn (LoyaltyCard $c): int => $c->updated_at->getTimestamp()),
        ]);
    }

    public function latest(Request $request, string $passType, string $serial): Response
    {
        $card = $this->authorised($request, $passType, $serial);
        $since = $request->headers->get('If-Modified-Since');
        if ($since !== null && strtotime($since) !== false && $card->updated_at->getTimestamp() <= strtotime($since)) {
            return response('', 304);
        }

        return $this->pkpass($card, 'inline');
    }

    public function log(Request $request): Response
    {
        $logs = $request->input('logs');
        if (is_array($logs)) {
            foreach (array_slice($logs, 0, 20) as $line) {
                Log::info('Apple Wallet: '.substr(is_string($line) ? $line : '', 0, 500));
            }
        }

        return response('', 200);
    }

    private function pkpass(LoyaltyCard $card, string $disposition): Response
    {
        return response($this->passes->build($card), 200, [
            'Content-Type' => 'application/vnd.apple.pkpass',
            'Content-Disposition' => $disposition.'; filename="'.$card->number.'.pkpass"',
            'Last-Modified' => $card->updated_at->toRfc7231String(),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The card a Wallet request names, if its pass type and token are right; 401 otherwise, as Apple expects. */
    private function authorised(Request $request, string $passType, string $serial): LoyaltyCard
    {
        $card = $passType === $this->credentials->passTypeId() && $this->credentials->configured() ? $this->card($serial) : null;
        $header = (string) $request->headers->get('Authorization', '');
        $token = str_starts_with($header, 'ApplePass ') ? substr($header, 10) : '';
        if ($card === null || ! hash_equals($this->credentials->authenticationToken($card), $token)) {
            abort(401);
        }
        abort_unless($this->available($card, allowInactive: true), 404);

        return $card;
    }

    private function card(string $id): ?LoyaltyCard
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $id) !== 1) {
            return null;
        }

        /** @var LoyaltyCard|null */
        return LoyaltyCard::query()->withoutGlobalScopes()->find($id);
    }

    /**
     * Wallet is offered while it is set up, the restaurant is active and has loyalty on. Updates to passes already
     * in Wallet keep working for blocked cards and archived programs, so the pass can show it is void.
     */
    private function available(LoyaltyCard $card, bool $allowInactive = false): bool
    {
        if (! $this->credentials->configured()) {
            return false;
        }
        $restaurant = Restaurant::query()->with('settings')->find($card->restaurant_id);
        if ($restaurant === null || $restaurant->status !== RestaurantStatus::Active || ! $this->modules->enabled(Module::Loyalty, $restaurant)) {
            return $allowInactive && $restaurant !== null;
        }

        return true;
    }
}
