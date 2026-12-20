<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyProgramType;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Restaurant;
use App\Services\Loyalty\OneCard;
use App\Services\Loyalty\StampDates;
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
        // One card on and this card's program archived: the pass shows the guest's active program instead.
        $card = OneCard::shown($card);
        /** @var LoyaltyProgram $program */
        $program = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->findOrFail($card->program_id);
        /** @var Restaurant $restaurant */
        $restaurant = Restaurant::query()->findOrFail($card->restaurant_id);
        $locale = in_array(substr((string) $restaurant->locale, 0, 2), ['de', 'en', 'bs'], true) ? substr((string) $restaurant->locale, 0, 2) : 'de';

        $design = WalletDesign::for($program, $restaurant);
        $files = ['pass.json' => (string) json_encode($this->passJson($card, $program, $restaurant, $locale, $design), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        // The icon on the lock screen and in notifications: the restaurant's icon, else its logo, on white; the stamp
        // ring without either.
        foreach (['icon.png' => 29, 'icon@2x.png' => 58, 'icon@3x.png' => 87] as $name => $size) {
            $files[$name] = WalletImages::squareLogo($design->background, $design->icon ?? $design->logo, $size, $design->foreground, $design->icon !== null ? 1.0 : 0.84);
        }
        if ($design->logo !== null) {
            $one = WalletImages::passLogo($design->logo, 1, $design->logoScale);
            $two = WalletImages::passLogo($design->logo, 2, $design->logoScale);
            $three = WalletImages::passLogo($design->logo, 3, $design->logoScale);
            if ($one !== null && $two !== null && $three !== null) {
                $files['logo.png'] = $one;
                $files['logo@2x.png'] = $two;
                $files['logo@3x.png'] = $three;
            }
        }
        $required = $program->type === LoyaltyProgramType::Stamps ? (int) $program->stamps_required : null;
        $collected = $required === null ? 0 : min($card->balance, $required);
        $dates = StampDates::labels($card, $collected, (string) $restaurant->timezone);
        foreach (['strip.png' => 1, 'strip@2x.png' => 2, 'strip@3x.png' => 3] as $name => $scale) {
            $strip = WalletImages::strip($design, $required, $collected, 375 * $scale, 123 * $scale, $dates);
            if ($strip !== null) {
                $files[$name] = $strip;
            }
        }

        $manifest = (string) json_encode(array_map(static fn (string $bytes): string => sha1($bytes), $files), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $files['manifest.json'] = $manifest;
        $files['signature'] = $this->sign($manifest);

        return $this->zip($files);
    }

    /** @return array<string, mixed> */
    private function passJson(LoyaltyCard $card, LoyaltyProgram $program, Restaurant $restaurant, string $locale, WalletDesign $design): array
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

        // One card for everything: the money in the header, the guest's other programs below (the first two on the
        // front, all of them on the back). Off, the pass stays exactly as it was.
        $auxiliary = [['key' => 'number', 'label' => $t('number'), 'value' => $card->number]];
        $everything = OneCardPass::for($card, $restaurant, $locale);
        if ($everything !== null) {
            if ($everything->money !== null) {
                // The program's own count moves from the header to the first line (points already show big).
                $reward = $next !== null ? end($secondary) : false;
                $secondary = array_values(array_filter([
                    $stamps ? ['key' => 'balance', 'label' => $unit, 'value' => $header[0]['value'], 'changeMessage' => $header[0]['changeMessage']] : null,
                    $reward !== false ? $reward : null,
                ]));
                $header = [[
                    'key' => 'money',
                    'label' => $t('money'),
                    'value' => $everything->money,
                    'changeMessage' => $t('money_changed').' %@',
                    'textAlignment' => 'PKTextAlignmentRight',
                ]];
            }
            if ($everything->programs !== []) {
                $auxiliary = [];
                foreach (array_slice($everything->programs, 0, 4 - count($secondary)) as $i => $other) {
                    $auxiliary[] = ['key' => 'program'.$i, 'label' => $other['name'], 'value' => $other['progress'], 'changeMessage' => $other['name'].': %@'];
                }
            }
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
        if ($everything !== null && $everything->mainNumber !== null) {
            // An older pass of another program: the guest's main card shows the same, so this one can go.
            array_unshift($back, ['key' => 'duplicate', 'label' => $t('duplicate_label'), 'value' => $t('duplicate', number: $everything->mainNumber)]);
        }
        if ($everything !== null && $everything->programs !== []) {
            $back[] = ['key' => 'programs', 'label' => $t('programs'), 'value' => implode("\n", array_map(static fn (array $o): string => $o['name'].': '.$o['progress'], $everything->programs))];
            $back[] = ['key' => 'number', 'label' => $t('number'), 'value' => $card->number];
        }
        $back[] = ['key' => 'how', 'label' => $t('how_label'), 'value' => $everything !== null ? $t('one_card_how') : $t('how')];
        if ($program->terms !== null && $program->terms !== '') {
            $back[] = ['key' => 'terms', 'label' => $t('terms'), 'value' => $program->terms];
        }
        array_push($back, ...self::infoFields($program, $restaurant, $t));

        $foreground = $design->foreground;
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
            'backgroundColor' => self::css($design->background),
            'foregroundColor' => self::css($foreground),
            'labelColor' => self::css($foreground),
            'barcodes' => [$barcode],
            'barcode' => $barcode,
            'storeCard' => [
                'headerFields' => $header,
                'primaryFields' => $stamps ? [] : [['key' => 'points', 'label' => $unit, 'value' => $card->balance]],
                'secondaryFields' => $secondary,
                'auxiliaryFields' => $auxiliary,
                'backFields' => $back,
            ],
            'sharingProhibited' => true,
        ];
        // The restaurant's name next to the logo, unless the restaurant turned it off (a logo that already says it).
        if ($design->showName || $design->logo === null) {
            $pass['logoText'] = $restaurant->name;
        }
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

    /**
     * The restaurant's info on the back of the pass, as tappable links where Wallet allows them (attributedValue
     * takes only <a href>). The website falls back to the restaurant's own.
     *
     * @param  callable(string): string  $t
     * @return list<array<string, string>>
     */
    private static function infoFields(LoyaltyProgram $program, Restaurant $restaurant, callable $t): array
    {
        $link = static fn (string $href, string $text): string => '<a href="'.htmlspecialchars($href, ENT_QUOTES).'">'.htmlspecialchars($text, ENT_QUOTES).'</a>';
        $fields = [];
        if ($program->info_reservation_url !== null) {
            $fields[] = ['key' => 'reservation', 'label' => $t('reservation'), 'value' => $program->info_reservation_url, 'attributedValue' => $link($program->info_reservation_url, $t('reservation_link'))];
        }
        if ($program->info_phone !== null) {
            $fields[] = ['key' => 'phone', 'label' => $t('phone'), 'value' => $program->info_phone, 'attributedValue' => $link(self::tel($program->info_phone), $program->info_phone)];
        }
        if ($program->info_email !== null) {
            $fields[] = ['key' => 'email', 'label' => $t('email'), 'value' => $program->info_email, 'attributedValue' => $link('mailto:'.$program->info_email, $program->info_email)];
        }
        if ($program->info_hours !== null) {
            $fields[] = ['key' => 'hours', 'label' => $t('hours'), 'value' => $program->info_hours];
        }
        if ($program->info_address !== null) {
            $fields[] = ['key' => 'address', 'label' => $t('address'), 'value' => $program->info_address];
        }
        $website = $program->info_website ?? (is_string($restaurant->website) && str_starts_with($restaurant->website, 'http') ? $restaurant->website : null);
        if ($website !== null) {
            $fields[] = ['key' => 'website', 'label' => $t('website'), 'value' => $website, 'attributedValue' => $link($website, self::host($website))];
        }
        foreach (self::links($program) as $key => $url) {
            $fields[] = ['key' => $key, 'label' => $t($key), 'value' => $url, 'attributedValue' => $link($url, $t($key.'_link'))];
        }
        if ($program->info_privacy_url !== null) {
            $fields[] = ['key' => 'privacy', 'label' => $t('privacy'), 'value' => $program->info_privacy_url, 'attributedValue' => $link($program->info_privacy_url, $t('privacy_link'))];
        }

        return $fields;
    }

    /**
     * The program's guest links that are set (menu, Google review, social media), keyed menu, review, instagram,
     * facebook, tiktok: the keys are also the labels' translation keys.
     *
     * @return array<string, string>
     */
    public static function links(LoyaltyProgram $program): array
    {
        $links = [];
        foreach (LoyaltyProgram::LINKS as $column) {
            $url = $program->getAttribute($column);
            if (is_string($url) && $url !== '') {
                $links[str_replace(['info_', '_url'], '', $column)] = $url;
            }
        }

        return $links;
    }

    /** "+43 1 234 56-7" → "tel:+431234567" without the spaces and punctuation. */
    public static function tel(string $phone): string
    {
        return 'tel:'.(string) preg_replace('/[^0-9+]/', '', $phone);
    }

    /** "https://www.example.at/path" → "www.example.at". */
    public static function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : $url;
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
