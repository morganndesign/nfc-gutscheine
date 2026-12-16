<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\LoyaltyCard;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Models\WalletRegistration;
use App\Services\Loyalty\LoyaltyQr;
use App\Services\Wallet\AppleWalletCredentials;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/** Loyalty cards in Apple Wallet: the guest's download, the signed pass, and Wallet's update web service. */
final class AppleWalletTest extends TestCase
{
    private const PASS_TYPE = 'pass.at.giftcardpro.test';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** A self-signed stand-in for the Pass Type ID certificate and for Apple's WWDR intermediate. */
    private function configureApple(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'Pass Type ID: '.self::PASS_TYPE], $key);
        $this->assertNotFalse($csr);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        $this->assertNotFalse($cert);
        $p12 = '';
        $this->assertTrue(openssl_pkcs12_export($cert, $p12, $key, 'secret'));

        $wwdrKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($wwdrKey);
        $wwdrCsr = openssl_csr_new(['commonName' => 'Test WWDR'], $wwdrKey);
        $this->assertNotFalse($wwdrCsr);
        $wwdr = openssl_csr_sign($wwdrCsr, null, $wwdrKey, 1);
        $this->assertNotFalse($wwdr);
        $wwdrPem = '';
        openssl_x509_export($wwdr, $wwdrPem);

        config([
            'giftcard.wallet.apple.pass_type_id' => self::PASS_TYPE,
            'giftcard.wallet.apple.team_id' => 'ABCDE12345',
            'giftcard.wallet.apple.certificate' => base64_encode($p12),
            'giftcard.wallet.apple.certificate_password' => 'secret',
            'giftcard.wallet.apple.wwdr_certificate' => $wwdrPem,
        ]);
    }

    /** @return array{restaurant: Restaurant, token: string, qr: string, card: LoyaltyCard} */
    private function memberCard(): array
    {
        $restaurant = $this->restaurant();
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $code = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Kaffeekarte', 'stamps_required' => 5, 'color' => '#7C2D12'])
            ->assertCreated()->json('data.join_code');
        $token = (string) $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Ana', 'email' => 'ana@example.com', 'accept_terms' => true])
            ->assertCreated()->json('data.token');
        $qr = (string) $this->postJson('/api/v1/loyalty-card', ['token' => $token])->json('data.card.qr');
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->firstOrFail();

        return ['restaurant' => $restaurant, 'token' => $token, 'qr' => $qr, 'card' => $card];
    }

    /** @return array<string, string> */
    private function unzip(string $pkpass): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test-pkpass');
        file_put_contents($path, $pkpass);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = (string) $zip->getFromName($name);
        }
        $zip->close();
        unlink($path);

        return $files;
    }

    /** @return array<string, string> */
    private function wallet(LoyaltyCard $card): array
    {
        return ['Authorization' => 'ApplePass '.app(AppleWalletCredentials::class)->authenticationToken($card)];
    }

    public function test_without_a_certificate_there_is_no_wallet_button(): void
    {
        ['token' => $token] = $this->memberCard();

        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->assertJsonPath('data.wallet.apple', false);
        $this->postJson('/api/v1/loyalty-card/apple-wallet', ['token' => $token])->assertNotFound();
    }

    public function test_the_guest_downloads_a_signed_pass_with_the_cards_qr(): void
    {
        $this->configureApple();
        ['token' => $token, 'qr' => $qr, 'card' => $card] = $this->memberCard();

        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->assertJsonPath('data.wallet.apple', true);
        $this->postJson('/api/v1/loyalty-card/apple-wallet', ['token' => 'wrong'])->assertNotFound();
        $url = (string) $this->postJson('/api/v1/loyalty-card/apple-wallet', ['token' => $token])->assertOk()->json('data.url');
        $this->assertStringStartsWith('/api/v1/loyalty-card/'.$card->id.'/apple-wallet?', $url);

        // Unsigned or tampered links are refused.
        $this->get('/api/v1/loyalty-card/'.$card->id.'/apple-wallet')->assertForbidden();
        $this->get(str_replace($card->id, (string) Str::uuid(), $url))->assertForbidden();

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
        $files = $this->unzip((string) $response->getContent());
        foreach (['pass.json', 'manifest.json', 'signature', 'icon.png', 'icon@2x.png', 'strip.png', 'strip@2x.png'] as $name) {
            $this->assertArrayHasKey($name, $files);
        }

        $pass = json_decode($files['pass.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(self::PASS_TYPE, $pass['passTypeIdentifier']);
        $this->assertSame('ABCDE12345', $pass['teamIdentifier']);
        $this->assertSame($card->id, $pass['serialNumber']);
        $this->assertSame($qr, $pass['barcodes'][0]['message']);
        $this->assertSame('PKBarcodeFormatQR', $pass['barcodes'][0]['format']);
        $this->assertSame('0 / 5', $pass['storeCard']['headerFields'][0]['value']);
        $this->assertSame('rgb(124, 45, 18)', $pass['backgroundColor']);
        $this->assertStringEndsWith('/api/v1/wallet', $pass['webServiceURL']);
        $this->assertArrayNotHasKey('voided', $pass);

        // Every file is in the manifest with its SHA-1, and the signature verifies against the manifest.
        $manifest = json_decode($files['manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        foreach ($files as $name => $bytes) {
            if (! in_array($name, ['manifest.json', 'signature'], true)) {
                $this->assertSame(sha1($bytes), $manifest[$name], $name);
            }
        }
        $dir = sys_get_temp_dir().'/'.Str::random(12);
        mkdir($dir);
        file_put_contents("{$dir}/manifest.json", $files['manifest.json']);
        file_put_contents("{$dir}/signature.der", $files['signature']);
        $pem = "-----BEGIN PKCS7-----\n".chunk_split(base64_encode($files['signature']), 64, "\n")."-----END PKCS7-----\n";
        file_put_contents("{$dir}/signature.pem", $pem);
        $certs = [];
        $this->assertTrue(openssl_pkcs7_read($pem, $certs));
        $this->assertCount(2, $certs, 'signer and WWDR intermediate');
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);
    }

    public function test_wallet_registers_and_gets_pushed_after_a_stamp(): void
    {
        $this->configureApple();
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        ['restaurant' => $restaurant, 'qr' => $qr, 'card' => $card] = $this->memberCard();
        $device = 'device'.Str::random(10);
        $path = "/api/v1/wallet/v1/devices/{$device}/registrations/".self::PASS_TYPE."/{$card->id}";

        $this->postJson($path, ['pushToken' => 'abc123'])->assertUnauthorized();
        $this->postJson($path, ['pushToken' => 'abc123'], ['Authorization' => 'ApplePass '.str_repeat('0', 64)])->assertUnauthorized();
        $this->postJson("/api/v1/wallet/v1/devices/{$device}/registrations/pass.other/{$card->id}", ['pushToken' => 'abc123'], $this->wallet($card))->assertUnauthorized();
        $this->postJson($path, ['pushToken' => 'abc123'], $this->wallet($card))->assertCreated();
        $this->postJson($path, ['pushToken' => 'abc123'], $this->wallet($card))->assertOk();
        $this->assertSame(1, WalletRegistration::query()->count());

        $list = "/api/v1/wallet/v1/devices/{$device}/registrations/".self::PASS_TYPE;
        $tag = (string) $this->getJson($list)->assertOk()->assertJsonPath('serialNumbers', [$card->id])->json('lastUpdated');
        $this->getJson($list.'?passesUpdatedSince='.$tag)->assertNoContent();

        // A stamp at the till pushes the iPhone; Wallet then sees the card as changed and fetches the new pass.
        $this->travel(2)->seconds();
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2])->assertOk();
        Http::assertSent(static fn (HttpRequest $request): bool => $request->url() === 'https://api.push.apple.com/3/device/abc123'
            && $request->hasHeader('apns-topic', self::PASS_TYPE));
        $this->getJson($list.'?passesUpdatedSince='.$tag)->assertOk()->assertJsonPath('serialNumbers', [$card->id]);

        $pass = $this->get('/api/v1/wallet/v1/passes/'.self::PASS_TYPE."/{$card->id}", $this->wallet($card))->assertOk();
        $json = json_decode($this->unzip((string) $pass->getContent())['pass.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2 / 5', $json['storeCard']['headerFields'][0]['value']);
        $this->get('/api/v1/wallet/v1/passes/'.self::PASS_TYPE."/{$card->id}")->assertUnauthorized();
        $this->get('/api/v1/wallet/v1/passes/'.self::PASS_TYPE."/{$card->id}", $this->wallet($card) + ['If-Modified-Since' => now()->addMinute()->toRfc7231String()])
            ->assertStatus(304);

        $this->postJson('/api/v1/wallet/v1/log', ['logs' => ['something']])->assertOk();
        $this->deleteJson($path, [], $this->wallet($card))->assertOk();
        $this->assertSame(0, WalletRegistration::query()->count());
    }

    public function test_a_token_apple_reports_gone_is_forgotten(): void
    {
        $this->configureApple();
        Http::fake(['api.push.apple.com/*' => Http::response('{"reason":"Unregistered"}', 410)]);
        ['restaurant' => $restaurant, 'qr' => $qr, 'card' => $card] = $this->memberCard();
        $this->postJson('/api/v1/wallet/v1/devices/dev1/registrations/'.self::PASS_TYPE."/{$card->id}", ['pushToken' => 'deadbeef'], $this->wallet($card))->assertCreated();

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/loyalty/earn', ['code' => $qr])->assertOk();
        $this->assertSame(0, WalletRegistration::query()->count());
    }

    public function test_a_blocked_card_turns_void_in_wallet(): void
    {
        $this->configureApple();
        ['card' => $card] = $this->memberCard();
        $this->postJson("/api/v1/loyalty/cards/{$card->id}/block", ['reason' => 'Test'])->assertOk();

        $pass = $this->get('/api/v1/wallet/v1/passes/'.self::PASS_TYPE."/{$card->id}", $this->wallet($card))->assertOk();
        $json = json_decode($this->unzip((string) $pass->getContent())['pass.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($json['voided']);
    }
}
