<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Enums\LoyaltyCardStatus;
use App\Enums\LoyaltyEventType;
use App\Enums\LoyaltyProgramType;
use App\Exceptions\Domain\IdempotencyConflictException;
use App\Exceptions\Domain\InvalidAmountException;
use App\Exceptions\Domain\LoyaltyBalanceInsufficientException;
use App\Exceptions\Domain\LoyaltyCardBlockedException;
use App\Exceptions\Domain\LoyaltyCardNotRecognizedException;
use App\Exceptions\Domain\LoyaltyProgramUnavailableException;
use App\Exceptions\Domain\LoyaltyQrRequiredException;
use App\Exceptions\Domain\PresentmentThrottledException;
use App\Models\LoyaltyCard;
use App\Models\LoyaltyEvent;
use App\Models\LoyaltyReward;
use App\Services\Audit\AuditLogger;
use App\Support\Actor;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * Stamps, points and rewards on a member card.
 *
 * - Giving stamps or points and redeeming a reward need the guest's QR (the card is present); a correction without
 *   it is a manager's adjustment with a reason.
 * - Every change is one append-only, hash-chained event; the card row is locked while it is written, so two tills
 *   never lose a stamp.
 * - An Idempotency-Key makes a retry answer the first result instead of stamping twice.
 * - Unknown codes count towards the same kind of lockout as voucher scans (per restaurant, user and device).
 */
final class LoyaltyLedger
{
    private const DB_ATTEMPTS = 3;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The tenant's card behind a scanned code. Unknown, revoked and foreign codes look the same. With `$allowNumber`,
     * also its printed card number, typed by staff when the camera fails (decision 2026-12-17): good for looking a
     * card up and giving stamps or points, never for rewards.
     */
    public function scan(Actor $actor, #[SensitiveParameter] string $code, bool $allowNumber = false): LoyaltyCard
    {
        $restaurant = $this->tenant->require();
        $key = 'loyalty-scan-failures:'.$restaurant->getKey().'|'.($actor->userId() ?? '-').'|'.($actor->deviceId() ?? '-');
        $max = (int) config('giftcard.security.presentment_failure_limit', 10);
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new PresentmentThrottledException('', ['retry_after' => RateLimiter::availableIn($key)]);
        }

        $number = self::cardNumber($code);
        if ($number !== null && ! $allowNumber) {
            throw new LoyaltyQrRequiredException;
        }
        $hash = $number === null ? LoyaltyQr::hashOf($code) : null;
        /** @var LoyaltyCard|null $card */
        $card = match (true) {
            $number !== null => LoyaltyCard::query()->where('number', $number)->first(),
            $hash !== null => LoyaltyCard::query()->where('qr_hash', $hash)->first(),
            default => null,
        };
        if ($card === null) {
            RateLimiter::hit($key, (int) config('giftcard.security.presentment_failure_decay_seconds', 300));
            $this->audit->log('loyalty.scan_failed', $actor, null, null, null, ['reason' => 'not_recognized']);

            throw new LoyaltyCardNotRecognizedException;
        }

        return $card->load(['program.rewards', 'customer']);
    }

    /**
     * One card for everything: the guest's card of another program, reached through the card that was scanned
     * (decision 2026-12-18). A blocked scanned card reaches nothing. Without `$programId`, or off, the scanned card.
     */
    public function target(LoyaltyCard $scanned, ?string $programId): LoyaltyCard
    {
        if ($programId === null || $programId === $scanned->program_id) {
            return $scanned;
        }
        if (! OneCard::enabled($scanned->restaurant_id)) {
            throw new LoyaltyProgramUnavailableException('This card has no such program.', ['program_id' => $programId]);
        }
        if ($scanned->status === LoyaltyCardStatus::Blocked) {
            throw new LoyaltyCardBlockedException;
        }
        /** @var LoyaltyCard|null $card */
        $card = LoyaltyCard::query()->where('customer_id', $scanned->customer_id)->where('program_id', $programId)->first();
        if ($card === null) {
            throw new LoyaltyProgramUnavailableException('This card has no such program.', ['program_id' => $programId]);
        }

        return $card->load(['program.rewards', 'customer']);
    }

    /** The printed card number (8 digits, spaces allowed), or null when the text is something else. */
    public static function cardNumber(#[SensitiveParameter] string $code): ?string
    {
        $digits = preg_replace('/\s+/', '', $code) ?? '';

        return preg_match('/^\d{8}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * Stamps (`count`, stamp programs) or points for a bill (`spend` in minor units, points programs).
     */
    public function earn(Actor $actor, #[SensitiveParameter] string $code, ?int $count, ?int $spend, string $idempotencyKey, ?string $programId = null): LoyaltyEvent
    {
        $card = $this->target($this->scan($actor, $code, allowNumber: true), $programId);
        $program = $card->program;

        if ($program->type === LoyaltyProgramType::Stamps) {
            $count ??= 1;
            $max = (int) config('giftcard.loyalty.max_stamps_per_visit', 10);
            if ($count < 1 || $count > $max) {
                throw new InvalidAmountException("Give between 1 and {$max} stamps at a time.", ['min' => 1, 'max' => $max]);
            }
            $amount = $count;
            $spend = null;
        } else {
            $maxSpend = (int) config('giftcard.loyalty.max_spend', 100_000);
            if ($spend === null || $spend < 1 || $spend > $maxSpend) {
                throw new InvalidAmountException('Enter the amount of the bill.', ['min' => 1, 'max' => $maxSpend]);
            }
            $amount = intdiv($spend * (int) $program->points_per_unit, 100);
        }

        $matches = static fn (LoyaltyEvent $e): bool => $e->type === LoyaltyEventType::Earn && $e->card_id === $card->getKey()
            && $e->amount === $amount && $e->user_id === $actor->userId();

        return $this->idempotent($idempotencyKey, $matches, $card, function (LoyaltyCard $locked) use ($actor, $amount, $spend, $idempotencyKey): LoyaltyEvent {
            $this->assertUsable($locked);

            $event = $this->append($locked, LoyaltyEventType::Earn, $amount, $actor, $idempotencyKey, spend: $spend, visit: true);
            $this->audit->log('loyalty.earned', $actor, $locked, null, ['amount' => $amount, 'balance' => $locked->balance], ['event_id' => $event->getKey(), 'spend' => $spend]);

            return $event;
        });
    }

    public function redeem(Actor $actor, #[SensitiveParameter] string $code, string $rewardId, string $idempotencyKey, ?string $programId = null): LoyaltyEvent
    {
        $card = $this->target($this->scan($actor, $code), $programId);
        /** @var LoyaltyReward|null $reward */
        $reward = $card->program->rewards->firstWhere('id', $rewardId);
        if ($reward === null || ! $reward->active) {
            throw new LoyaltyProgramUnavailableException('This reward is not available.', ['reward_id' => $rewardId]);
        }

        $matches = static fn (LoyaltyEvent $e): bool => $e->type === LoyaltyEventType::Redeem && $e->card_id === $card->getKey()
            && $e->reward_id === $reward->getKey() && $e->user_id === $actor->userId();

        return $this->idempotent($idempotencyKey, $matches, $card, function (LoyaltyCard $locked) use ($actor, $reward, $idempotencyKey): LoyaltyEvent {
            $this->assertUsable($locked);
            if ($locked->balance < $reward->cost) {
                throw new LoyaltyBalanceInsufficientException('', ['balance' => $locked->balance, 'cost' => $reward->cost]);
            }

            $event = $this->append($locked, LoyaltyEventType::Redeem, -$reward->cost, $actor, $idempotencyKey, reward: $reward);
            $this->audit->log('loyalty.redeemed', $actor, $locked, null, ['reward' => $reward->name, 'cost' => $reward->cost, 'balance' => $locked->balance], ['event_id' => $event->getKey(), 'reward_id' => $reward->getKey()]);

            return $event;
        });
    }

    /** A manager's correction (positive or negative), always with a reason; never below zero. */
    public function adjust(Actor $actor, LoyaltyCard $card, int $amount, string $reason, string $idempotencyKey): LoyaltyEvent
    {
        if ($amount === 0) {
            throw new InvalidAmountException('The correction must not be zero.');
        }

        $matches = static fn (LoyaltyEvent $e): bool => $e->type === LoyaltyEventType::Adjust && $e->card_id === $card->getKey()
            && $e->amount === $amount && $e->user_id === $actor->userId();

        return $this->idempotent($idempotencyKey, $matches, $card, function (LoyaltyCard $locked) use ($actor, $amount, $reason, $idempotencyKey): LoyaltyEvent {
            if ($locked->balance + $amount < 0) {
                throw new LoyaltyBalanceInsufficientException('A correction cannot take the card below zero.', ['balance' => $locked->balance, 'cost' => -$amount]);
            }

            $event = $this->append($locked, LoyaltyEventType::Adjust, $amount, $actor, $idempotencyKey, note: $reason);
            $this->audit->log('loyalty.adjusted', $actor, $locked, null, ['amount' => $amount, 'balance' => $locked->balance], ['event_id' => $event->getKey(), 'reason' => $reason]);

            return $event;
        });
    }

    /**
     * Appends an event to a card whose row the caller holds locked (or has just created), and updates the card.
     */
    public function append(
        LoyaltyCard $card,
        LoyaltyEventType $type,
        int $amount,
        Actor $actor,
        ?string $idempotencyKey = null,
        ?int $spend = null,
        ?string $note = null,
        ?LoyaltyReward $reward = null,
        bool $visit = false,
    ): LoyaltyEvent {
        $before = $card->balance;
        $after = $before + $amount;
        if ($after < 0) {
            throw new LoyaltyBalanceInsufficientException('', ['balance' => $before, 'cost' => -$amount]);
        }

        $event = new LoyaltyEvent;
        $event->forceFill([
            'restaurant_id' => $card->restaurant_id,
            'card_id' => $card->getKey(),
            'type' => $type,
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => $after,
            'reward_id' => $reward?->getKey(),
            'reward_name' => $reward?->name,
            'spend' => $spend,
            'idempotency_key' => $idempotencyKey,
            'note' => $note,
            'user_id' => $actor->userId(),
            'device_id' => $actor->deviceId(),
            'created_at' => Carbon::now(),
        ])->save();

        $card->balance = $after;
        if ($amount > 0) {
            $card->lifetime_earned += $amount;
        }
        if ($type === LoyaltyEventType::Redeem) {
            $card->rewards_redeemed++;
        }
        if ($visit) {
            $card->visits++;
            $card->last_visit_at = Carbon::now();
        }
        $card->save();

        return $event;
    }

    /**
     * Runs `$operation` on the locked card once per key: a retry gets the first answer, another request reusing the
     * key a conflict.
     *
     * @param  Closure(LoyaltyEvent): bool  $matches  whether an earlier event with the same key is this request
     * @param  Closure(LoyaltyCard): LoyaltyEvent  $operation
     */
    private function idempotent(string $key, Closure $matches, LoyaltyCard $card, Closure $operation): LoyaltyEvent
    {
        $existing = $this->findByKey($key);
        if ($existing !== null) {
            return $this->replay($existing, $matches);
        }

        try {
            return DB::transaction(function () use ($key, $matches, $card, $operation): LoyaltyEvent {
                $locked = $this->lock($card);
                // A retry that waited on the card lock while the first attempt committed replays it.
                $existing = $this->findByKey($key);

                return $existing !== null ? $this->replay($existing, $matches) : $operation($locked);
            }, self::DB_ATTEMPTS);
        } catch (UniqueConstraintViolationException $e) {
            $existing = $this->findByKey($key) ?? throw $e;

            return $this->replay($existing, $matches);
        }
    }

    /** @param  Closure(LoyaltyEvent): bool  $matches */
    private function replay(LoyaltyEvent $existing, Closure $matches): LoyaltyEvent
    {
        if (! $matches($existing)) {
            throw new IdempotencyConflictException;
        }

        return $existing;
    }

    private function findByKey(string $key): ?LoyaltyEvent
    {
        /** @var LoyaltyEvent|null */
        return LoyaltyEvent::query()->where('idempotency_key', $key)->first();
    }

    private function lock(LoyaltyCard $card): LoyaltyCard
    {
        /** @var LoyaltyCard */
        return LoyaltyCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail()->setRelation('program', $card->program);
    }

    private function assertUsable(LoyaltyCard $card): void
    {
        if ($card->status === LoyaltyCardStatus::Blocked) {
            throw new LoyaltyCardBlockedException;
        }
        if (! $card->program->isActive()) {
            throw new LoyaltyProgramUnavailableException;
        }
    }
}
