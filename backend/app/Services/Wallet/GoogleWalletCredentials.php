<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Wallet: the issuer id and the service account that signs "Add to Google Wallet" links (RS256 JWT) and
 * calls the Wallet REST API with an OAuth access token (JWT bearer grant, scope wallet_object.issuer).
 */
final class GoogleWalletCredentials
{
    private const SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    /** @var array{client_email: string, private_key: string}|null */
    private ?array $account = null;

    public function configured(): bool
    {
        return $this->issuerId() !== '' && trim((string) config('giftcard.wallet.google.service_account')) !== '';
    }

    public function issuerId(): string
    {
        return trim((string) config('giftcard.wallet.google.issuer_id'));
    }

    public function clientEmail(): string
    {
        return $this->account()['client_email'];
    }

    /**
     * A JWT signed with the service account's key.
     *
     * @param  array<string, mixed>  $claims
     */
    public function jwt(array $claims): string
    {
        $segments = [
            self::base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)),
            self::base64url((string) json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        ];
        $signature = '';
        if (! openssl_sign(implode('.', $segments), $signature, $this->account()['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('GOOGLE_WALLET_SERVICE_ACCOUNT: the private key cannot sign.');
        }
        $segments[] = self::base64url((string) $signature);

        return implode('.', $segments);
    }

    /** An OAuth access token for the Wallet REST API, kept for 50 minutes (Google's last 60). */
    public function accessToken(): string
    {
        $cacheKey = 'google-wallet-token:'.sha1($this->clientEmail());

        /** @var string */
        return Cache::remember($cacheKey, 3000, function (): string {
            $now = time();
            $response = Http::asForm()->timeout(10)->post((string) config('giftcard.wallet.google.token_url'), [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->jwt([
                    'iss' => $this->clientEmail(),
                    'scope' => self::SCOPE,
                    'aud' => (string) config('giftcard.wallet.google.token_url'),
                    'iat' => $now,
                    'exp' => $now + 3600,
                ]),
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token) || $token === '') {
                throw new RuntimeException('Google Wallet: no access token ('.$response->status().' '.substr($response->body(), 0, 200).')');
            }

            return $token;
        });
    }

    /** @return array{client_email: string, private_key: string} */
    private function account(): array
    {
        if ($this->account !== null) {
            return $this->account;
        }
        $raw = trim((string) config('giftcard.wallet.google.service_account'));
        if (! str_starts_with($raw, '{')) {
            $decoded = base64_decode((string) preg_replace('/\s+/', '', $raw), true);
            $raw = $decoded === false ? '' : $decoded;
        }
        $json = json_decode($raw, true);
        $email = is_array($json) ? ($json['client_email'] ?? null) : null;
        $key = is_array($json) ? ($json['private_key'] ?? null) : null;
        if (! is_string($email) || $email === '' || ! is_string($key) || openssl_pkey_get_private($key) === false) {
            throw new RuntimeException('GOOGLE_WALLET_SERVICE_ACCOUNT must be the service account\'s JSON key (raw or base64) with client_email and private_key.');
        }

        return $this->account = ['client_email' => $email, 'private_key' => $key];
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
