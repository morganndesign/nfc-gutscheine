<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\Restaurant;
use App\Services\Wallet\GoogleWalletCredentials;
use App\Services\Wallet\GoogleWalletPassBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Writes the current state of loyalty cards (and, for a program change, the program's class) to Google Wallet;
 * Google then updates the card on the guest's phone. Cards whose object Google does not know yet (link opened but
 * never saved) answer 404 and are skipped.
 */
final class UpdateGoogleWalletObjects implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param  list<string>  $cardIds */
    public function __construct(public readonly array $cardIds, public readonly ?string $programId = null) {}

    public function handle(GoogleWalletCredentials $credentials, GoogleWalletPassBuilder $builder): void
    {
        if (! $credentials->configured()) {
            return;
        }
        $api = rtrim((string) config('giftcard.wallet.google.api'), '/');
        $token = $credentials->accessToken();

        if ($this->programId !== null) {
            $program = LoyaltyProgram::query()->withoutGlobalScopes()->find($this->programId);
            $restaurant = $program === null ? null : Restaurant::query()->find($program->restaurant_id);
            if ($program !== null && $restaurant !== null) {
                $class = $builder->loyaltyClass($program, $restaurant);
                $this->put($token, "{$api}/loyaltyClass/".rawurlencode((string) $class['id']), $class);
            }
        }

        $cards = LoyaltyCard::query()->withoutGlobalScopes()->whereIn('id', $this->cardIds)->whereNotNull('google_wallet_at')->get();
        foreach ($cards as $card) {
            $object = $builder->loyaltyObject($card);
            $this->put($token, "{$api}/loyaltyObject/".rawurlencode((string) $object['id']), $object);
        }
    }

    /** @param  array<string, mixed>  $body */
    private function put(string $token, string $url, array $body): void
    {
        $response = Http::withToken($token)->acceptJson()->timeout(15)->put($url, $body);
        if ($response->status() === 404 || $response->successful()) {
            return;
        }
        Log::warning('Google Wallet update failed', ['status' => $response->status(), 'reason' => substr($response->body(), 0, 300)]);
        if ($response->serverError() || $response->status() === 429) {
            $response->throw();
        }
    }
}
