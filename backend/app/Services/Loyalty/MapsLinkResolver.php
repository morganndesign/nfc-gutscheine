<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Coordinates from a Google Maps link, for the restaurant's place on the loyalty Wallet card. The share button of
 * Google Maps gives a short link (maps.app.goo.gl/…) that only says where it is after its redirects, which a browser
 * page cannot follow; the server follows them, but only across Google's own Maps hosts (never an arbitrary URL).
 */
final class MapsLinkResolver
{
    private const MAX_REDIRECTS = 5;

    /** @return array{lat: float, lng: float}|null */
    public function resolve(string $url): ?array
    {
        $url = trim($url);
        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            if (! self::allowed($url)) {
                return null;
            }
            $found = self::coordinates(rawurldecode($url));
            if ($found !== null) {
                return $found;
            }
            try {
                $response = Http::withoutRedirecting()->timeout(8)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; GiftCardPro)', 'Accept-Language' => 'en'])
                    ->get($url);
            } catch (Throwable) {
                return null;
            }
            $next = $response->header('Location');
            if (! $response->redirect() || $next === '') {
                // The last page: Google puts the place's coordinates into its preview links.
                return self::coordinates(rawurldecode(substr($response->body(), 0, 500_000)));
            }
            $url = str_starts_with($next, '/') ? self::origin($url).$next : $next;
        }

        return null;
    }

    /** @return array{lat: float, lng: float}|null */
    public static function coordinates(string $text): ?array
    {
        $patterns = [
            '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',
            '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',
            '/[?&](?:q|query|ll|center|destination)=(-?\d{1,2}\.\d+)(?:,|%2C)\s*(-?\d{1,3}\.\d+)/i',
            '/center=(-?\d{1,2}\.\d+)%2C(-?\d{1,3}\.\d+)/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) === 1) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
                if (abs($lat) <= 90 && abs($lng) <= 180 && ($lat !== 0.0 || $lng !== 0.0)) {
                    return ['lat' => round($lat, 6), 'lng' => round($lng, 6)];
                }
            }
        }

        return null;
    }

    private static function allowed(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));

        return in_array($host, ['maps.app.goo.gl', 'goo.gl', 'maps.google.com', 'www.google.com', 'google.com', 'consent.google.com'], true)
            || preg_match('/^(www\.|maps\.)?google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host) === 1;
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url);

        return 'https://'.(is_array($parts) ? (string) ($parts['host'] ?? '') : '');
    }
}
