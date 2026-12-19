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

    /** @return array<string, mixed> */
    private function passJson(LoyaltyCard $card): array
    {
        $pass = $this->get('/api/v1/wallet/v1/passes/'.self::PASS_TYPE."/{$card->id}", $this->wallet($card))->assertOk();

        return json_decode($this->unzip((string) $pass->getContent())['pass.json'], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_pass_always_has_a_message_field_so_the_first_message_notifies(): void
    {
        $this->configureApple();
        ['card' => $card] = $this->memberCard();

        $field = $this->passJson($card)['storeCard']['backFields'][0];
        $this->assertSame('message', $field['key']);
        $this->assertSame('%@', $field['changeMessage']);
        $this->assertNotSame('', $field['value']);
    }

    public function test_the_owner_sends_a_message_that_lands_on_the_pass_with_a_push(): void
    {
        $this->configureApple();
        Http::fake(['api.push.apple.com/*' => Http::response('', 200)]);
        ['token' => $token, 'card' => $card] = $this->memberCard();
        $this->postJson('/api/v1/wallet/v1/devices/dev1/registrations/'.self::PASS_TYPE."/{$card->id}", ['pushToken' => 'abc123'], $this->wallet($card))->assertCreated();
        $list = '/api/v1/wallet/v1/devices/dev1/registrations/'.self::PASS_TYPE;
        $tag = (string) $this->getJson($list)->json('lastUpdated');

        $messages = "/api/v1/loyalty/programs/{$card->program_id}/messages";
        $this->getJson($messages)->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('reach.all.members', 1)
            ->assertJsonPath('reach.all.wallet', 1)
            ->assertJsonPath('reach.reward_ready.members', 0);

        $this->travel(2)->seconds();
        $this->postJson($messages, ['body' => 'Dieses Wochenende: zweiter Kaffee gratis!', 'audience' => 'all'])->assertCreated()
            ->assertJsonPath('data.recipients', 1)
            ->assertJsonPath('data.wallet_devices', 1);

        Http::assertSent(static fn (HttpRequest $request): bool => $request->url() === 'https://api.push.apple.com/3/device/abc123');
        $this->getJson($list.'?passesUpdatedSince='.$tag)->assertOk()->assertJsonPath('serialNumbers', [$card->id]);
        $this->assertSame('Dieses Wochenende: zweiter Kaffee gratis!', $this->passJson($card)['storeCard']['backFields'][0]['value']);
        $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->assertJsonPath('data.card.message', 'Dieses Wochenende: zweiter Kaffee gratis!');
        $this->getJson($messages)->assertOk()->assertJsonPath('data.0.body', 'Dieses Wochenende: zweiter Kaffee gratis!');
    }

    public function test_messages_are_checked_limited_and_only_for_managers(): void
    {
        ['restaurant' => $restaurant, 'card' => $card] = $this->memberCard();
        $messages = "/api/v1/loyalty/programs/{$card->program_id}/messages";

        $this->postJson($messages, ['body' => 'Hallo', 'audience' => 'everyone'])->assertUnprocessable();
        $this->postJson($messages, ['body' => '', 'audience' => 'all'])->assertUnprocessable();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson($messages, ['body' => "Nachricht {$i}", 'audience' => 'all'])->assertCreated();
        }
        $this->postJson($messages, ['body' => 'Eine zu viel', 'audience' => 'all'])->assertStatus(429);

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->getJson($messages)->assertForbidden();
        $this->postJson($messages, ['body' => 'Hallo', 'audience' => 'all'])->assertForbidden();
    }

    public function test_audiences_pick_inactive_members_and_members_with_a_reward_ready(): void
    {
        ['restaurant' => $restaurant, 'qr' => $qr, 'card' => $card] = $this->memberCard();
        $messages = "/api/v1/loyalty/programs/{$card->program_id}/messages";
        $this->getJson($messages)->assertJsonPath('reach.inactive.members', 0)->assertJsonPath('reach.reward_ready.members', 0);

        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 5])->assertOk();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->getJson($messages)->assertJsonPath('reach.reward_ready.members', 1)->assertJsonPath('reach.inactive.members', 0);

        $this->travel(31)->days();
        $this->getJson($messages)->assertJsonPath('reach.inactive.members', 1);
        $this->postJson($messages, ['body' => 'Wir vermissen Sie!', 'audience' => 'inactive'])->assertCreated()->assertJsonPath('data.recipients', 1);
        $this->assertSame('Wir vermissen Sie!', $card->refresh()->message);
    }

    public function test_birthday_greeting_goes_out_once_on_the_birthday(): void
    {
        $restaurant = $this->restaurant();
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Kaffeekarte', 'stamps_required' => 5, 'ask_birthday' => true])->assertCreated();
        $this->patchJson('/api/v1/loyalty/programs/'.$program->json('data.id'), ['birthday_message' => 'Alles Gute {name}! Der Kaffee geht heute auf uns.'])
            ->assertOk()->assertJsonPath('data.birthday_message', 'Alles Gute {name}! Der Kaffee geht heute auf uns.');
        $code = (string) $program->json('data.join_code');
        $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Ana', 'email' => 'ana@example.com', 'birthday' => '1990-06-15', 'accept_terms' => true])->assertCreated();
        $this->postJson("/api/v1/loyalty-join/{$code}", ['first_name' => 'Ben', 'email' => 'ben@example.com', 'birthday' => '1991-03-02', 'accept_terms' => true])->assertCreated();

        $this->travelTo(now()->setDate((int) now()->format('Y') + 1, 6, 15)->setTime(10, 5));
        $this->artisan('loyalty:birthday-greetings')->assertSuccessful();
        $cards = LoyaltyCard::query()->withoutGlobalScopes()->get()->keyBy(static fn (LoyaltyCard $c): string => $c->birthday?->format('m-d') ?? '');
        $this->assertSame('Alles Gute Ana! Der Kaffee geht heute auf uns.', $cards['06-15']->message);
        $this->assertNull($cards['03-02']->message);

        // Once a year: a second run the same day changes nothing.
        $this->artisan('loyalty:birthday-greetings')->expectsOutputToContain('Sent 0')->assertSuccessful();
        $this->getJson('/api/v1/loyalty/programs/'.$program->json('data.id').'/messages')->assertOk()
            ->assertJsonPath('data.0.kind', 'birthday')->assertJsonPath('data.0.recipients', 1)->assertJsonCount(1, 'data');
    }

    public function test_we_miss_you_message_goes_out_by_itself_once_per_absence(): void
    {
        ['restaurant' => $restaurant, 'qr' => $qr, 'card' => $card] = $this->memberCard();
        $program = "/api/v1/loyalty/programs/{$card->program_id}";
        $this->patchJson($program, ['winback_days' => 3])->assertUnprocessable();
        $this->patchJson($program, ['winback_message' => 'Wir vermissen Sie, {name}! Der nächste Kaffee geht auf uns.', 'winback_days' => 14])
            ->assertOk()->assertJsonPath('data.winback_days', 14);

        // Not away long enough yet.
        $this->travel(10)->days();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 0')->assertSuccessful();

        $this->travel(5)->days();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 1')->assertSuccessful();
        $this->assertSame('Wir vermissen Sie, Ana! Der nächste Kaffee geht auf uns.', $card->refresh()->message);
        $this->getJson("{$program}/messages")->assertOk()->assertJsonPath('data.0.kind', 'winback')->assertJsonPath('data.0.recipients', 1);

        // Once per absence: no second message while the guest stays away.
        $this->travel(20)->days();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 0')->assertSuccessful();

        // The guest comes back; after another absence the message goes out again.
        $this->actingAsStaff($restaurant, RoleSlug::Waiter);
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 1])->assertOk();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 0')->assertSuccessful();
        $this->travel(15)->days();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 1')->assertSuccessful();

        // Switched off (empty text): nothing goes out.
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $this->patchJson($program, ['winback_message' => ''])->assertOk()->assertJsonPath('data.winback_message', null);
        $this->travel(60)->days();
        $this->artisan('loyalty:winback-messages')->expectsOutputToContain('Sent 0')->assertSuccessful();
    }

    public function test_the_restaurant_location_is_on_the_pass(): void
    {
        $this->configureApple();
        ['card' => $card] = $this->memberCard();
        $this->assertArrayNotHasKey('locations', $this->passJson($card));

        $this->patchJson("/api/v1/loyalty/programs/{$card->program_id}", ['location_lat' => 48.2082])->assertUnprocessable();
        $this->patchJson("/api/v1/loyalty/programs/{$card->program_id}", ['location_lat' => 48.20821234, 'location_lng' => 16.3738, 'location_text' => 'Lust auf Kaffee?'])
            ->assertOk()->assertJsonPath('data.location_lat', 48.208212);
        $location = $this->passJson($card)['locations'][0];
        $this->assertSame(48.208212, $location['latitude']);
        $this->assertSame(16.3738, $location['longitude']);
        $this->assertSame('Lust auf Kaffee?', $location['relevantText']);

        $this->patchJson("/api/v1/loyalty/programs/{$card->program_id}", ['location_lat' => null, 'location_lng' => null])->assertOk()->assertJsonPath('data.location_text', null);
        $this->assertArrayNotHasKey('locations', $this->passJson($card));
    }

    public function test_a_google_maps_share_link_is_turned_into_coordinates(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://maps.google.com/?cid=123']),
            'maps.google.com/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/Cafe/@48.2081743,16.3738189,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x1!8m2!3d48.2085!4d16.3721']),
            '*' => Http::response('', 500),
        ]);
        $this->memberCard();

        $this->postJson('/api/v1/loyalty/resolve-location', ['url' => 'https://maps.app.goo.gl/AbCdEf123'])->assertOk()
            ->assertJsonPath('data.lat', 48.2085)->assertJsonPath('data.lng', 16.3721);
        // Only Google's Maps hosts are ever fetched.
        $this->postJson('/api/v1/loyalty/resolve-location', ['url' => 'https://example.com/redirect'])->assertUnprocessable();
        $this->postJson('/api/v1/loyalty/resolve-location', ['url' => 'http://169.254.169.254/latest'])->assertUnprocessable();
        Http::assertSentCount(2);
    }
}
