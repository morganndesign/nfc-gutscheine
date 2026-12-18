<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyEventType;
use App\Exceptions\Domain\LoyaltyAlreadyMemberException;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Models\Customer;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyProgram;
use App\Notifications\LoyaltyCardLinkNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Actor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use SensitiveParameter;

/**
 * Member cards: joining a program (by the guest on the public join page, or enrolled by staff), the guest's own
 * card link, and blocking a card.
 */
final class LoyaltyCardService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LoyaltyLedger $ledger,
    ) {}

    /**
     * Creates the guest's card (and the customer, found by e-mail). Call with the program's restaurant as tenant.
     *
     * @param  array{first_name: string, last_name?: string|null, email: string, phone?: string|null, birthday?: string|null, marketing_consent?: bool}  $guest
     * @return array{card: LoyaltyCard, view_token: string}
     *
     * @throws LoyaltyAlreadyMemberException when this e-mail address already has a card in the program
     */
    public function enroll(Actor $actor, LoyaltyProgram $program, array $guest, string $source): array
    {
        if (! $program->isActive()) {
            throw new LoyaltyProgramUnavailableException;
        }

        try {
            return DB::transaction(function () use ($actor, $program, $guest, $source): array {
                $customer = $this->customerFor($program, $guest);
                if (LoyaltyCard::query()->where('program_id', $program->getKey())->where('customer_id', $customer->getKey())->exists()) {
                    throw new LoyaltyAlreadyMemberException;
                }

                ['card' => $card, 'view_token' => $viewToken] = $this->createCard($actor, $program, $customer, $guest['birthday'] ?? null, $source);

                return ['card' => $card->refresh()->load(['program', 'customer']), 'view_token' => $viewToken];
            });
        } catch (UniqueConstraintViolationException) {
            // The same guest joined twice at once: the first one won.
            throw new LoyaltyAlreadyMemberException;
        }
    }

    /**
     * One card for everything: the guest's cards of the restaurant's other open programs, created where missing, so
     * staff can give stamps of any program on the one card (decision 2026-12-18: guests join all programs at once).
     * Returns how many cards were created. Off, nothing happens.
     */
    public function joinAllPrograms(Actor $actor, LoyaltyCard $card, string $source): int
    {
        if (! OneCard::enabled($card->restaurant_id)) {
            return 0;
        }
        $have = LoyaltyCard::query()->withoutGlobalScopes()->where('restaurant_id', $card->restaurant_id)
            ->where('customer_id', $card->customer_id)->pluck('program_id')->map(static fn (mixed $id): string => (string) $id)->all();
        $missing = LoyaltyProgram::query()->withoutGlobalScopes()->where('restaurant_id', $card->restaurant_id)
            ->where('status', 'active')->whereNotIn('id', $have)->get();

        $created = 0;
        foreach ($missing as $program) {
            /** @var LoyaltyProgram $program */
            if (! $program->isActive()) {
                continue;
            }
            /** @var Customer $customer */
            $customer = Customer::query()->withoutGlobalScopes()->findOrFail($card->customer_id);
            try {
                DB::transaction(fn () => $this->createCard($actor, $program, $customer, $card->birthday?->toDateString(), $source));
                $created++;
            } catch (UniqueConstraintViolationException) {
                // Created at the same moment by another request: it is there now.
            }
        }

        return $created;
    }

    /**
     * A new card of `$program` for `$customer`, with the welcome bonus. Inside a transaction.
     *
     * @return array{card: LoyaltyCard, view_token: string}
     */
    private function createCard(Actor $actor, LoyaltyProgram $program, Customer $customer, ?string $birthday, string $source): array
    {
        $qr = LoyaltyQr::generate();
        $viewToken = LoyaltyQr::viewToken();
        $card = new LoyaltyCard;
        $card->forceFill([
            'restaurant_id' => $program->restaurant_id,
            'program_id' => $program->getKey(),
            'customer_id' => $customer->getKey(),
            'number' => $this->newNumber($program->restaurant_id),
            'qr_hash' => $qr['hash'],
            'qr_secret' => $qr['payload'],
            'view_token_hash' => hash('sha256', $viewToken),
            'birthday' => $birthday,
        ])->save();

        $this->audit->log('loyalty.card_created', $actor, $card, null, [
            'program_id' => $program->getKey(),
            'customer_id' => $customer->getKey(),
            'number' => $card->number,
        ], ['source' => $source]);

        if ($program->welcome_bonus > 0) {
            $this->ledger->append($card, LoyaltyEventType::Welcome, $program->welcome_bonus, $actor);
        }

        return ['card' => $card, 'view_token' => $viewToken];
    }

    /** A new link for the guest's card page; the previous link stops working. */
    public function renewViewToken(Actor $actor, LoyaltyCard $card): string
    {
        $token = LoyaltyQr::viewToken();
        $card->forceFill(['view_token_hash' => hash('sha256', $token)])->save();
        $this->audit->log('loyalty.card_link_renewed', $actor, $card);

        return $token;
    }

    /** E-mails the guest a (new) link to their card page. */
    public function sendLink(Actor $actor, LoyaltyCard $card, ?string $token = null): void
    {
        $card->loadMissing(['program', 'customer']);
        $email = $card->customer->email;
        if ($email === null || $email === '') {
            return;
        }
        $token ??= $this->renewViewToken($actor, $card);
        $restaurant = $card->program->restaurant()->firstOrFail();

        Notification::route('mail', $email)->notify(
            (new LoyaltyCardLinkNotification($restaurant->name, $card->program->name, self::cardUrl($token)))
                ->locale(self::mailLocale($restaurant->locale)),
        );
    }

    /** The card behind a guest's link, any restaurant (the link is the credential), or null. */
    public function findByViewToken(#[SensitiveParameter] string $token): ?LoyaltyCard
    {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/', $token) !== 1) {
            return null;
        }

        /** @var LoyaltyCard|null */
        return LoyaltyCard::query()->withoutGlobalScopes()->where('view_token_hash', hash('sha256', $token))->first();
    }

    public function setStatus(Actor $actor, LoyaltyCard $card, LoyaltyCardStatus $status, ?string $reason = null): LoyaltyCard
    {
        if ($card->status !== $status) {
            $old = $card->status;
            $card->status = $status;
            $card->save();
            $this->audit->log($status === LoyaltyCardStatus::Blocked ? 'loyalty.card_blocked' : 'loyalty.card_unblocked', $actor, $card, ['status' => $old], ['status' => $status], ['reason' => $reason]);
        }

        return $card;
    }

    /** The guest's card page; the token travels in the fragment, so it never reaches a server log. */
    public static function cardUrl(string $token): string
    {
        return rtrim((string) config('giftcard.frontend_url'), '/').'/l/card#t='.$token;
    }

    /** @param  array{first_name: string, last_name?: string|null, email: string, phone?: string|null, marketing_consent?: bool}  $guest */
    private function customerFor(LoyaltyProgram $program, array $guest): Customer
    {
        $email = mb_strtolower(trim($guest['email']));
        /** @var Customer|null $customer */
        $customer = Customer::query()
            ->where('restaurant_id', $program->restaurant_id)
            ->whereNull('anonymized_at')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('created_at')
            ->first();

        if ($customer === null) {
            $customer = new Customer;
            $customer->forceFill(['restaurant_id' => $program->restaurant_id]);
            $customer->fill([
                'first_name' => $guest['first_name'],
                'last_name' => $guest['last_name'] ?? null,
                'email' => $email,
                'phone' => $guest['phone'] ?? null,
                'marketing_consent' => (bool) ($guest['marketing_consent'] ?? false),
            ]);
            $customer->save();
        } elseif (($guest['marketing_consent'] ?? false) && ! $customer->marketing_consent) {
            // Joining can give consent; it never takes a consent given elsewhere away.
            $customer->marketing_consent = true;
            $customer->save();
        }

        return $customer;
    }

    private function newNumber(string $restaurantId): string
    {
        do {
            $number = (string) random_int(10_000_000, 99_999_999);
        } while (LoyaltyCard::query()->withoutGlobalScopes()->where('restaurant_id', $restaurantId)->where('number', $number)->exists());

        return $number;
    }

    private static function mailLocale(string $restaurantLocale): string
    {
        $language = strtolower(substr($restaurantLocale, 0, 2));

        /** @var list<string> $available */
        $available = (array) config('giftcard.mail_locales', ['de', 'en']);

        return in_array($language, $available, true) ? $language : (string) config('giftcard.mail_locale', 'de');
    }
}
