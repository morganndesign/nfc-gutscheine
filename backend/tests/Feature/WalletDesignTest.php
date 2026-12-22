<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\RoleSlug;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramImage;
use App\Models\Restaurant;
use App\Models\RestaurantLogo;
use App\Models\SystemSetting;
use App\Models\Voucher;
use App\Services\Loyalty\LoyaltyQr;
use App\Services\Vouchers\VoucherPdf;
use App\Services\Wallet\AppleWalletPassBuilder;
use App\Services\Wallet\GoogleWalletPassBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use ZipArchive;

/** The restaurant designs its Wallet pass (colours, logo, strip picture, stamp icon) and fills in its back. */
final class WalletDesignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Cache::flush();
    }

    private function configureWallets(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'Pass Type ID: pass.at.giftcardpro.test'], $key);
        $this->assertNotFalse($csr);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        $this->assertNotFalse($cert);
        $p12 = '';
        $this->assertTrue(openssl_pkcs12_export($cert, $p12, $key, 'secret'));
        $certPem = '';
        openssl_x509_export($cert, $certPem);
        $pem = '';
        openssl_pkey_export($key, $pem);

        config([
            'giftcard.wallet.apple.pass_type_id' => 'pass.at.giftcardpro.test',
            'giftcard.wallet.apple.team_id' => 'ABCDE12345',
            'giftcard.wallet.apple.certificate' => base64_encode($p12),
            'giftcard.wallet.apple.certificate_password' => 'secret',
            'giftcard.wallet.apple.wwdr_certificate' => $certPem,
            'giftcard.wallet.google.issuer_id' => '3388000000012345678',
            'giftcard.wallet.google.service_account' => (string) json_encode(['type' => 'service_account', 'client_email' => 'wallet@test.iam.gserviceaccount.com', 'private_key' => $pem]),
        ]);
    }

    /** @return array{restaurant: Restaurant, program: string, card: LoyaltyCard} */
    private function program(string $type = 'stamps'): array
    {
        $restaurant = $this->restaurant();
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $rule = $type === 'stamps' ? ['stamps_required' => 5] : ['points_per_unit' => 1];
        $data = $this->postJson('/api/v1/loyalty/programs', ['type' => $type, 'name' => 'Kaffeekarte', 'color' => '#7C2D12', ...$rule])
            ->assertCreated()->json('data');
        $token = (string) $this->postJson("/api/v1/loyalty-join/{$data['join_code']}", ['first_name' => 'Ana', 'email' => 'ana@example.com', 'accept_terms' => true])
            ->assertCreated()->json('data.token');
        $qr = (string) $this->postJson('/api/v1/loyalty-card', ['token' => $token])->json('data.card.qr');
        /** @var LoyaltyCard $card */
        $card = LoyaltyCard::query()->withoutGlobalScopes()->where('qr_hash', LoyaltyQr::hashOf($qr))->firstOrFail();

        return ['restaurant' => $restaurant, 'program' => (string) $data['id'], 'card' => $card];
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

    public function test_the_owner_sets_colours_and_the_info_on_the_back(): void
    {
        ['program' => $id] = $this->program();
        // A logo replaces the name unless the restaurant wants both.
        $this->getJson("/api/v1/loyalty/programs/{$id}")->assertOk()->assertJsonPath('data.show_name', false);

        $this->patchJson("/api/v1/loyalty/programs/{$id}", [
            'text_color' => '#fde68a',
            'stamp_color' => '#FFFFFF',
            'show_name' => false,
            'info_reservation_url' => 'https://example.at/reservieren',
            'info_phone' => '+43 1 234 56-78',
            'info_email' => 'hallo@example.at',
            'info_address' => ' Hauptstraße 1, 1010 Wien ',
            'info_hours' => "Mo–Fr 8–18\nSa 9–14",
            'info_privacy_url' => 'https://example.at/datenschutz',
        ])->assertOk()
            ->assertJsonPath('data.text_color', '#FDE68A')
            ->assertJsonPath('data.show_name', false)
            ->assertJsonPath('data.info_address', 'Hauptstraße 1, 1010 Wien')
            ->assertJsonPath('data.info_website', null)
            ->assertJsonPath('data.logo_url', null);

        $this->patchJson("/api/v1/loyalty/programs/{$id}", ['logo_scale' => 60, 'strip_position' => 0])->assertOk()
            ->assertJsonPath('data.logo_scale', 60)
            ->assertJsonPath('data.strip_position', 0);
        $this->patchJson("/api/v1/loyalty/programs/{$id}", [
            'logo_scale' => 20,
            'strip_position' => 101,
            'text_color' => 'red',
            'info_reservation_url' => 'javascript:alert(1)',
            'info_phone' => 'call me',
            'info_email' => 'nope',
        ])->assertUnprocessable()->assertJsonValidationErrors(['logo_scale', 'strip_position', 'text_color', 'info_reservation_url', 'info_phone', 'info_email']);

        // "Automatic" again.
        $this->patchJson("/api/v1/loyalty/programs/{$id}", ['text_color' => null, 'info_phone' => ''])->assertOk()
            ->assertJsonPath('data.text_color', null)
            ->assertJsonPath('data.info_phone', null);
    }

    public function test_the_printed_voucher_carries_the_cards_logo_until_the_restaurant_has_its_own(): void
    {
        ['restaurant' => $restaurant, 'program' => $id] = $this->program();
        $response = $this->withHeaders($this->idempotency())->postJson('/api/v1/vouchers', [
            'value' => 3000, 'form' => 'printable', 'payment' => $this->cashPayment(),
        ])->assertCreated();
        $html = fn (): string => app(VoucherPdf::class)->html(Voucher::query()->findOrFail($response->json('data.id')), (string) $response->json('printable.payload'));
        $this->assertStringNotContainsString('<img src="data:image/png;base64,', $html());

        $this->postJson("/api/v1/loyalty/programs/{$id}/images/logo", ['image' => UploadedFile::fake()->image('logo.png', 400, 120)])->assertOk();
        $card = LoyaltyProgramImage::query()->where('program_id', $id)->where('kind', 'logo')->firstOrFail();
        $this->assertStringContainsString('<img src="data:image/png;base64,'.$card->data.'"', $html());

        $this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('own.png', 300, 300)])->assertSuccessful();
        $own = RestaurantLogo::query()->whereKey($restaurant->getKey())->firstOrFail();
        $this->assertStringContainsString('<img src="data:image/png;base64,'.$own->data.'"', $html());
    }

    public function test_pictures_are_uploaded_served_and_removed(): void
    {
        ['program' => $id] = $this->program();

        $this->postJson("/api/v1/loyalty/programs/{$id}/images/banner", ['image' => UploadedFile::fake()->image('x.png', 100, 100)])->assertNotFound();
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/strip", ['image' => UploadedFile::fake()->image('x.png', 100, 40)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);

        $url = (string) $this->postJson("/api/v1/loyalty/programs/{$id}/images/logo", ['image' => UploadedFile::fake()->image('logo.png', 400, 120)])
            ->assertOk()->json('data.logo_url');
        $this->assertStringStartsWith("/api/v1/loyalty/programs/{$id}/images/logo?v=", $url);
        $png = (string) $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertSame([400, 120], array_slice((array) getimagesizefromstring($png), 0, 2));

        // The join page shows the program's own logo.
        $code = (string) LoyaltyProgram::query()->findOrFail($id)->join_code;
        $join = (string) $this->getJson("/api/v1/loyalty-join/{$code}")->assertOk()->json('data.restaurant.logo_url');
        $this->assertStringStartsWith("/api/v1/loyalty-join/{$code}/logo?v=", $join);
        $this->assertSame($png, $this->get($join)->assertOk()->getContent());

        $this->deleteJson("/api/v1/loyalty/programs/{$id}/images/logo")->assertOk()->assertJsonPath('data.logo_url', null);
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/icon", ['image' => UploadedFile::fake()->image('icon.png', 40, 40)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/icon", ['image' => UploadedFile::fake()->image('icon.png', 256, 256)])
            ->assertOk()->assertJsonPath('data.icon_url', fn (?string $url): bool => is_string($url) && str_contains($url, '/images/icon?v='));
        $this->get("/api/v1/loyalty/programs/{$id}/images/logo")->assertNotFound();
    }

    public function test_the_apple_pass_carries_the_design_and_the_info(): void
    {
        $this->configureWallets();
        ['program' => $id, 'card' => $card] = $this->program();
        $this->patchJson("/api/v1/loyalty/programs/{$id}", [
            'text_color' => '#FDE68A',
            'info_reservation_url' => 'https://example.at/reservieren?a=1&b=2',
            'info_phone' => '+43 1 234 56-78',
            'info_hours' => 'Mo–Fr 8–18',
        ])->assertOk();
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/logo", ['image' => UploadedFile::fake()->image('logo.png', 400, 120)])->assertOk();
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/strip", ['image' => UploadedFile::fake()->image('strip.jpg', 1200, 400)])->assertOk();
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/stamp", ['image' => UploadedFile::fake()->image('cup.png', 64, 64)])->assertOk();

        $files = $this->unzip(app(AppleWalletPassBuilder::class)->build($card->refresh()));
        foreach (['logo.png', 'logo@2x.png', 'logo@3x.png', 'strip.png', 'strip@2x.png', 'strip@3x.png'] as $name) {
            $this->assertArrayHasKey($name, $files);
        }
        $this->assertSame([1125, 369], array_slice((array) getimagesizefromstring($files['strip@3x.png']), 0, 2));
        // The logo keeps a margin from the card's edges: 80 % of the 100 px box, 10 px above and to the left.
        $this->assertSame([277, 100], array_slice((array) getimagesizefromstring($files['logo@2x.png']), 0, 2));
        // The lock screen icon is the logo on white.
        $icon = imagecreatefromstring($files['icon@3x.png']);
        $this->assertNotFalse($icon);
        $this->assertSame([87, 87], [imagesx($icon), imagesy($icon)]);
        $this->assertSame(0xFFFFFF, imagecolorat($icon, 1, 1) & 0xFFFFFF);

        // A square icon of its own replaces the logo there and fills the whole icon.
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/icon", ['image' => UploadedFile::fake()->image('icon.png', 256, 256)])->assertOk();
        $icon = imagecreatefromstring($this->unzip(app(AppleWalletPassBuilder::class)->build($card->refresh()))['icon@3x.png']);
        $this->assertNotFalse($icon);
        $this->assertNotSame(0xFFFFFF, imagecolorat($icon, 1, 1) & 0xFFFFFF);
        $pass = json_decode($files['pass.json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('rgb(253, 230, 138)', $pass['foregroundColor']);
        // With a logo the name is left out; without one it shows.
        $this->assertArrayNotHasKey('logoText', $pass);
        $this->deleteJson("/api/v1/loyalty/programs/{$id}/images/logo")->assertOk();
        $files = $this->unzip(app(AppleWalletPassBuilder::class)->build($card->refresh()));
        $this->assertArrayNotHasKey('logo.png', $files);
        $this->assertSame($card->restaurant()->withoutGlobalScopes()->value('name'), json_decode($files['pass.json'], true, 512, JSON_THROW_ON_ERROR)['logoText']);
        // Without an icon or a logo the lock screen shows the GiftCard Pro app icon (dark navy corners).
        $this->deleteJson("/api/v1/loyalty/programs/{$id}/images/icon")->assertOk();
        $icon = imagecreatefromstring($this->unzip(app(AppleWalletPassBuilder::class)->build($card->refresh()))['icon@3x.png']);
        $this->assertNotFalse($icon);
        $this->assertSame(0x0F172A, imagecolorat($icon, 1, 1) & 0xFFFFFF);
        $back = collect($pass['storeCard']['backFields'])->keyBy('key');
        $this->assertSame('<a href="https://example.at/reservieren?a=1&amp;b=2">Jetzt online reservieren</a>', $back['reservation']['attributedValue']);
        $this->assertSame('<a href="tel:+4312345678">+43 1 234 56-78</a>', $back['phone']['attributedValue']);
        $this->assertSame('Mo–Fr 8–18', $back['hours']['value']);
    }

    public function test_google_wallet_gets_links_and_the_strip_of_a_points_card(): void
    {
        $this->configureWallets();
        ['program' => $id, 'card' => $card] = $this->program('points');
        $builder = app(GoogleWalletPassBuilder::class);
        $this->assertArrayNotHasKey('heroImage', $builder->loyaltyObject($card));

        $this->patchJson("/api/v1/loyalty/programs/{$id}", [
            'info_phone' => '+43 1 234 5678',
            'info_website' => 'https://example.at',
            'info_address' => 'Hauptstraße 1',
        ])->assertOk();
        $this->postJson("/api/v1/loyalty/programs/{$id}/images/strip", ['image' => UploadedFile::fake()->image('strip.jpg', 1200, 400)])->assertOk();

        $object = $builder->loyaltyObject($card->refresh());
        $links = collect($object['linksModuleData']['uris'])->keyBy('id');
        $this->assertSame('tel:+4312345678', $links['phone']['uri']);
        $this->assertSame('https://example.at', $links['website']['uri']);
        $this->assertContains('address', array_column($object['textModulesData'], 'id'));
        $hero = (string) $object['heroImage']['sourceUri']['uri'];
        $png = (string) $this->get($hero)->assertOk()->getContent();
        $this->assertSame([1032, 336], array_slice((array) getimagesizefromstring($png), 0, 2));
    }

    public function test_menu_review_and_social_links_are_on_both_passes_and_the_card_page(): void
    {
        $this->configureWallets();
        ['program' => $id, 'card' => $card] = $this->program('stamps');

        $this->patchJson("/api/v1/loyalty/programs/{$id}", ['info_menu_url' => 'not a link'])->assertUnprocessable();
        $this->patchJson("/api/v1/loyalty/programs/{$id}", [
            'info_menu_url' => 'https://rochus1030.at/speisekarte/',
            'info_review_url' => 'https://g.page/r/abc/review',
            'info_instagram_url' => 'https://instagram.com/rochus',
            'info_facebook_url' => '  ',
        ])->assertOk()
            ->assertJsonPath('data.info_menu_url', 'https://rochus1030.at/speisekarte/')
            ->assertJsonPath('data.info_facebook_url', null);

        $pass = json_decode($this->unzip(app(AppleWalletPassBuilder::class)->build($card->refresh()))['pass.json'], true, 512, JSON_THROW_ON_ERROR);
        $back = collect($pass['storeCard']['backFields'])->keyBy('key');
        $this->assertSame('<a href="https://rochus1030.at/speisekarte/">Speisekarte ansehen</a>', $back['menu']['attributedValue']);
        $this->assertSame('<a href="https://g.page/r/abc/review">Bewerten Sie uns auf Google</a>', $back['review']['attributedValue']);
        $this->assertArrayHasKey('instagram', $back->all());
        $this->assertArrayNotHasKey('facebook', $back->all());

        $links = collect(app(GoogleWalletPassBuilder::class)->loyaltyObject($card)['linksModuleData']['uris'])->keyBy('id');
        $this->assertSame('https://rochus1030.at/speisekarte/', $links['menu']['uri']);
        $this->assertSame('https://g.page/r/abc/review', $links['review']['uri']);

        $code = LoyaltyProgram::query()->withoutGlobalScopes()->whereKey($id)->value('join_code');
        $this->getJson("/api/v1/loyalty-join/{$code}")->assertOk()
            ->assertJsonPath('data.links.0', ['kind' => 'menu', 'url' => 'https://rochus1030.at/speisekarte/'])
            ->assertJsonPath('data.links.1.kind', 'review')
            ->assertJsonPath('data.links.2.kind', 'instagram')
            ->assertJsonCount(3, 'data.links');
    }
}
