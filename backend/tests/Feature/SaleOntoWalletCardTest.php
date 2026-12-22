<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MediumStatus;
use App\Enums\MediumType;
use App\Enums\RoleSlug;
use App\Mail\TemplatedMail;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\Medium;
use App\Models\Restaurant;
use App\Models\SystemSetting;
use App\Models\Voucher;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A voucher sold to a guest who already has the restaurant's Wallet card (live test 2026-12-22): with one card for
 * everything on, the money goes onto that card; every other guest gets the printed voucher as before.
 */
final class SaleOntoWalletCardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Mail::fake();
    }

    /** @return array<string, mixed> the program */
    private function oneCard(Restaurant $restaurant, bool $on = true): array
    {
        SystemSetting::query()->where('key', 'modules.loyalty')->firstOrFail()->forceFill(['value' => true])->save();
        $restaurant->settings()->firstOrFail()->forceFill(['module_loyalty' => true])->save();
        $this->actingAsStaff($restaurant, RoleSlug::Owner);
        $program = $this->postJson('/api/v1/loyalty/programs', ['type' => 'stamps', 'name' => 'Coffee', 'stamps_required' => 10])->assertCreated()->json('data');
        $this->putJson('/api/v1/loyalty/one-card', ['enabled' => $on])->assertOk();

        return $program;
    }

    /** @param  array<string, mixed>  $program */
    private function member(array $program, string $email = 'mia@example.com'): Customer
    {
        $this->postJson("/api/v1/loyalty-join/{$program['join_code']}", ['first_name' => 'Mia', 'email' => $email, 'accept_terms' => true])->assertCreated();

        return Customer::query()->withoutGlobalScopes()->where('email', $email)->sole();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function sellOnto(array $extra): array
    {
        return $this->postJson('/api/v1/vouchers', ['value' => 1200, 'form' => 'printable', 'payment' => ['method' => 'cash'], 'onto_wallet_card' => true] + $extra, $this->idempotency())
            ->assertCreated()->json();
    }

    private function onCard(string $voucherId, ?string $cardId = null): bool
    {
        return Medium::query()->where('voucher_id', $voucherId)->where('type', MediumType::Wallet->value)
            ->where('status', MediumStatus::Active->value)
            ->when($cardId !== null, static fn ($q) => $q->where('loyalty_card_id', $cardId))->exists();
    }

    public function test_an_existing_customer_with_a_card_gets_the_money_on_it(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $customer = $this->member($program);
        $card = LoyaltyCard::query()->sole();

        $this->getJson('/api/v1/customers?search=mia')->assertOk()->assertJsonPath('data.0.has_wallet_card', true);

        $sale = $this->sellOnto(['customer_id' => $customer->id]);
        $this->assertNull($sale['printable']);
        $this->assertSame($card->id, $sale['wallet_card']['id']);
        $this->assertSame('Mia', $sale['wallet_card']['first_name']);
        $this->assertTrue($this->onCard($sale['data']['id'], $card->id));

        // The receipt says it is on the card; there is no paper voucher to keep.
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('mia@example.com')
            && $m->voucherPdf === null && str_contains($m->htmlBody, 'Wallet') && ! str_contains($m->htmlBody, 'gedruckten'));
    }

    public function test_a_new_customer_whose_e_mail_has_a_card_uses_it_without_a_duplicate(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $customer = $this->member($program);

        $sale = $this->sellOnto(['customer' => ['first_name' => 'Mia', 'email' => 'MIA@example.com']]);
        $this->assertNull($sale['printable']);
        $this->assertTrue($this->onCard($sale['data']['id']));
        $this->assertSame(1, Customer::query()->withoutGlobalScopes()->count());
        $this->assertSame($customer->id, Voucher::query()->sole()->customer_id);
    }

    public function test_guests_without_a_card_get_the_printed_voucher(): void
    {
        $restaurant = $this->restaurant();
        $this->oneCard($restaurant);
        $existing = $this->postJson('/api/v1/customers', ['first_name' => 'Ben', 'email' => 'ben@example.com'])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/customers?search=ben')->assertOk()->assertJsonPath('data.0.has_wallet_card', false);

        // Existing customer without a card, a new customer, and no customer at all.
        foreach ([['customer_id' => $existing], ['customer' => ['first_name' => 'Lea', 'email' => 'lea@example.com']], []] as $extra) {
            $sale = $this->sellOnto($extra);
            $this->assertNotNull($sale['printable']);
            $this->assertNull($sale['wallet_card']);
            $this->assertFalse($this->onCard($sale['data']['id']));
        }
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('ben@example.com') && $m->voucherPdf !== null);
        Mail::assertSent(TemplatedMail::class, static fn (TemplatedMail $m): bool => $m->hasTo('lea@example.com') && $m->voucherPdf !== null);
    }

    public function test_without_one_card_or_with_a_gift_e_mail_it_stays_a_printed_voucher(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $customer = $this->member($program);

        // A gift for someone else: the buyer's card is not touched, the recipient gets the gift.
        $sale = $this->sellOnto(['customer_id' => $customer->id, 'gift_email' => 'friend@example.com']);
        $this->assertNotNull($sale['printable']);
        $this->assertFalse($this->onCard($sale['data']['id']));

        $this->putJson('/api/v1/loyalty/one-card', ['enabled' => false])->assertOk();
        $sale = $this->sellOnto(['customer_id' => $customer->id]);
        $this->assertNotNull($sale['printable']);
        $this->assertFalse($this->onCard($sale['data']['id']));
    }

    public function test_without_the_flag_the_sale_is_unchanged(): void
    {
        $restaurant = $this->restaurant();
        $program = $this->oneCard($restaurant);
        $customer = $this->member($program);

        $sale = $this->postJson('/api/v1/vouchers', ['value' => 1200, 'form' => 'printable', 'payment' => ['method' => 'cash'], 'customer_id' => $customer->id], $this->idempotency())
            ->assertCreated()->json();
        $this->assertNotNull($sale['printable']);
        $this->assertFalse($this->onCard($sale['data']['id']));
    }
}
