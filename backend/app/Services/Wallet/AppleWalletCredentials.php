<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Models\LoyaltyCard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The restaurant platform's Apple Wallet identity: the Pass Type ID certificate (from the server's environment) that
 * signs every pass and authenticates update pushes, and Apple's WWDR intermediate that completes the signature.
 */
final class AppleWalletCredentials
{
    /** @var array{cert: string, key: string}|null */
    private ?array $signer = null;

    public function configured(): bool
    {
        return $this->passTypeId() !== '' && $this->teamId() !== '' && (string) config('giftcard.wallet.apple.certificate') !== '';
    }

    public function passTypeId(): string
    {
        return trim((string) config('giftcard.wallet.apple.pass_type_id'));
    }

    public function teamId(): string
    {
        return trim((string) config('giftcard.wallet.apple.team_id'));
    }

    /**
     * The certificate and private key, PEM.
     *
     * @return array{cert: string, key: string}
     */
    public function signer(): array
    {
        if ($this->signer !== null) {
            return $this->signer;
        }
        $p12 = base64_decode(preg_replace('/\s+/', '', (string) config('giftcard.wallet.apple.certificate')) ?? '', true);
        $certs = [];
        if ($p12 === false || $p12 === '' || ! openssl_pkcs12_read($p12, $certs, (string) config('giftcard.wallet.apple.certificate_password'))) {
            $errors = [];
            while (($error = openssl_error_string()) !== false) {
                $errors[] = $error;
            }
            throw new RuntimeException('APPLE_PASS_CERTIFICATE cannot be read: check that it is the base64 of the .p12 and that APPLE_PASS_CERTIFICATE_PASSWORD is its password. A Keychain export needs OpenSSL\'s legacy provider (OPENSSL_CONF in the API image). OpenSSL: '.implode('; ', $errors));
        }
        $key = '';
        if (! isset($certs['cert'], $certs['pkey']) || ! openssl_pkey_export($certs['pkey'], $key)) {
            throw new RuntimeException('APPLE_PASS_CERTIFICATE holds no certificate with its private key.');
        }

        return $this->signer = ['cert' => (string) $certs['cert'], 'key' => (string) $key];
    }

    /** Apple's WWDR intermediate (G4), PEM: from the environment, or downloaded once from apple.com and kept. */
    public function wwdr(): string
    {
        $configured = trim((string) config('giftcard.wallet.apple.wwdr_certificate'));
        if ($configured !== '') {
            return str_contains($configured, 'BEGIN CERTIFICATE') ? $configured : self::pem((string) base64_decode($configured, true));
        }
        $path = 'wallet/AppleWWDRCAG4.pem';
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            return (string) $disk->get($path);
        }
        $response = Http::timeout(10)->get((string) config('giftcard.wallet.apple.wwdr_url'));
        if (! $response->successful() || openssl_x509_read(self::pem($response->body())) === false) {
            throw new RuntimeException('Apple\'s WWDR certificate could not be downloaded; set APPLE_WWDR_CERTIFICATE.');
        }
        $pem = self::pem($response->body());
        $disk->put($path, $pem);

        return $pem;
    }

    /** The secret Apple sends back as "ApplePass <token>": derived from the card, so nothing is stored. */
    public function authenticationToken(LoyaltyCard $card): string
    {
        return hash_hmac('sha256', 'apple-wallet|'.$card->getKey(), (string) config('app.key'));
    }

    /** Certificate, key and nothing else, PEM, for the TLS client certificate of the push connection. */
    public function clientPem(): string
    {
        $signer = $this->signer();

        return $signer['cert']."\n".$signer['key'];
    }

    private static function pem(string $der): string
    {
        if (str_contains($der, 'BEGIN CERTIFICATE')) {
            return $der;
        }

        return "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";
    }
}
