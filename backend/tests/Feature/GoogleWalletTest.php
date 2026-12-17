<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\LoyaltyCard;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Services\Loyalty\LoyaltyQr;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Loyalty cards in Google Wallet: the signed save link, the pictures Google fetches, and updates after a stamp. */
final class GoogleWalletTest extends TestCase
{
    private const ISSUER = '3388000000012345678';

    private string $publicKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Cache::flush();
    }

    private function configureGoogle(bool $base64 = false): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $pem = '';
        openssl_pkey_export($key, $pem);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);
        $this->publicKey = (string) $details['key'];
        $json = (string) json_encode(['type' => 'service_account', 'client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $pem]);

        config([
            'giftcard.wallet.google.issuer_id' => self::ISSUER,
            'giftcard.wallet.google.service_account' => $base64 ? base64_encode($json) : $json,
        ]);
    }

    /** @return array{restaurant: Restaurant, token: string, qr: string, card: LoyaltyCard} */
    private function memberCard(): array
    {
        $restaurant = $this->restaurant();
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $code = $this->postJson('/api/v1/loyalty/programs', [
            'type' => 'stamps', 'name' => 'Kaffeekarte', 'stamps_required' => 5, 'color' => '#7C2D12',
            'rewards' => [['name' => 'Kaffee gratis', 'cost' => 5]],
        ])->assertCreated()->json('data.join_code');
        $token = (string) $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Ana', 'email' => 'ana@example.com', 'accept_terms' => true])
            ->assertCreated()->json('data.token');
        $qr = (string) $this->postJson('/api/v1/loyalty-card', ['token' => $token])->json('data.card.qr');
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->firstOrFail();

        return ['restaurant' => $restaurant, 'token' => $token, 'qr' => $qr, 'card' => $card];
    }

    /** @return array<string, mixed> The verified claims of a save link. */
    private function claims(string $url): array
    {
        $this->assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
        [$header, $payload, $signature] = explode('.', substr($url, strlen('https://pay.google.com/gp/v/save/')));
        $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
        $this->assertSame(1, openssl_verify($header.'.'.$payload, $decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256));
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], json_decode($decode($header), true));

        /** @var array<string, mixed> */
        return json_decode($decode($payload), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_without_a_service_account_there_is_no_google_button(): void
    {
        ['token' => $token] = $this->memberCard();

        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->assertJsonPath('data.wallet.google', false);
        $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => $token])->assertNotFound();
    }

    public function test_the_guest_gets_a_signed_save_link_with_the_cards_qr(): void
    {
        $this->configureGoogle(base64: true);
        ['token' => $token, 'qr' => $qr, 'card' => $card] = $this->memberCard();

        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->assertJsonPath('data.wallet.google', true);
        $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => 'wrong'])->assertNotFound();
        $url = (string) $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => $token])->assertOk()->json('data.url');
        $this->assertNotNull($card->fresh()?->google_wallet_at);

        $claims = $this->claims($url);
        $this->assertSame('wallet@test.iam.gserviceaccount.com', $claims['iss']);
        $this->assertSame('google', $claims['aud']);
        $this->assertSame('savetowallet', $claims['typ']);
        $class = $claims['payload']['loyaltyClasses'][0];
        $object = $claims['payload']['loyaltyObjects'][0];
        $this->assertSame(self::ISSUER.'.program-'.$card->program_id, $class['id']);
        $this->assertSame('Kaffeekarte', $class['programName']);
        $this->assertSame('#7C2D12', $class['hexBackgroundColor']);
        $this->assertSame(self::ISSUER.'.card-'.$card->id, $object['id']);
        $this->assertSame($class['id'], $object['classId']);
        $this->assertSame('ACTIVE', $object['state']);
        $this->assertSame(['type' => 'QR_CODE', 'value' => $qr, 'alternateText' => $card->number], $object['barcode']);
        $this->assertSame(['string' => '0 / 5'], $object['loyaltyPoints']['balance']);
        $this->assertSame('Kaffee gratis', $object['secondaryLoyaltyPoints']['balance']['string']);

        // Google fetches the pictures from our signed URLs; unsigned or tampered ones are refused.
        $logo = (string) $class['programLogo']['sourceUri']['uri'];
        $hero = (string) $object['heroImage']['sourceUri']['uri'];
        $this->get($logo)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($hero)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/api/v1/wallet/google/cards/'.$card->id.'/hero.png')->assertForbidden();
        $this->get(str_replace($card->id, (string) Str::uuid(), $hero))->assertForbidden();
        $size = getimagesizefromstring((string) $this->get($hero)->getContent());
        $this->assertIsArray($size);
        $this->assertSame([1032, 336], [$size[0], $size[1]]);
    }

    public function test_a_stamp_updates_the_card_in_google_wallet(): void
    {
        $this->configureGoogle();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'x']),
        ]);
        ['restaurant' => $restaurant, 'token' => $token, 'qr' => $qr, 'card' => $card] = $this->memberCard();

        // Not yet in Google Wallet: a stamp calls nobody.
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk();
        Http::assertNothingSent();

        $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => $token])->assertOk();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk();

        Http::assertSent(static fn (HttpRequest $r): bool => $r->url() === 'https://oauth2.googleapis.com/token'
            && $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer');
        Http::assertSent(static fn (HttpRequest $r): bool => $r->method() === 'PUT'
            && $r->url() === 'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/'.rawurlencode(self::ISSUER.'.card-'.$card->id)
            && $r->hasHeader('Authorization', 'Bearer ya29.test')
            && $r['loyaltyPoints']['balance'] === ['string' => '3 / 5']);
    }

    public function test_a_card_google_does_not_know_yet_is_skipped_and_a_program_change_updates_the_class(): void
    {
        $this->configureGoogle();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'walletobjects.googleapis.com/*' => Http::response(['error' => ['code' => 404]], 404),
        ]);
        ['restaurant' => $restaurant, 'token' => $token, 'qr' => $qr, 'card' => $card] = $this->memberCard();
        $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => $token])->assertOk();

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk();

        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->patchJson("/api/v1/loyalty/programs/{$card->program_id}", ['name' => 'Coffee club'])->assertOk();
        Http::assertSent(static fn (HttpRequest $r): bool => $r->method() === 'PUT'
            && str_contains($r->url(), '/loyaltyClass/'.rawurlencode(self::ISSUER.'.program-'.$card->program_id))
            && $r['programName'] === 'Coffee club');
    }

    public function test_a_message_from_the_restaurant_reaches_google_wallet_with_a_notification(): void
    {
        $this->configureGoogle();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'walletobjects.googleapis.com/*' => Http::response(['id' => 'x']),
        ]);
        ['token' => $token, 'card' => $card] = $this->memberCard();
        $this->postJson('/api/v1/loyalty-card/google-wallet', ['token' => $token])->assertOk();

        $this->postJson("/api/v1/loyalty/programs/{$card->program_id}/messages", ['body' => 'Heute: Kuchen zum Kaffee gratis!', 'audience' => 'all'])->assertCreated();

        $object = 'https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/'.rawurlencode(self::ISSUER.'.card-'.$card->id);
        Http::assertSent(static fn (HttpRequest $r): bool => $r->method() === 'PUT' && $r->url() === $object
            && $r['textModulesData'][0] === ['id' => 'message', 'header' => 'Neuigkeiten', 'body' => 'Heute: Kuchen zum Kaffee gratis!']);
        Http::assertSent(static fn (HttpRequest $r): bool => $r->method() === 'POST' && $r->url() === $object.'/addMessage'
            && $r['message']['body'] === 'Heute: Kuchen zum Kaffee gratis!'
            && $r['message']['messageType'] === 'TEXT_AND_NOTIFY');
    }
}
