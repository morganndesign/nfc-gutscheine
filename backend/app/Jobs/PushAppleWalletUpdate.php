<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WalletRegistration;
use App\Services\Wallet\AppleWalletCredentials;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells every iPhone holding these cards in Apple Wallet that a new pass is ready (an empty push on the Pass Type
 * ID's topic); Wallet then asks the update service which passes changed and fetches them. A token Apple reports
 * as gone (410) is forgotten.
 */
final class PushAppleWalletUpdate implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** @param  list<string>  $cardIds */
    public function __construct(public readonly array $cardIds) {}

    public function handle(AppleWalletCredentials $credentials): void
    {
        if (! $credentials->configured() || $this->cardIds === []) {
            return;
        }
        $registrations = WalletRegistration::query()->whereIn('card_id', $this->cardIds)->get();
        if ($registrations->isEmpty()) {
            return;
        }

        $pem = tempnam(sys_get_temp_dir(), 'apns');
        if ($pem === false) {
            return;
        }
        chmod($pem, 0600);
        file_put_contents($pem, $credentials->clientPem());
        try {
            $host = rtrim((string) config('giftcard.wallet.apple.apns_host'), '/');
            foreach ($registrations->unique('push_token') as $registration) {
                $response = Http::withOptions(['version' => 2.0, 'cert' => $pem])
                    ->withHeaders(['apns-topic' => $credentials->passTypeId()])
                    ->timeout(10)
                    ->withBody('{}', 'application/json')
                    ->post("{$host}/3/device/{$registration->push_token}");
                if ($response->status() === 410 || ($response->status() === 400 && str_contains($response->body(), 'BadDeviceToken'))) {
                    WalletRegistration::query()->where('push_token', $registration->push_token)->delete();
                } elseif (! $response->successful()) {
                    Log::warning('Apple Wallet push failed', ['status' => $response->status(), 'reason' => substr($response->body(), 0, 200)]);
                }
            }
        } finally {
            @unlink($pem);
        }
    }
}
