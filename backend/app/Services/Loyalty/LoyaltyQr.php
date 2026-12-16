<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use SensitiveParameter;

/**
 * The QR of a loyalty card: "GCPL1." + base64url(32 random bytes). The prefix differs from a voucher's ("GCPV1."),
 * so a loyalty card can never be taken for a voucher, nor a voucher for a loyalty card. Only the SHA-256 hash finds
 * the card; the payload itself is kept encrypted to rebuild the guest's card page and Wallet pass.
 */
final class LoyaltyQr
{
    public const PREFIX = 'GCPL1.';

    private const SECRET_BYTES = 32;

    /** @return array{payload: string, hash: string} */
    public static function generate(): array
    {
        $secret = random_bytes(self::SECRET_BYTES);

        return [
            'payload' => self::PREFIX.self::encode($secret),
            'hash' => hash('sha256', $secret),
        ];
    }

    /** The hash under which a scanned payload's card is stored, or null when the text is not a loyalty QR. */
    public static function hashOf(#[SensitiveParameter] string $payload): ?string
    {
        if (preg_match('/^'.preg_quote(self::PREFIX, '/').'([A-Za-z0-9_-]{43})$/', trim($payload), $m) !== 1) {
            return null;
        }
        $secret = base64_decode(strtr($m[1], '-_', '+/').'=', true);
        if ($secret === false || strlen($secret) !== self::SECRET_BYTES) {
            return null;
        }

        return hash('sha256', $secret);
    }

    /** A random token for the guest's own card link (not the QR: the link can be replaced without a new QR). */
    public static function viewToken(): string
    {
        return self::encode(random_bytes(self::SECRET_BYTES));
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
