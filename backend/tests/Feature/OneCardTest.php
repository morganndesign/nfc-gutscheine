<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\RoleSlug;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Models\Voucher;
use App\Services\Loyalty\LoyaltyQr;
use App\Services\Loyalty\OneCard;
use App\Services\Wallet\OneCardPass;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * One card for everything (decision 2026-12-18, a trial behind the restaurant's switch): money and all programs on
 * one Wallet card. Off, cards work exactly as before.
 */
final class OneCardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array{coffee: array<string, mixed>, beer: array<string, mixed>} */
    private function setUpRestaurant(Restaurant $restaurant, bool $oneCard): array
    {
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $coffee = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Coffee', 'stamps_required' => 10])->assertCreated()->json('data');
        $beer = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Beer', 'stamps_required' => 8])->assertCreated()->json('data');
        $this->putJson('/api/v1/loyalty/one-card', ['enabled' => $oneCard])->assertOk()->assertJsonPath('data.one_card', $oneCard);

        return ['coffee' => $coffee, 'beer' => $beer];
    }

    private function join(string $joinCode, string $email = 'gast@example.com'): string
    {
        $token = $this->postJson("/api/v1/loyalty-join/{$joinCode}", ['first_name' => 'Ana', 'email' => $email, 'accept_terms' => true])
            ->assertCreated()->json('data.token');

        return (string) $this->postJson('/api/v1/loyalty-card', ['token' => $token])->assertOk()->json('data.card.qr');
    }

    public function test_off_every_program_stays_its_own_card(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee, 'beer' => $beer] = $this->setUpRestaurant($restaurant, false);
        $qr = $this->join($coffee['join_code']);

        $this->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertOk()->assertJsonPath('one_card', null);
        $this->getJson('/api/v1/loyalty/cards')->assertOk()->assertJsonPath('data.0.one_card', null);
        $this->assertSame(1, LoyaltyCard::query()->count());
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'program_id' => $beer['id']])->assertUnprocessable();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 5000, 'payment' => ['method' => 'cash']])
            ->assertForbidden()->assertJsonPath('code', 'MODULE_DISABLED');
    }

    public function test_on_one_qr_stamps_every_program_and_carries_money(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee, 'beer' => $beer] = $this->setUpRestaurant($restaurant, true);
        $qr = $this->join($coffee['join_code']);

        // Joining one program puts the guest in all of them.
        $this->assertSame(2, LoyaltyCard::query()->count());
        $scan = $this->postJson('/api/v1/loyalty/scan', ['code' => $qr])->assertOk();
        $this->assertCount(2, $scan->json('one_card.cards'));
        // The member list shows the guest once, with both programs; one program picked shows its cards as before.
        $this->getJson('/api/v1/loyalty/cards')->assertOk()->assertJsonCount(1, 'data')->assertJsonCount(2, 'data.0.one_card.programs');
        $this->getJson('/api/v1/loyalty/cards?program_id='.$beer['id'])->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.one_card', null);
        $scan->assertJsonPath('one_card.money.balance', 0);

        // A beer stamp through the coffee card's QR.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 2, 'program_id' => $beer['id']])
            ->assertOk()->assertJsonPath('card.balance', 2)->assertJsonPath('card.program.id', $beer['id']);

        // Top up: a first voucher is sold onto the card (no paper QR), then the same voucher is reloaded.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 5000, 'payment' => ['method' => 'cash']])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 5000);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 1000, 'payment' => ['method' => 'cash']])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 6000);
        $this->assertSame(1, Voucher::query()->count());
        $this->assertSame(1, Medium::query()->where('type', MediumType::Wallet->value)->where('status', MediumStatus::Active->value)->count());
        $this->assertSame(0, Medium::query()->where('type', MediumType::PrintableQr->value)->count());

        // A typed card number never takes money off the card.
        $number = (string) LoyaltyCard::query()->where('qr_hash', LoyaltyQr::hashOf($qr))->value('number');
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/pay', ['code' => $number, 'amount' => 100])->assertUnprocessable();

        // Pay; a retry with the same key books nothing more; too much is refused as a whole.
        $key = $this->idempotency();
        $this->withHeaders($key)->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 2500])
            ->assertCreated()->assertJsonPath('data.paid', 2500)->assertJsonPath('one_card.money.balance', 3500);
        $this->withHeaders($key)->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 2500])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 3500);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 9000])
            ->assertUnprocessable()->assertJsonPath('code', 'INSUFFICIENT_BALANCE');

        // Adding money works with the typed card number too.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $number, 'amount' => 500, 'payment' => ['method' => 'cash']])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 4000);

        // The guest's page shows the other program and the money.
        $this->assertSame(4000, (int) Voucher::query()->sum('balance'));
    }

    public function test_with_reloading_off_a_top_up_adds_a_new_voucher_to_the_card(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee] = $this->setUpRestaurant($restaurant, true);
        $restaurant->settings()->firstOrFail()->forceFill(['allow_reload' => false])->save();
        $qr = $this->join($coffee['join_code']);

        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 5000, 'payment' => ['method' => 'cash']])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 5000);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/top-up', ['code' => $qr, 'amount' => 1000, 'payment' => ['method' => 'cash']])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 6000);
        $this->assertSame(2, Voucher::query()->count());
        $this->assertSame(2, Medium::query()->where('type', MediumType::Wallet->value)->where('status', MediumStatus::Active->value)->count());

        // Paying takes from both.
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 5500])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 500);
    }

    public function test_a_printed_gift_voucher_moves_onto_the_card(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee] = $this->setUpRestaurant($restaurant, true);
        $qr = $this->join($coffee['join_code']);
        $paper = (string) $this->postJson('/api/v1/vouchers', ['value' => 2000, 'form' => 'printable', 'payment' => ['method' => 'cash']], $this->idempotency())
            ->assertCreated()->json('printable.payload');

        $this->postJson('/api/v1/loyalty/one-card/add-voucher', ['code' => $qr, 'voucher_code' => $paper])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 2000);
        // The paper QR no longer pays, and cannot be added twice.
        $this->postJson('/api/v1/presentments', ['purpose' => 'spend', 'method' => 'printable_qr', 'credential' => $paper])->assertStatus(422);
        $this->postJson('/api/v1/loyalty/one-card/add-voucher', ['code' => $qr, 'voucher_code' => $paper])->assertStatus(422);

        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/one-card/pay', ['code' => $qr, 'amount' => 500])
            ->assertCreated()->assertJsonPath('one_card.money.balance', 1500);
    }

    public function test_a_guest_who_has_the_card_joins_again_without_a_second_card(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee, 'beer' => $beer] = $this->setUpRestaurant($restaurant, true);
        $this->join($coffee['join_code']);

        $this->postJson("/api/v1/loyalty-join/{$beer['join_code']}", ['first_name' => 'Ana', 'email' => 'GAST@example.com', 'accept_terms' => true])
            ->assertStatus(202)->assertJsonPath('data.status', 'link_sent');
        $this->assertSame(2, LoyaltyCard::query()->count());
    }

    public function test_an_archived_program_drops_off_the_wallet_card(): void
    {
        $restaurant = $this->restaurant();
        ['coffee' => $coffee, 'beer' => $beer] = $this->setUpRestaurant($restaurant, true);
        $qr = $this->join($coffee['join_code']);
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 3, 'program_id' => $beer['id']])->assertOk();
        $this->withHeaders($this->idempotency())->postJson('/api/v1/loyalty/earn', ['code' => $qr, 'count' => 1, 'program_id' => $coffee['id']])->assertOk();
        $home = LoyaltyCard::query()->where('qr_hash', LoyaltyQr::hashOf($qr))->firstOrFail();
        $beerCard = LoyaltyCard::query()->where('program_id', $beer['id'])->firstOrFail();

        $this->postJson("/api/v1/loyalty/programs/{$beer['id']}/archive")->assertOk();

        // The coffee pass no longer lists beer; the beer pass shows coffee in its place, with its own QR.
        $locale = 'de';
        $this->assertSame([], OneCardPass::for($home->refresh(), $restaurant->fresh() ?? $restaurant, $locale)?->programs);
        $shown = OneCard::shown($beerCard->refresh());
        $this->assertSame($coffee['id'], $shown->program_id);
        $this->assertSame(1, $shown->balance);
        $this->assertSame($beerCard->qr_hash, $shown->qr_hash);
        $this->assertSame(3, $beerCard->refresh()->balance);
    }
}
