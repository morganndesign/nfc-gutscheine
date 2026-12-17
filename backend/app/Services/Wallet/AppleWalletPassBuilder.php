<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyProgramType;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Restaurant;
use App\Models\RestaurantLogo;
use RuntimeException;
use ZipArchive;

/**
 * A loyalty card as an Apple Wallet pass (.pkpass): pass.json with the card's QR (the same one the till scans), the
 * pictures, manifest.json (SHA-1 of every file) and a detached PKCS#7 signature of the manifest made with the Pass
 * Type ID certificate. The pass names the update service, so Wallet fetches a new version after every booking.
 */
final class AppleWalletPassBuilder
{
    public function __construct(private readonly AppleWalletCredentials $credentials) {}

    public function build(LoyaltyCard $card): string
    {
        /** @var LoyaltyProgram $program */
        $program = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->findOrFail($card->program_id);
        /** @var Restaurant $restaurant */
        $restaurant = Restaurant::query()->findOrFail($card->restaurant_id);
        $locale = in_array(substr((string) $restaurant->locale, 0, 2), ['de', 'en', 'bs'], true) ? substr((string) $restaurant->locale, 0, 2) : 'de';

        $files = ['pass.json' => (string) json_encode($this->passJson($card, $program, $restaurant, $locale), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        $files['icon.png'] = WalletImages::icon($program->color, 29);
        $files['icon@2x.png'] = WalletImages::icon($program->color, 58);
        $files['icon@3x.png'] = WalletImages::icon($program->color, 87);
        $logo = RestaurantLogo::query()->whereKey($restaurant->getKey())->first();
        $logoPng = $logo === null ? false : base64_decode($logo->data, true);
        if (is_string($logoPng)) {
            $one = WalletImages::logo($logoPng, 160, 50);
            $two = WalletImages::logo($logoPng, 320, 100);
            if ($one !== null && $two !== null) {
                $files['logo.png'] = $one;
                $files['logo@2x.png'] = $two;
            }
        }
        if ($program->type === LoyaltyProgramType::Stamps) {
            $required = (int) $program->stamps_required;
            $collected = min($card->balance, $required);
            $files['strip.png'] = WalletImages::stamps($program->color, $required, $collected, 375, 123);
            $files['strip@2x.png'] = WalletImages::stamps($program->color, $required, $collected, 750, 246);
        }

        $manifest = (string) json_encode(array_map(static fn (string $bytes): string => sha1($bytes), $files), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $files['manifest.json'] = $manifest;
        $files['signature'] = $this->sign($manifest);

        return $this->zip($files);
    }

    /** @return array<string, mixed> */
    private function passJson(LoyaltyCard $card, LoyaltyProgram $program, Restaurant $restaurant, string $locale): array
    {
        $t = static fn (string $key, int|string ...$replace): string => self::text($locale, $key, $replace);
        $stamps = $program->type === LoyaltyProgramType::Stamps;
        $required = (int) $program->stamps_required;
        $rewards = $program->rewards->where('active', true)->sortBy('cost')->values();
        /** @var LoyaltyReward|null $next */
        $next = $rewards->first(static fn (LoyaltyReward $r): bool => $r->cost > $card->balance) ?? $rewards->last();
        $firstName = (string) $card->customer()->withoutGlobalScopes()->value('first_name');
        $unit = $t($stamps ? 'stamps' : 'points');

        $header = [[
            'key' => 'balance',
            'label' => $unit,
            'value' => $stamps ? $card->balance.' / '.$required : $card->balance,
            'changeMessage' => $t('changed', unit: $unit).' %@',
            'textAlignment' => 'PKTextAlignmentRight',
        ]];
        $secondary = [];
        if ($firstName !== '') {
            $secondary[] = ['key' => 'member', 'label' => $t('member'), 'value' => $firstName];
        }
        if ($next !== null) {
            $secondary[] = $card->balance >= $next->cost
                ? ['key' => 'reward', 'label' => $t('ready'), 'value' => $next->name, 'changeMessage' => $t('ready_message').' %@']
                : ['key' => 'reward', 'label' => $t('next_reward', count: $next->cost - $card->balance, unit: $unit), 'value' => $next->name];
        }

        // The restaurant's latest message. Always on the pass (Wallet only notifies about a field it already
        // knows), so the first message after the download also arrives on the lock screen.
        $back = [[
            'key' => 'message',
            'label' => $t('news'),
            'value' => $card->message !== null && $card->message !== '' ? $card->message : $t('no_news'),
            'changeMessage' => '%@',
        ]];
        if ($rewards->isNotEmpty()) {
            $back[] = [
                'key' => 'rewards',
                'label' => $t('rewards'),
                'value' => $rewards->map(static fn (LoyaltyReward $r): string => $r->name.' – '.$r->cost.' '.$unit)->implode("\n"),
            ];
        }
        $back[] = ['key' => 'how', 'label' => $t('how_label'), 'value' => $t('how')];
        if ($program->terms !== null && $program->terms !== '') {
            $back[] = ['key' => 'terms', 'label' => $t('terms'), 'value' => $program->terms];
        }
        if ($restaurant->website !== null && $restaurant->website !== '') {
            $back[] = ['key' => 'website', 'label' => $restaurant->name, 'value' => $restaurant->website];
        }

        $foreground = WalletImages::foreground($program->color);
        $barcode = [
            'format' => 'PKBarcodeFormatQR',
            'message' => $card->qr_secret,
            'messageEncoding' => 'iso-8859-1',
            'altText' => $card->number,
        ];

        $pass = [
            'formatVersion' => 1,
            'passTypeIdentifier' => $this->credentials->passTypeId(),
            'teamIdentifier' => $this->credentials->teamId(),
            'serialNumber' => $card->getKey(),
            'authenticationToken' => $this->credentials->authenticationToken($card),
            'webServiceURL' => rtrim((string) config('app.url'), '/').'/api/v1/wallet',
            'organizationName' => $restaurant->name,
            'description' => $program->name,
            'logoText' => $restaurant->name,
            'backgroundColor' => self::css($program->color),
            'foregroundColor' => self::css($foreground),
            'labelColor' => self::css($foreground),
            'barcodes' => [$barcode],
            'barcode' => $barcode,
            'storeCard' => [
                'headerFields' => $header,
                'primaryFields' => $stamps ? [] : [['key' => 'points', 'label' => $unit, 'value' => $card->balance]],
                'secondaryFields' => $secondary,
                'auxiliaryFields' => [['key' => 'number', 'label' => $t('number'), 'value' => $card->number]],
                'backFields' => $back,
            ],
            'sharingProhibited' => true,
        ];
        if ($program->location_lat !== null && $program->location_lng !== null) {
            $pass['locations'] = [[
                'latitude' => (float) $program->location_lat,
                'longitude' => (float) $program->location_lng,
                'relevantText' => $program->location_text !== null && $program->location_text !== '' ? $program->location_text : $t('nearby', name: $restaurant->name),
            ]];
        }
        if ($card->status === LoyaltyCardStatus::Blocked || ! $program->isActive()) {
            $pass['voided'] = true;
        }

        return $pass;
    }

    /** @param  array<int|string, int|string>  $replace */
    public static function text(string $locale, string $key, array $replace = []): string
    {
        $named = [];
        foreach ($replace as $name => $value) {
            $named[(string) $name] = $value;
        }
        $text = __('loyalty.wallet.'.$key, $named, $locale);

        return is_string($text) ? $text : $key;
    }

    private static function css(string $hex): string
    {
        [$r, $g, $b] = WalletImages::rgb($hex);

        return "rgb({$r}, {$g}, {$b})";
    }

    /** Detached PKCS#7 (DER) of the manifest, with Apple's WWDR intermediate in the chain. */
    private function sign(string $manifest): string
    {
        $signer = $this->credentials->signer();
        $dir = sys_get_temp_dir().'/pkpass-'.bin2hex(random_bytes(8));
        if (! mkdir($dir, 0700)) {
            throw new RuntimeException('No temporary directory for the pass signature.');
        }
        try {
            file_put_contents("{$dir}/manifest.json", $manifest);
            file_put_contents("{$dir}/wwdr.pem", $this->credentials->wwdr());
            $ok = openssl_pkcs7_sign(
                "{$dir}/manifest.json",
                "{$dir}/signature",
                $signer['cert'],
                $signer['key'],
                [],
                PKCS7_BINARY | PKCS7_DETACHED,
                "{$dir}/wwdr.pem",
            );
            if (! $ok) {
                throw new RuntimeException('The pass could not be signed: '.(string) openssl_error_string());
            }
            $smime = (string) file_get_contents("{$dir}/signature");
        } finally {
            foreach (['manifest.json', 'signature', 'wwdr.pem'] as $name) {
                @unlink("{$dir}/{$name}");
            }
            @rmdir($dir);
        }

        // S/MIME → the base64 part with the signature → DER.
        if (preg_match('/filename="?smime\.p7s"?\s*\R\R(.+?)\R\R/s', $smime, $m) !== 1) {
            throw new RuntimeException('Unexpected signature format.');
        }
        $der = base64_decode((string) preg_replace('/\s+/', '', $m[1]), true);
        if ($der === false || $der === '') {
            throw new RuntimeException('Unexpected signature format.');
        }

        return $der;
    }

    /** @param  array<string, string>  $files */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pkpass');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the pass.');
        }
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The pass could not be packed.');
            }
            foreach ($files as $name => $bytes) {
                $zip->addFromString($name, $bytes);
            }
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
