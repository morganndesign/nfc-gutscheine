<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\RoleSlug;
use App\Mail\TemplatedMail;
use App\Models\GiftDelivery;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Models\Voucher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Gift links (decision 2026-12-20): a voucher's printed QR is a link the recipient opens to add the gift to Wallet,
 * joining the restaurant's card and accepting its terms themselves. Until then the link pays at the till.
 */
final class GiftLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Mail::fake();
    }

    /** @return array<string, mixed> the restaurant's first program */
    private function oneCard(Restaurant $restaurant, bool $on = true): array
    {
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Coffee', 'stamps_required' => 10])->assertCreated()->json('data');
        $this->putJson('/api/v1/loyalty/one-card', ['enabled' => $on])->assertOk();

        return $program;
    }

    /** @param array<string, mixed> $extra */
    private function sellGift(array $extra = []): array
    {
        return $this->postJson('/api/v1/vouchers', ['value' => 3000, 'form' => 'printable', 'payment' => ['method' => 'cash'], 'recipient_name' => 'Mia'] + $extra, $this->idempotency())
            ->assertCreated()->json('printable');
    }

    /** @return array<string, mixed> */
    private function guest(string $token, string $email = 'mia@example.com'): array
    {
        return ['token' => $token, 'first_name' => 'Mia', 'email' => $email, 'accept_terms' => true];
    }

    public function test_the_recipient_adds_the_gift_to_wallet_once(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $printable = $this->sellGift();
        $this->assertSame(config('giftcard.frontend_url').'/gift#'.$printable['payload'], $printable['gift_url']);

        $this->postJson('/api/v1/gift', ['token' => $printable['payload']])->assertOk()
            ->assertJsonPath('data.state', 'open')->assertJsonPath('data.gift.balance', 3000)->assertJsonPath('data.gift.recipient_name', 'Mia')
            ->assertJsonPath('data.program.name', 'Coffee');

        // Joining needs the recipient's own consent.
        $this->postJson('/api/v1/gift/claim', ['token' => $printable['payload'], 'first_name' => 'Mia', 'email' => 'mia@example.com'])->assertUnprocessable();

        $token = $this->postJson('/api/v1/gift/claim', $this->guest($printable['gift_url']))->assertCreated()
            ->assertJsonPath('data.status', 'created')->json('data.token');
        $this->assertNotEmpty($token);

        $voucher = Voucher::query()->sole();
        $card = LoyaltyCard::query()->sole();
        $this->assertSame($card->customer_id, $voucher->customer_id);
        $this->assertTrue(Medium::query()->where('voucher_id', $voucher->id)->where('type', MediumType::Wallet->value)
            ->where('status', MediumStatus::Active->value)->where('loyalty_card_id', $card->id)->exists());

        // The link now only says it was added; it no longer pays and cannot be added again.
        $this->postJson('/api/v1/gift', ['token' => $printable['payload']])->assertOk()->assertJsonPath('data.state', 'added')->assertJsonPath('data.gift', null);
        $this->postJson('/api/v1/gift/claim', $this->guest($printable['payload'], 'other@example.com'))->assertStatus(422);
        $this->postJson('/api/v1/presentments', ['purpose' => 'spend', 'method' => 'printable_qr', 'credential' => $printable['payload']])->assertStatus(422);
    }

    public function test_a_member_gets_the_money_on_their_card_and_learns_nothing_new(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $this->postJson("/api/v1/loyalty-join/{$program['join_code']}", ['first_name' => 'Mia', 'email' => 'mia@example.com', 'accept_terms' => true])->assertCreated();
        $printable = $this->sellGift();

        $this->postJson('/api/v1/gift/claim', $this->guest($printable['payload'], 'MIA@example.com'))->assertStatus(202)
            ->assertJsonPath('data.status', 'added')->assertJsonMissingPath('data.token');
        $card = LoyaltyCard::query()->sole();
        $this->assertTrue(Medium::query()->where('type', MediumType::Wallet->value)->where('loyalty_card_id', $card->id)->exists());
    }

    public function test_a_member_puts_the_gift_on_their_card_with_only_their_e_mail(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $this->postJson("/api/v1/loyalty-join/{$program['join_code']}", ['first_name' => 'Mia', 'email' => 'mia@example.com', 'accept_terms' => true])->assertCreated();
        $printable = $this->sellGift();

        // An address without a card is told to join; the gift stays open.
        $this->postJson('/api/v1/gift/claim', ['token' => $printable['gift_url'], 'existing' => true, 'email' => 'nobody@example.com'])
            ->assertStatus(422)->assertJsonPath('code', 'GIFT_NOT_A_MEMBER');
        $this->postJson('/api/v1/gift', ['token' => $printable['payload']])->assertOk()->assertJsonPath('data.state', 'open');

        $this->postJson('/api/v1/gift/claim', ['token' => $printable['gift_url'], 'existing' => true, 'email' => 'Mia@example.com'])
            ->assertStatus(202)->assertJsonPath('data.status', 'added');
        $card = LoyaltyCard::query()->sole();
        $this->assertTrue(Medium::query()->where('type', MediumType::Wallet->value)->where('loyalty_card_id', $card->id)->exists());
        $this->assertSame(1, LoyaltyCard::query()->count());
    }

    public function test_a_gift_e_mailed_to_a_member_goes_straight_onto_their_card(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $this->postJson("/api/v1/loyalty-join/{$program['join_code']}", ['first_name' => 'Mia', 'email' => 'mia@example.com', 'accept_terms' => true])->assertCreated();

        $this->sellGift(['gift_email' => 'MIA@example.com', 'gift_from' => 'Ana']);

        $card = LoyaltyCard::query()->sole();
        $voucher = Voucher::query()->sole();
        $this->assertTrue(Medium::query()->where('voucher_id', $voucher->id)->where('type', MediumType::Wallet->value)
            ->where('status', MediumStatus::Active->value)->where('loyalty_card_id', $card->id)->exists());
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('mia@example.com')
            && str_contains($m->htmlBody, '/l/card#t=') && ! str_contains($m->htmlBody, 'GCPV1') && $m->voucherPdf === null);
        $this->assertSame(GiftDelivery::SENT, GiftDelivery::query()->sole()->status);
    }

    public function test_the_buyer_s_e_mail_saves_the_voucher_to_wallet_with_one_tap(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $this->sellGift(['customer' => ['first_name' => 'Ana', 'email' => 'ana@example.com']]);

        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ana@example.com')
            && str_contains($m->htmlBody, '/gift#GCPV1.') && $m->voucherPdf !== null);
    }

    public function test_the_e_mail_header_shows_the_logo_and_without_one_the_name(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $this->sellGift(['customer' => ['first_name' => 'Ana', 'email' => 'ana@example.com']]);
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ana@example.com')
            && $m->logo === null && ! str_contains($m->render(), '<img'));

        $this->postJson('/api/v1/settings/logo', ['logo' => UploadedFile::fake()->image('logo.png', 400, 100)])->assertSuccessful();
        $this->sellGift(['customer' => ['first_name' => 'Eva', 'email' => 'eva@example.com'], 'gift_email' => 'mia@example.com']);
        foreach (['eva@example.com', 'mia@example.com'] as $to) {
            Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo($to)
                && $m->logo !== null && $m->logo['width'] === 160 && $m->logo['height'] === 40
                && str_contains($m->render(), 'alt="'.e($m->restaurantName).'" width="160" height="40"'));
        }
    }

    public function test_the_gift_link_pays_at_the_till_until_it_is_added(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $printable = $this->sellGift();

        $this->postJson('/api/v1/presentments', ['purpose' => 'spend', 'method' => 'printable_qr', 'credential' => $printable['gift_url']])->assertCreated();
    }

    public function test_without_one_card_the_gift_shows_but_cannot_go_to_wallet(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant, false);
        $printable = $this->sellGift();
        $this->assertNull($printable['gift_url']);

        $this->postJson('/api/v1/gift', ['token' => $printable['payload']])->assertOk()
            ->assertJsonPath('data.state', 'open')->assertJsonPath('data.program', null);
        $this->postJson('/api/v1/gift/claim', $this->guest($printable['payload']))->assertStatus(422)->assertJsonPath('code', 'LOYALTY_PROGRAM_UNAVAILABLE');
    }

    public function test_an_unknown_or_replaced_link_reveals_nothing(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $printable = $this->sellGift();
        $voucher = Voucher::query()->sole();
        $this->postJson("/api/v1/vouchers/{$voucher->id}/printable", ['reason' => 'lost'])->assertCreated();

        $this->postJson('/api/v1/gift', ['token' => $printable['payload']])->assertStatus(422)->assertJsonPath('code', 'MEDIUM_NOT_RECOGNIZED');
        $this->postJson('/api/v1/gift', ['token' => 'GCPV1.'.str_repeat('A', 43)])->assertStatus(422);
    }

    public function test_a_gift_is_e_mailed_to_the_recipient_now_or_on_its_day(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);

        $this->sellGift(['gift_email' => 'Mia@Example.com', 'gift_from' => 'Ana']);
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('mia@example.com')
            && str_contains($m->subjectLine, 'Ana') && str_contains($m->htmlBody, '/gift#GCPV1.') && $m->voucherPdf !== null);
        $this->assertSame(GiftDelivery::SENT, GiftDelivery::query()->sole()->status);
        $this->assertNull(GiftDelivery::query()->sole()->payload);

        $day = Carbon::now()->addDays(3)->toDateString();
        $this->sellGift(['gift_email' => 'ben@example.com', 'gift_send_on' => $day]);
        Mail::assertNotSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ben@example.com'));
        $this->artisan('gifts:send')->assertSuccessful();
        Mail::assertNotSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ben@example.com'));

        $this->travelTo(Carbon::parse($day)->setTime(9, 0));
        $this->artisan('gifts:send')->assertSuccessful();
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ben@example.com'));
        $this->getJson('/api/v1/vouchers/'.Voucher::query()->latest('created_at')->latest('id')->firstOrFail()->id)->assertOk();
    }

    public function test_a_gift_whose_qr_was_replaced_is_not_sent(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        // Tomorrow in the restaurant's time zone: after 23:00 UTC "tomorrow" in UTC is already today in Vienna (CI, 2026-12-21).
        $this->sellGift(['gift_email' => 'ben@example.com', 'gift_send_on' => Carbon::now((string) config('giftcard.schedule_timezone'))->addDay()->toDateString()]);
        $voucher = Voucher::query()->sole();
        $this->postJson("/api/v1/vouchers/{$voucher->id}/printable", ['reason' => 'lost'])->assertCreated();

        $this->travel(2)->days();
        $this->artisan('gifts:send')->assertSuccessful();
        Mail::assertNotSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ben@example.com'));
        $this->assertSame(GiftDelivery::CANCELLED, GiftDelivery::query()->sole()->status);
        $this->getJson("/api/v1/vouchers/{$voucher->id}")->assertOk()->assertJsonPath('data.gift_deliveries.0.status', 'cancelled');
    }
}
