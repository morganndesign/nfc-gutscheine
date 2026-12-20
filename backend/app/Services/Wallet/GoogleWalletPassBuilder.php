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
use Illuminate\Support\Facades\URL;

/**
 * A loyalty card in Google Wallet: one LoyaltyClass per program (name, colour, logo) and one LoyaltyObject per card
 * (balance, the same QR the till scans, the stamp row as hero image, rewards and terms). Ids are
 * "<issuer>.program-<uuid>" and "<issuer>.card-<uuid>"; pictures are served by our API (Google fetches them).
 */
final class GoogleWalletPassBuilder
{
    public function __construct(private readonly GoogleWalletCredentials $credentials) {}

    /** The "Add to Google Wallet" link: a signed JWT carrying the class and the object. */
    public function saveUrl(LoyaltyCard $card): string
    {
        [$program, $restaurant] = $this->context($card);
        $jwt = $this->credentials->jwt([
            'iss' => $this->credentials->clientEmail(),
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [rtrim((string) config('app.url'), '/')],
            'payload' => [
                'loyaltyClasses' => [$this->loyaltyClass($program, $restaurant)],
                'loyaltyObjects' => [$this->loyaltyObject($card, $program, $restaurant)],
            ],
        ]);

        return (string) config('giftcard.wallet.google.save_url').$jwt;
    }

    public function classId(string $programId): string
    {
        return $this->credentials->issuerId().'.program-'.$programId;
    }

    public function objectId(string $cardId): string
    {
        return $this->credentials->issuerId().'.card-'.$cardId;
    }

    /** @return array<string, mixed> */
    public function loyaltyClass(LoyaltyProgram $program, Restaurant $restaurant): array
    {
        $design = WalletDesign::for($program, $restaurant);

        return [
            'id' => $this->classId((string) $program->getKey()),
            'issuerName' => $restaurant->name,
            'programName' => $program->name,
            'programLogo' => [
                'sourceUri' => ['uri' => URL::signedRoute('wallet.google.logo', ['program' => $program->getKey(), 'v' => $design->version])],
                'contentDescription' => self::description($restaurant->name),
            ],
            'hexBackgroundColor' => strtoupper($program->color),
            'reviewStatus' => 'UNDER_REVIEW',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        ];
    }

    /** @return array<string, mixed> */
    public function loyaltyObject(LoyaltyCard $card, ?LoyaltyProgram $program = null, ?Restaurant $restaurant = null): array
    {
        // A saved object keeps its class; with its program archived (one card on) it shows the guest's active one.
        $classId = $this->classId((string) $card->program_id);
        $shown = OneCard::shown($card);
        if ($shown !== $card) {
            $card = $shown;
            $program = null;
        }
        if ($program === null || $restaurant === null) {
            [$program, $restaurant] = $this->context($card);
        }
        $locale = in_array(substr((string) $restaurant->locale, 0, 2), ['de', 'en', 'bs'], true) ? substr((string) $restaurant->locale, 0, 2) : 'de';
        $t = static fn (string $key, int|string ...$replace): string => AppleWalletPassBuilder::text($locale, $key, $replace);
        $stamps = $program->type === LoyaltyProgramType::Stamps;
        $required = (int) $program->stamps_required;
        $unit = $t($stamps ? 'stamps' : 'points');
        $rewards = $program->rewards->where('active', true)->sortBy('cost')->values();
        /** @var LoyaltyReward|null $next */
        $next = $rewards->first(static fn (LoyaltyReward $r): bool => $r->cost > $card->balance) ?? $rewards->last();
        $firstName = (string) $card->customer()->withoutGlobalScopes()->value('first_name');
        $design = WalletDesign::for($program, $restaurant);

        $object = [
            'id' => $this->objectId((string) $card->getKey()),
            'classId' => $classId,
            'state' => $card->status === LoyaltyCardStatus::Blocked || ! $program->isActive() ? 'INACTIVE' : 'ACTIVE',
            'accountId' => $card->number,
            'accountName' => $firstName !== '' ? $firstName : $card->number,
            'barcode' => ['type' => 'QR_CODE', 'value' => $card->qr_secret, 'alternateText' => $card->number],
            'loyaltyPoints' => [
                'label' => $unit,
                'balance' => $stamps ? ['string' => $card->balance.' / '.$required] : ['int' => $card->balance],
            ],
            'hexBackgroundColor' => strtoupper($program->color),
            'textModulesData' => [],
        ];
        if ($next !== null) {
            $object['secondaryLoyaltyPoints'] = $card->balance >= $next->cost
                ? ['label' => $t('ready'), 'balance' => ['string' => $next->name]]
                : ['label' => $t('next_reward', count: $next->cost - $card->balance, unit: $unit), 'balance' => ['string' => $next->name]];
        }
        if ($stamps || $design->strip !== null) {
            $object['heroImage'] = [
                'sourceUri' => ['uri' => URL::signedRoute('wallet.google.hero', [
                    'card' => $card->getKey(),
                    // The stamp dates too: after a reward the same count can stand on other days.
                    'v' => ($stamps ? min($card->balance, $required).'-'.$required.'-'.substr(md5(implode(',', StampDates::labels($card, min($card->balance, $required), (string) $restaurant->timezone))), 0, 8).'-' : '').$design->version,
                ])],
                'contentDescription' => self::description($stamps ? $card->balance.' / '.$required.' '.$unit : $program->name),
            ];
        }
        // One card for everything: the money as the second number on the front (the next reward goes to the details),
        // the guest's other programs first in the details. Off, the object stays exactly as it was.
        $everything = OneCardPass::for($card, $restaurant, $locale);
        if ($everything !== null) {
            if ($everything->money !== null) {
                if (isset($object['secondaryLoyaltyPoints'])) {
                    /** @var array{label: string, balance: array{string: string}} $nextReward */
                    $nextReward = $object['secondaryLoyaltyPoints'];
                    $object['textModulesData'][] = ['id' => 'next', 'header' => $nextReward['label'], 'body' => $nextReward['balance']['string']];
                }
                $object['secondaryLoyaltyPoints'] = ['label' => $t('money'), 'balance' => ['string' => $everything->money]];
            }
            if ($everything->mainNumber !== null) {
                $object['textModulesData'][] = ['id' => 'duplicate', 'header' => $t('duplicate_label'), 'body' => $t('duplicate', number: $everything->mainNumber)];
            }
            if ($everything->programs !== []) {
                $object['textModulesData'][] = [
                    'id' => 'programs',
                    'header' => $t('programs'),
                    'body' => self::limit(implode("\n", array_map(static fn (array $o): string => $o['name'].': '.$o['progress'], $everything->programs)), 1000),
                ];
            }
        }
        if ($card->message !== null && $card->message !== '') {
            $object['textModulesData'][] = ['id' => 'message', 'header' => $t('news'), 'body' => self::limit($card->message, 1000)];
        }
        if ($rewards->isNotEmpty()) {
            $object['textModulesData'][] = [
                'id' => 'rewards',
                'header' => $t('rewards'),
                'body' => $rewards->map(static fn (LoyaltyReward $r): string => $r->name.' – '.$r->cost.' '.$unit)->implode("\n"),
            ];
        }
        $object['textModulesData'][] = ['id' => 'how', 'header' => $t('how_label'), 'body' => $everything !== null ? $t('one_card_how') : $t('how')];
        if ($program->terms !== null && $program->terms !== '') {
            $object['textModulesData'][] = ['id' => 'terms', 'header' => $t('terms'), 'body' => self::limit($program->terms, 1000)];
        }
        // The restaurant's info: hours and address as text, the rest as tappable links.
        if ($program->info_hours !== null) {
            $object['textModulesData'][] = ['id' => 'hours', 'header' => $t('hours'), 'body' => self::limit($program->info_hours, 1000)];
        }
        if ($program->info_address !== null) {
            $object['textModulesData'][] = ['id' => 'address', 'header' => $t('address'), 'body' => $program->info_address];
        }
        $links = [];
        if ($program->info_reservation_url !== null) {
            $links[] = ['id' => 'reservation', 'uri' => $program->info_reservation_url, 'description' => $t('reservation_link')];
        }
        if ($program->info_phone !== null) {
            $links[] = ['id' => 'phone', 'uri' => AppleWalletPassBuilder::tel($program->info_phone), 'description' => $t('phone').': '.$program->info_phone];
        }
        if ($program->info_email !== null) {
            $links[] = ['id' => 'email', 'uri' => 'mailto:'.$program->info_email, 'description' => $program->info_email];
        }
        $website = $program->info_website ?? ($restaurant->website !== null && str_starts_with($restaurant->website, 'http') ? $restaurant->website : null);
        if ($website !== null) {
            $links[] = ['id' => 'website', 'uri' => $website, 'description' => $restaurant->name];
        }
        foreach (AppleWalletPassBuilder::links($program) as $key => $url) {
            $links[] = ['id' => $key, 'uri' => $url, 'description' => $t($key.'_link')];
        }
        if ($program->info_privacy_url !== null) {
            $links[] = ['id' => 'privacy', 'uri' => $program->info_privacy_url, 'description' => $t('privacy_link')];
        }
        if ($links !== []) {
            $object['linksModuleData'] = ['uris' => $links];
        }

        return $object;
    }

    /**
     * The card's latest message as a Google Wallet message with a phone notification (addMessage).
     *
     * @return array<string, mixed>
     */
    public function message(LoyaltyCard $card): array
    {
        [, $restaurant] = $this->context($card);

        return [
            'id' => 'msg-'.($card->message_at?->getTimestamp() ?? time()),
            'header' => self::limit($restaurant->name, 100),
            'body' => self::limit((string) $card->message, 500),
            'messageType' => 'TEXT_AND_NOTIFY',
        ];
    }

    /** @return array{0: LoyaltyProgram, 1: Restaurant} */
    public function context(LoyaltyCard $card): array
    {
        /** @var LoyaltyProgram $program */
        $program = LoyaltyProgram::query()->withoutGlobalScopes()->with('rewards')->findOrFail($card->program_id);
        /** @var Restaurant $restaurant */
        $restaurant = Restaurant::query()->findOrFail($card->restaurant_id);

        return [$program, $restaurant];
    }

    private static function limit(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /** @return array{defaultValue: array{language: string, value: string}} */
    private static function description(string $text): array
    {
        return ['defaultValue' => ['language' => 'de', 'value' => self::limit($text, 100)]];
    }
}
